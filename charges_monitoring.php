<?php
/* PATCH V2 426: Canonical H.O Area / H.O display/filter/write normalization; H.O and H.O. are one value. */
/* PATCH V2 423: Multi-select checkbox row structure rebuilt for reliable spacing/alignment; preserves V2 421 filter behavior. */
/* PATCH V2 422: Records multi-select UI/UX spacing/alignment cleanup; preserves V2 421 filter behavior. */
/* PATCH V2 421: Records checkbox multi-select filters with live persistent combinations. */
/* PATCH 362: Keep System Admin-only Audit delete/import authority while MIS uses Support Access. */
/* PATCH 357: Custom module View/Manage guard. */
/* PATCH V2 349: Employee Status list visibility/filter (preserves V2 344-348 Audit fixes) */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/charges_monitoring.php';
require_once __DIR__ . '/helpers/charges_details.php';
require_once __DIR__ . '/helpers/charges_items.php';
require_once __DIR__ . '/helpers/admin_user_control.php';
require_once __DIR__ . '/helpers/accounting_payments.php';

ordesk_require_module_access('CHARGES_SUBMIT', 'Sign in to open Charges.');
require_csrf_for_post();

$userId = intval($_SESSION['user_id'] ?? 0);
$userEmail = trim((string)($_SESSION['email'] ?? ''));
$role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
$department = strtoupper(trim((string)($_SESSION['department'] ?? '')));
// Charges billing flow: actor kind + row scope come from the session only (acm_actor). Audit-only actions still need CHARGES_MONITORING manage.
$acmActor = acm_actor();
if ($acmActor['kind'] === '') ordesk_forbidden('Your account cannot open Charges.');
$isAudit = in_array($acmActor['kind'], ['ADMIN', 'AUDIT'], true);
$acmScope = acm_scope_where($conn, $acmActor);
$acmRecordsView = acm_actor_can($acmActor, 'records') ? 'records' : 'my';

$isSystemAdminActor = ($role === 'ADMIN') || (function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active() && function_exists('ordesk_workspace_actor_is_system_admin') && ordesk_workspace_actor_is_system_admin());
$canResetAuditImport = $isSystemAdminActor || (ordesk_current_department() === 'AUDIT' && ordesk_raw_role() === 'TC') || ordesk_parent_manager_covers(['AUDIT']); // V2.967: + Manpower Planning Manager // V2.753: Audit TC may also delete imported Audit data
$systemAdminActionUserId = ($isSystemAdminActor && function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active()) ? intval(ordesk_admin_actor_id()) : $userId;
$systemAdminActionEmail = ($isSystemAdminActor && function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active()) ? trim((string)ordesk_admin_actor_email()) : $userEmail;

try {
    acm_ensure_schema($conn);
    acd_ensure_schema($conn);
    aci_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    exit(ordesk_is_production() ? 'Unable to initialize Charges Report.' : acm_h($e->getMessage()));
}

// Shared authoritative Company list used by entry, bulk entry and validation.
$companyOptions = acm_company_options($conn);
$companyOptionMap = array_fill_keys($companyOptions, true);

function acm_flash($type, $message) {
    $_SESSION['acm_flash_' . $type] = (string)$message;
}
function acm_get_flash($type) {
    $key = 'acm_flash_' . $type;
    $message = (string)($_SESSION[$key] ?? '');
    unset($_SESSION[$key]);
    return $message;
}
function acm_redirect($params = []) {
    $url = 'charges_monitoring.php';
    if ($params) $url .= '?' . http_build_query($params);
    header('Location: ' . $url);
    exit;
}
function acm_q($conn, $value) {
    return "'" . mysqli_real_escape_string($conn, (string)$value) . "'";
}
function acm_filter_company_rows($rows, $company) {
    $company = trim((string)$company);
    if ($company === '') return array_values((array)$rows);
    return array_values(array_filter((array)$rows, function($row) use ($company) {
        return trim((string)($row['company'] ?? '')) === $company;
    }));
}
function acm_status_class($status) {
    $status = strtoupper((string)$status);
    if (in_array($status, ['POSTED', 'CLOSED'], true)) return 'green';
    if ($status === 'DRAFT') return 'orange';
    if (in_array($status, ['CANCELLED', 'REVERSED'], true)) return 'red';
    return 'gray';
}
function acm_display_status($status) {
    return ucwords(strtolower(str_replace('_', ' ', (string)$status)));
}
function acm_employee_status_class($status) {
    $status = strtoupper(trim((string)$status));
    if ($status === 'ACTIVE') return 'green';
    if (in_array($status, ['AWOL', 'TERMINATED'], true)) return 'red';
    if (in_array($status, ['RESIGNED', 'CANCEL DISCREPANCY'], true)) return 'orange';
    return 'gray';
}
function acm_multi_filter_summary($selected, $allLabel, $noun, $labels = []) {
    $selected = array_values((array)$selected);
    if (!$selected) return $allLabel;
    if (count($selected) === 1) {
        $value = (string)$selected[0];
        return isset($labels[$value]) ? (string)$labels[$value] : $value;
    }
    return count($selected) . ' ' . $noun . ' selected';
}
function acm_render_records_multi_filter($key, $label, $allLabel, $noun, $selected, $options, $labels = []) {
    $selectedStrings = array_map('strval', array_values((array)$selected));
    $selectedMap = array_fill_keys($selectedStrings, true);
    $summary = acm_multi_filter_summary($selectedStrings, $allLabel, $noun, $labels);
    echo '<div class="form-group records-multi-group"><label>' . acm_h($label) . '</label>';
    echo '<details class="records-multi" data-records-multi data-filter-key="' . acm_h($key) . '" data-all-label="' . acm_h($allLabel) . '" data-noun="' . acm_h($noun) . '">';
    echo '<summary><span data-summary-text>' . acm_h($summary) . '</span><span class="multi-chevron" aria-hidden="true">▾</span></summary>';
    echo '<div class="records-multi-menu">';
    echo '<label class="records-check records-check-all"><span class="records-check-control"><input type="checkbox" data-select-all ' . (!$selectedStrings ? 'checked' : '') . '></span><span class="records-check-label">' . acm_h($allLabel) . '</span></label>';
    echo '<div class="records-check-divider"></div>';
    foreach ((array)$options as $value => $optionLabel) {
        $valueString = (string)$value;
        echo '<label class="records-check"><span class="records-check-control"><input type="checkbox" name="' . acm_h($key) . '[]" value="' . acm_h($valueString) . '" data-filter-option data-option-label="' . acm_h($optionLabel) . '" ' . (isset($selectedMap[$valueString]) ? 'checked' : '') . '></span><span class="records-check-label">' . acm_h($optionLabel) . '</span></label>';
    }
    echo '</div></details></div>';
}
function acm_get_multi_int_param($key, $min, $max) {
    $raw = $_GET[$key] ?? [];
    if (!is_array($raw)) $raw = [$raw];
    $values = [];
    foreach ($raw as $value) {
        $number = intval($value);
        if ($number >= $min && $number <= $max) $values[$number] = $number;
    }
    ksort($values);
    return array_values($values);
}
function acm_get_multi_text_param($key, $uppercase = true) {
    $raw = $_GET[$key] ?? [];
    if (!is_array($raw)) $raw = [$raw];
    $values = [];
    foreach ($raw as $value) {
        if (is_array($value)) continue;
        $text = trim((string)$value);
        if ($text === '') continue;
        if ($uppercase) $text = strtoupper($text);
        if (strlen($text) > 120) $text = substr($text, 0, 120);
        $values[$text] = $text;
    }
    return array_values($values);
}
function acm_sql_in_numbers($values) {
    return implode(',', array_map('intval', (array)$values));
}
function acm_sql_in_strings($conn, $values) {
    $quoted = [];
    foreach ((array)$values as $value) $quoted[] = acm_q($conn, $value);
    return implode(',', $quoted);
}
function acm_filter_state($conn, $fixedCategory = '') {
    $categories = acm_categories();
    $allRecordsView = (in_array(strtolower(trim((string)($_GET['view'] ?? ''))), ['records', 'my', 'billing'], true) && strtoupper(trim((string)($_GET['type'] ?? ''))) === 'ALL');
    $category = strtoupper(trim((string)($_GET['category'] ?? $fixedCategory)));
    if ($fixedCategory !== '') $category = $fixedCategory;
    if ($category !== '' && $category !== 'NOT_APPLICABLE' && !isset($categories[$category])) $category = '';

    // Records filters support checkbox multi-selects. Scalar query parameters from old links remain supported.
    $years = acm_get_multi_int_param('year', 2000, 2100);
    $months = acm_get_multi_int_param('month', 1, 12);
    $quarters = acm_get_multi_int_param('quarter', 1, 4);
    $statuses = acm_get_multi_text_param('status', true);
    $branches = acm_get_multi_text_param('branch', true);
    $company = acm_canonical_company($conn, $_GET['company'] ?? '');
    $search = trim((string)($_GET['q'] ?? ''));

    // Backward-compatible scalar aliases for older templates/routes.
    $year = count($years) === 1 ? intval($years[0]) : 0;
    $month = count($months) === 1 ? intval($months[0]) : 0;
    $quarter = count($quarters) === 1 ? intval($quarters[0]) : 0;
    $status = count($statuses) === 1 ? (string)$statuses[0] : '';
    $branch = count($branches) === 1 ? (string)$branches[0] : '';

    $where = ['1=1', $GLOBALS['acmScope'] ?? '1=0'];
    $tab = (string)($GLOBALS['acmTab'] ?? '');
    if ($tab === 'my') $where[] = 'c.created_by=' . intval($GLOBALS['acmActor']['uid'] ?? 0);
    if ($tab === 'billing') $where[] = "c.billing_status IN ('SUBMITTED','RECEIVED') AND NOT EXISTS (SELECT 1 FROM audit_charge_details_links l WHERE l.employee_charge_id=c.id)"; // the linked Employee copy is not a second queue item
    // Area tabs: Branch (Retail) vs Head Office. Retail and STAFF never get the H.O tab.
    $area = (string)($GLOBALS['acmArea'] ?? '');
    if ($area === 'branch') $where[] = "COALESCE(c.area_ho,'')<>'H.O'";
    if ($area === 'ho') $where[] = "c.area_ho='H.O'";
    // Billing-status filter: LEGACY = NULL (outside the flow, shown as "Approved (legacy)").
    $billingStatuses = array_values(array_intersect(acm_get_multi_text_param('billing_status', true), ['DRAFT', 'SUBMITTED', 'RECEIVED', 'RETURNED', 'APPROVED', 'CANCELLED', 'LEGACY']));
    if ($billingStatuses) {
        $billingParts = [];
        if (in_array('LEGACY', $billingStatuses, true)) $billingParts[] = 'c.billing_status IS NULL';
        $flowStatuses = array_values(array_diff($billingStatuses, ['LEGACY']));
        if ($flowStatuses) $billingParts[] = 'c.billing_status IN (' . acm_sql_in_strings($conn, $flowStatuses) . ')';
        $where[] = '(' . implode(' OR ', $billingParts) . ')';
    }
    if ($category !== '') $where[] = 'c.category=' . acm_q($conn, $category);
    if ($years) $where[] = 'c.report_year IN (' . acm_sql_in_numbers($years) . ')';
    if ($months) $where[] = 'c.report_month IN (' . acm_sql_in_numbers($months) . ')';
    if ($quarters) $where[] = 'c.report_quarter IN (' . acm_sql_in_numbers($quarters) . ')';

    $employeeStatusFilterOptions = ['ACTIVE', 'RESIGNED', 'AWOL', 'TERMINATED', 'CANCEL DISCREPANCY', 'N/A'];
    $systemStatusFilterOptions = ['DRAFT', 'POSTED', 'CLOSED', 'CANCELLED', 'REVERSED'];
    $employeeStatuses = array_values(array_intersect($statuses, $employeeStatusFilterOptions));
    $systemStatuses = array_values(array_intersect($statuses, $systemStatusFilterOptions));
    if ($category === 'EMPLOYEE') {
        if ($employeeStatuses) {
            $where[] = "UPPER(TRIM(COALESCE(c.employee_status,''))) IN (" . acm_sql_in_strings($conn, $employeeStatuses) . ')';
        }
    } elseif ($allRecordsView) {
        $statusClauses = [];
        if ($employeeStatuses) {
            $statusClauses[] = "(c.category='EMPLOYEE' AND UPPER(TRIM(COALESCE(c.employee_status,''))) IN (" . acm_sql_in_strings($conn, $employeeStatuses) . '))';
        }
        if ($systemStatuses) {
            $statusClauses[] = "(c.category<>'EMPLOYEE' AND c.status IN (" . acm_sql_in_strings($conn, $systemStatuses) . '))';
        }
        if ($statusClauses) $where[] = '(' . implode(' OR ', $statusClauses) . ')';
    } elseif ($systemStatuses) {
        $where[] = 'c.status IN (' . acm_sql_in_strings($conn, $systemStatuses) . ')';
    }
    if ($branches) $where[] = 'c.branch_section IN (' . acm_sql_in_strings($conn, $branches) . ')';
    if ($search !== '') {
        // Every word must match somewhere in the record (any order): code, name, control, branch, company, row, amount, month...
        $hay = "CONCAT_WS(' ',c.record_no,c.category,c.detail_category,c.negative_category,c.positive_category,c.business_group,c.area_ho,c.branch_section,c.company,c.control_no,c.employee_code,c.employee_name,c.employee_status,c.charge_status,c.code,c.code_negative,c.code_positive,c.particular,c.status,c.remarks,c.source_sheet,c.source_row,c.created_by_email,c.charge_amount,c.transaction_date,DATE_FORMAT(c.transaction_date,'%b %M %e %Y'),c.report_year,CONCAT('Q',c.report_quarter))";
        foreach (array_slice(preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY), 0, 8) as $word) {
            $where[] = $hay . " LIKE '%" . mysqli_real_escape_string($conn, addcslashes($word, '%_\\')) . "%'";
        }
    }
    return compact('category', 'year', 'month', 'quarter', 'status', 'branch', 'years', 'months', 'quarters', 'statuses', 'branches', 'company', 'search', 'billingStatuses', 'where');
}

function acm_sort_options() {
    return ['new' => 'Newest entered first', 'old' => 'Oldest entered first', 'date_desc' => 'Transaction date: newest', 'date_asc' => 'Transaction date: oldest', 'amount_desc' => 'Amount: high to low', 'amount_asc' => 'Amount: low to high'];
}
function acm_records_order() {
    // Default = newest entered first, so a freshly added record is always on top.
    $map = ['new' => 'c.id DESC', 'old' => 'c.id ASC', 'date_desc' => 'c.transaction_date DESC,c.id DESC', 'date_asc' => 'c.transaction_date ASC,c.id ASC', 'amount_desc' => 'c.charge_amount DESC,c.id DESC', 'amount_asc' => 'c.charge_amount ASC,c.id ASC'];
    return $map[(string)($_GET['sort'] ?? 'new')] ?? $map['new'];
}

$categories = acm_categories();
$view = strtolower(trim((string)($_GET['view'] ?? 'dashboard')));
$type = strtoupper(trim((string)($_GET['type'] ?? 'EMPLOYEE')));
// Backward compatibility: old category links now open the separate Records view.
if (!isset($_GET['view']) && isset($_GET['type'])) $view = 'records';
if (!in_array($view, ['dashboard', 'entry', 'bulk', 'records', 'import', 'my', 'billing'], true)) $view = 'dashboard';

// Scoped AR download: out-of-scope or missing file = not found.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ar'])) {
    $arRecord = acm_actor_can($acmActor, 'ar_download') ? acm_get_record($conn, intval($_GET['ar']), $acmScope) : null;
    $storageRoot = realpath(__DIR__ . '/private_storage/charge_billing');
    $relative = str_replace(['\\', "\0"], ['/', ''], (string)($arRecord['ar_path'] ?? ''));
    $absolute = $relative !== '' ? realpath(__DIR__ . '/' . ltrim($relative, '/')) : false;
    if (!$arRecord || !$storageRoot || !$absolute || strpos($absolute, $storageRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolute)) {
        http_response_code(404);
        exit('Charge record not found.');
    }
    $arName = (string)($arRecord['ar_name'] ?: basename($absolute));
    $mime = function_exists('mime_content_type') ? (string)mime_content_type($absolute) : 'application/octet-stream';
    $inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);
    header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
    header('Content-Length: ' . filesize($absolute));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n", '\\'], '', $arName) . '"');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: sandbox');
    readfile($absolute);
    exit;
}

// View whitelist per actor kind; a view the actor cannot open redirects to the first allowed one (never a blank page).
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && (!acm_actor_can($acmActor, $view) || (!$isAudit && !isset($_GET['view'])))) {
    foreach (['billing', 'entry', 'records', 'my'] as $allowedView) {
        if (acm_actor_can($acmActor, $allowedView)) acm_redirect(['view' => $allowedView]);
    }
    ordesk_forbidden('Your account cannot open Charges.');
}
$acmTab = $view; // page tab; my/billing render the Records table with an extra filter
if ($view === 'my' || $view === 'billing') {
    $view = 'records';
    if (!isset($_GET['type'])) $type = 'ALL';
}
$acmCanHo = !in_array($acmActor['kind'], ['RETAIL', 'STAFF'], true);
$acmArea = strtolower((string)($_GET['area'] ?? ''));
if (!in_array($acmArea, $acmCanHo ? ['branch', 'ho'] : ['branch'], true)) $acmArea = '';
if (!function_exists('acm_record_status_chip')) {
    /** [label, pill class] for the record Status column: a charge sent to Billing is not a "Draft" any more (display only, DB value stays). */
    function acm_record_status_chip($row) {
        $draft = strtoupper((string)($row['status'] ?? '')) === 'DRAFT';
        $billing = strtoupper((string)($row['billing_status'] ?? ''));
        if ($draft && $billing === 'SUBMITTED') return ['For Receiving', 'blue'];
        if ($draft && $billing === 'RECEIVED') return ['Received', 'blue'];
        if ($draft && $billing === 'RETURNED') return ['Returned', 'orange'];
        return [acm_display_status($row['status'] ?? ''), acm_status_class($row['status'] ?? '')];
    }
}
if (!function_exists('acm_billing_chip')) {
    /** [label, pill class] for the billing flow column; NULL = outside the flow. */
    function acm_billing_chip($status, $recordStatus = '') {
        if (strtoupper((string)$recordStatus) === 'REVERSED') return ['Reversal', 'red']; // Audit reversed it: Billing sees "Reversal" whatever the Billing step was
        $map =['DRAFT' => ['Draft', 'gray'], 'PENDING_LINK' => ['For Receiving', 'gray'], 'RETURNED_LINK' => ['Returned', 'orange'],'SUBMITTED' => ['Submitted', 'blue'], 'RECEIVED' => ['Received', 'blue'], 'RETURNED' => ['Returned', 'orange'], 'APPROVED' => ['Approved', 'green'], 'CANCELLED' => ['Cancelled', 'gray']];
        return $map[strtoupper((string)$status)] ?? ['Approved (legacy)', 'gray'];
    }
}
if ($type === 'ALL' && $view !== 'records') $type = 'EMPLOYEE';
elseif ($type === 'NOT_APPLICABLE' && $view !== 'records') $type = 'EMPLOYEE'; // Cancel tab is Records-only
elseif ($type !== 'ALL' && $type !== 'NOT_APPLICABLE' && !acm_valid_category($type)) $type = 'EMPLOYEE';
$isAllRecords = ($view === 'records' && $type === 'ALL');

// PATCH V2 314: The Audit home is now the dedicated customizable dashboard.
if ($view === 'dashboard' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $params = $_GET;
    unset($params['view'], $params['period'], $params['month'], $params['export']);
    $url = 'audit_dashboard.php';
    if ($params) $url .= '?' . http_build_query($params);
    header('Location: ' . $url);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    // Default deny: non-Audit may only run whitelisted flow actions; Audit-only actions keep the CHARGES_MONITORING manage check.
    if (!acm_actor_can($acmActor, $action)) ordesk_forbidden('You are not allowed to do this.');
    if ($isAudit || !in_array($action, ['save_record', 'billing_resubmit', 'billing_withdraw', 'billing_receive', 'billing_return', 'billing_approve', 'billing_approve_noar'], true)) {
        ordesk_require_module_manage_on_post('CHARGES_MONITORING');
    }
    try {
        if (strpos($action, 'billing_') === 0) {
            $record = acm_billing_transition($conn, $acmActor, $action, intval($_POST['record_id'] ?? 0), $_POST['reason'] ?? '', [
                'pay_mode' => $_POST['pay_mode'] ?? '', 'ref_no' => $_POST['ref_no'] ?? '', 'id_no' => $_POST['id_no'] ?? '', 'uom' => (array)($_POST['uom'] ?? []),
            ]);
            $flowMessages = ['billing_receive' => 'Charge received. Return it or approve it next.', 'billing_approve_noar' => 'Charge approved without an AR.', 'billing_return' => 'Charge returned to the submitter.', 'billing_approve' => 'Charge approved. The AR was generated.', 'billing_resubmit' => 'Charge resubmitted to Billing.', 'billing_withdraw' => 'Charge withdrawn.'];
            acm_flash('success', $flowMessages[$action]);
            acm_redirect(['view' => $acmRecordsView, 'type' => $record['category'], 'record' => intval($record['id'])]);
        }

        if ($action === 'save_record') {
            $category = strtoupper(trim((string)($_POST['category'] ?? '')));
            $na = $category === 'NOT_APPLICABLE'; // cancelled entry: zero amount, no items, no linked Employee Charge
            if (!$na && !acm_valid_category($category)) throw new Exception('Invalid charge category.');
            $recordId = intval($_POST['record_id'] ?? 0);
            mysqli_begin_transaction($conn);
            if ($recordId <= 0 && isset($_POST['form_token']) && !ap_form_token_use($_POST['form_token'])) throw new Exception('This form was already submitted. Check Records before saving again.');
            if ($recordId > 0) $recordId = acd_lock($conn, $recordId);
            $existing = $recordId > 0 ? acm_get_record($conn, $recordId, $acmScope) : null;
            if ($recordId > 0 && !$existing) throw new Exception('Charge record not found.');
            $existingBilling = (string)($existing['billing_status'] ?? '');
            // Audit edits legacy Drafts as today; a submitter edits only a RETURNED charge, which becomes a resubmit.
            $resubmit = $existing && $existingBilling === 'RETURNED' && acm_is_submitter($acmActor, $existing);
            $ownDraft = $existing && acm_is_own_draft($acmActor, $existing); // author reopens a billing-DRAFT: stays Draft or is submitted
            $saveMode = (($_POST['save_mode'] ?? '') === 'DRAFT' && (!$existing || $ownDraft)) ? 'DRAFT' : 'SUBMITTED';
            if ($existing && ($existing['status'] !== 'DRAFT' || !(($isAudit && $existingBilling === '') || $resubmit || $ownDraft))) throw new Exception('Only Draft records or charges returned by Billing can be edited.');
            $existingPair = $recordId > 0 ? acd_pair($conn, $recordId) : null;
            if ($na && $existingPair) throw new Exception('This record already has a linked Employee Charge, so it cannot be changed to N/A.');
            $detailsEntry = !empty($_POST['charges_details']) || $existingPair;
            if ($detailsEntry && !in_array($category, ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES','NOT_APPLICABLE'], true)) throw new Exception('Select a valid Charges Type.');

            [$transactionDate, $year, $month, $quarter] = acm_period_from_values($_POST['transaction_date'] ?? '', $_POST['report_year'] ?? 0, $_POST['report_month'] ?? 0);
            $businessGroup = strtoupper(trim((string)($_POST['business_group'] ?? '')));
            $area = acm_normalize_area_ho($_POST['area_ho'] ?? '');
            $branch = strtoupper(trim((string)($_POST['branch_section'] ?? '')));
            $company = acm_normalize_company($_POST['company'] ?? '');
            if ($detailsEntry) {
                $loc = acm_resolve_location($acmActor, $_POST['location'] ?? '', $_POST['ho_department'] ?? '', $_POST['ho_section'] ?? '', $area, $branch, $businessGroup, $existing ?: null);
                $area = $loc['area']; $branch = $loc['branch']; $businessGroup = $loc['group'];
                if ($loc['company'] !== null) $company = $loc['company'];
            } else {
            if ($acmActor['kind'] === 'RETAIL' && $branch !== $acmActor['branch']) throw new Exception('Branch accounts can only submit charges for their own branch.');
            if (!$isAudit) {
                $entryBranches = acd_entry_catalog()['branches'];
                $mappedBranch = $entryBranches[$branch] ?? null;
                if (!$mappedBranch && (!$existing || strtoupper(trim($existing['branch_section'])) !== $branch)) {
                    throw new Exception('Select a Branch / Section from the Directory.');
                }
                if ($mappedBranch) {
                    if ($businessGroup !== '' && $businessGroup !== $mappedBranch['group']) {
                        throw new Exception('The selected Branch / Section does not belong to this SW / Ocampos group.');
                    }
                    $businessGroup = $mappedBranch['group'];
                    $area = $mappedBranch['area'];
                    $company = acm_normalize_company($mappedBranch['company']);
                }
            }
            }
            $controlNo = trim((string)($_POST['control_no'] ?? ''));
            $employeeCode = trim((string)($_POST['employee_code'] ?? ''));
            $employeeName = trim((string)($_POST['employee_name'] ?? ''));
            $employeeStatus = strtoupper(trim((string)($_POST['employee_status'] ?? '')));
            $chargeStatus = acm_charge_status_clean($_POST['charge_status'] ?? '', $existing['charge_status'] ?? '');
            if ($chargeStatus === null) throw new Exception('Select a valid Charges Status.');
            $detailCategory = strtoupper(trim((string)($_POST['detail_category'] ?? '')));
            $negativeCategory = strtoupper(trim((string)($_POST['negative_category'] ?? '')));
            $positiveCategory = strtoupper(trim((string)($_POST['positive_category'] ?? '')));
            $code = trim((string)($_POST['code'] ?? ''));
            $codeNegative = trim((string)($_POST['code_negative'] ?? ''));
            $qtyNegative = abs((float)($_POST['qty_negative'] ?? 0));
            $codePositive = trim((string)($_POST['code_positive'] ?? ''));
            $qtyPositive = abs((float)($_POST['qty_positive'] ?? 0));
            $particular = trim((string)($_POST['particular'] ?? ''));
            $quantity = abs((float)($_POST['quantity'] ?? 0));
            $amount = (float)($_POST['charge_amount'] ?? 0);
            $remarks = trim((string)($_POST['remarks'] ?? ''));
            // New entries always go to Billing as DRAFT + SUBMITTED; only an Audit edit of a legacy Draft may still post directly.
            $postNow = false; // John 2026-11-28: nothing posts without Billing approval; a saved legacy Draft is sent to Billing below.
            $status = $postNow ? 'POSTED' : 'DRAFT';
            $allowDuplicate = ($isAudit && !empty($_POST['allow_duplicate'])) ? 1 : 0;

            $chargeItems = null;
            if ($na) {
                $amount = 0; $quantity = 0;
                $detailCategory = $negativeCategory = $positiveCategory = $code = $particular = $codeNegative = $codePositive = '';
                $qtyNegative = $qtyPositive = 0;
            } elseif ($detailsEntry && isset($_POST['items'])) {
                if (!is_array($_POST['items']) || !isset($_POST['item_count']) ||
                    !is_scalar($_POST['item_count']) || intval($_POST['item_count']) !== count($_POST['items'])) {
                    throw new Exception('Incomplete item submission. Reload and submit all items again.');
                }
                $oldItems = $existing ? aci_load($conn, $recordId) : [];
                [$chargeItems, $itemSummary] = aci_prepare($category, $_POST['items'], $oldItems, $existing);
                $detailCategory = $itemSummary['detail_category'];
                $negativeCategory = $itemSummary['negative_category'];
                $positiveCategory = $itemSummary['positive_category'];
                $code = $itemSummary['code'];
                $particular = $itemSummary['particular'];
                $codeNegative = $itemSummary['code_negative'];
                $codePositive = $itemSummary['code_positive'];
                $qtyNegative = $itemSummary['qty_negative'];
                $qtyPositive = $itemSummary['qty_positive'];
                $quantity = $itemSummary['quantity'];
                $amount = $itemSummary['charge_amount'];
            } elseif ($detailsEntry) {
                throw new Exception('Reload Charges Details to edit its item rows.');
            }

            if ($branch === '') throw new Exception($detailsEntry ? 'Select a Location.' : 'Branch / Section is required.');
            if ($company !== '' && !isset($companyOptionMap[$company])) throw new Exception('Select a valid Company from the Audit Company masterlist.');
            if (!$na && $amount <= 0) throw new Exception('Charge amount must be greater than zero. Use Reverse for corrections, not a negative manual amount.');
            if (($detailsEntry || $category === 'EMPLOYEE') && $employeeName === '') throw new Exception('Employee name is required.');
            if ($category === 'SR' && ($codeNegative === '' || $codePositive === '' || $qtyNegative <= 0 || $qtyPositive <= 0)) throw new Exception('SR requires negative/positive codes and quantities.');
            if ($category === 'ACCOUNTABILITY' && $particular === '') throw new Exception('Accountable particular is required.');
            if (in_array($category, ['LOST_PRODUCT', 'SERVICES', 'OTHER_CHARGES'], true) && $code === '' && $particular === '') throw new Exception('Code or particular is required.');
            if ($category === 'EMPLOYEE' && $quantity <= 0) $quantity = 1;
            if ($category === 'SR' && $chargeItems === null) $quantity = max($qtyNegative, $qtyPositive);
            if ($detailsEntry && !$na && $quantity <= 0) throw new Exception('Quantity must be greater than zero.');
            if (!$existing && !$detailsEntry) throw new Exception('Use Charges Details for new entries.');
            if ($detailsEntry) {
                if ($category === 'SR') {
                    $detailCategory = ''; $code = ''; $particular = '';
                } else {
                    $negativeCategory = ''; $positiveCategory = '';
                    $codeNegative = ''; $codePositive = ''; $qtyNegative = 0; $qtyPositive = 0;
                }
            }

            if ($detailsEntry && $chargeItems === null) acd_entry_validate($category, $detailCategory, $negativeCategory, $positiveCategory, $existing);

            $dupParts = [
                "category=" . acm_q($conn, $category),
                "report_year=" . intval($year),
                "report_month=" . intval($month),
                "branch_section=" . acm_q($conn, $branch),
                "COALESCE(control_no,'')=" . acm_q($conn, $controlNo),
                "ABS(charge_amount-(" . (float)$amount . "))<0.001"
            ];
            if ($category === 'EMPLOYEE') $dupParts[] = "COALESCE(employee_name,'')=" . acm_q($conn, $employeeName);
            elseif ($category === 'SR') $dupParts[] = "COALESCE(code_negative,'')=" . acm_q($conn, $codeNegative) . " AND COALESCE(code_positive,'')=" . acm_q($conn, $codePositive);
            else $dupParts[] = "COALESCE(code,'')=" . acm_q($conn, $code);
            if ($recordId > 0) $dupParts[] = 'id<>' . $recordId;
            $dupParts[] = "(COALESCE(billing_status,'')<>'DRAFT' OR created_by=" . intval($userId) . ')'; // other users' private Drafts are not duplicates
            $duplicateCount = $na ? 0 : acm_count($conn, 'SELECT COUNT(*) AS total FROM audit_charge_monitoring WHERE ' . implode(' AND ', $dupParts));
            if ($duplicateCount > 0 && !$allowDuplicate) throw new Exception($isAudit ? 'Possible duplicate found. Review the record, then tick Allow duplicate only when it is valid.' : 'Possible duplicate found. Check Records or ask Audit.');

            [$attachmentPath, $attachmentName] = acm_save_attachment('attachment', $existing['attachment_path'] ?? '', $existing['attachment_name'] ?? '');
            $dateSql = $transactionDate ? acm_q($conn, $transactionDate) : 'NULL';
            $postedSql = $postNow ? 'NOW()' : 'NULL';
            if ($existing) {
                $sql = "UPDATE audit_charge_monitoring SET
                    category=" . acm_q($conn, $category) . ", detail_category=" . acm_q($conn, $detailCategory) . ", negative_category=" . acm_q($conn, $negativeCategory) . ", positive_category=" . acm_q($conn, $positiveCategory) . ", transaction_date={$dateSql}, report_year={$year}, report_month={$month}, report_quarter={$quarter},
                    business_group=" . acm_q($conn, $businessGroup) . ", area_ho=" . acm_q($conn, $area) . ", branch_section=" . acm_q($conn, $branch) . ", company=" . acm_q($conn, $company) . ", control_no=" . acm_q($conn, $controlNo) . ",
                    employee_code=" . acm_q($conn, $employeeCode) . ", employee_name=" . acm_q($conn, $employeeName) . ", employee_status=" . acm_q($conn, $employeeStatus) . ", charge_status=" . acm_q($conn, $chargeStatus) . ",
                    code=" . acm_q($conn, $code) . ", code_negative=" . acm_q($conn, $codeNegative) . ", qty_negative={$qtyNegative}, code_positive=" . acm_q($conn, $codePositive) . ", qty_positive={$qtyPositive},
                    particular=" . acm_q($conn, $particular) . ", quantity={$quantity}, charge_amount={$amount}, status=" . acm_q($conn, $status) . ", remarks=" . acm_q($conn, $remarks) . ",
                    attachment_path=" . acm_q($conn, $attachmentPath) . ", attachment_name=" . acm_q($conn, $attachmentName) . ", duplicate_override={$allowDuplicate},
                    posted_by=" . ($postNow ? $userId : 'NULL') . ", posted_by_email=" . ($postNow ? acm_q($conn, $userEmail) : 'NULL') . ", posted_at={$postedSql}"
                    . ($resubmit ? ", billing_status='SUBMITTED', resubmit_count=resubmit_count+1" : ($existingBilling === '' || $ownDraft ? ", billing_status=" . acm_q($conn, $ownDraft ? $saveMode : 'SUBMITTED') . (($ownDraft ? $saveMode : 'SUBMITTED') === 'SUBMITTED' ? ', billing_at=NOW()' : '') . ", submitter_department=" . acm_q($conn, $acmActor['dept']) . ', submitter_section=' . acm_q($conn, $acmActor['section']) . ', submitter_branch=' . ($acmActor['kind'] === 'RETAIL' ? acm_q($conn, $acmActor['branch']) : 'NULL') : '')) . "
                    WHERE id={$recordId} AND status='DRAFT' AND " . ($resubmit ? "billing_status='RETURNED'" : ($ownDraft ? "billing_status='DRAFT'" : 'billing_status IS NULL'));
                if (!mysqli_query($conn, $sql) || ($resubmit && mysqli_affected_rows($conn) !== 1)) throw new Exception('Unable to update the Draft record.');
                acd_log($conn, $recordId, $existing['record_no'], $resubmit ? 'BILLING_RESUBMIT' : ($ownDraft && $saveMode === 'SUBMITTED' ? 'DRAFT_SUBMIT' : ($postNow ? 'UPDATE_AND_POST' : 'UPDATE_DRAFT')), $resubmit ? 'RETURNED' : 'DRAFT', $resubmit ? 'SUBMITTED' : $status, $remarks, $userId, $userEmail);
                $savedId = $recordId;
            } else {
                $recordNo = acm_record_no($conn, $category);
                $sql = "INSERT INTO audit_charge_monitoring
                    (record_no,category,detail_category,negative_category,positive_category,transaction_date,report_year,report_month,report_quarter,business_group,area_ho,branch_section,company,control_no,employee_code,employee_name,employee_status,charge_status,code,code_negative,qty_negative,code_positive,qty_positive,particular,quantity,charge_amount,status,remarks,attachment_path,attachment_name,duplicate_override,created_by,created_by_email,posted_by,posted_by_email,posted_at,billing_status,billing_at,submitter_department,submitter_section,submitter_branch)
                    VALUES (" . acm_q($conn, $recordNo) . ',' . acm_q($conn, $category) . ',' . acm_q($conn, $detailCategory) . ',' . acm_q($conn, $negativeCategory) . ',' . acm_q($conn, $positiveCategory) . ",{$dateSql},{$year},{$month},{$quarter}," . acm_q($conn, $businessGroup) . ',' . acm_q($conn, $area) . ',' . acm_q($conn, $branch) . ',' . acm_q($conn, $company) . ',' . acm_q($conn, $controlNo) . ',' . acm_q($conn, $employeeCode) . ',' . acm_q($conn, $employeeName) . ',' . acm_q($conn, $employeeStatus) . ',' . acm_q($conn, $chargeStatus) . ',' . acm_q($conn, $code) . ',' . acm_q($conn, $codeNegative) . ",{$qtyNegative}," . acm_q($conn, $codePositive) . ",{$qtyPositive}," . acm_q($conn, $particular) . ",{$quantity},{$amount}," . acm_q($conn, $status) . ',' . acm_q($conn, $remarks) . ',' . acm_q($conn, $attachmentPath) . ',' . acm_q($conn, $attachmentName) . ",{$allowDuplicate},{$userId}," . acm_q($conn, $userEmail) . ',' . ($postNow ? $userId : 'NULL') . ',' . ($postNow ? acm_q($conn, $userEmail) : 'NULL') . ",{$postedSql}," . acm_q($conn, $saveMode) . ',' . ($saveMode === 'SUBMITTED' ? 'NOW()' : 'NULL') . ','
                    . acm_q($conn, $acmActor['dept']) . ',' . acm_q($conn, $acmActor['section']) . ',' . ($acmActor['kind'] === 'RETAIL' ? acm_q($conn, $acmActor['branch']) : 'NULL') . ')';
                if (!mysqli_query($conn, $sql)) { error_log('charges_monitoring save: ' . mysqli_error($conn)); throw new Exception('Unable to save charge.'); }
                $savedId = intval(mysqli_insert_id($conn));
                acd_log($conn, $savedId, $recordNo, $saveMode === 'DRAFT' ? 'CREATE_DRAFT' : 'CREATE_SUBMITTED', '', $saveMode, $remarks, $userId, $userEmail);
                if (isset($_POST['form_token'])) ap_form_token_done($_POST['form_token'], $savedId);
            }
            if ($chargeItems !== null) aci_save($conn, $savedId, $chargeItems, $userId, $userEmail, $status);
            unset($_SESSION['acd_entry_retry']);
            if (!$na) acd_sync($conn, $savedId, $userId, $userEmail, $postNow ? 'DETAILS_SAVE_AND_POST' : 'DETAILS_SAVE_DRAFT', $detailsEntry);
            if (!mysqli_commit($conn)) throw new Exception('Unable to commit Charges Details.');
            acm_flash('success', $saveMode === 'DRAFT' ? 'Draft saved.' : (!$existing || $ownDraft ? 'Charge submitted to Billing.' : ($resubmit ? 'Charge resubmitted to Billing.' : 'Draft saved successfully.')));
            acm_redirect(['view' => $acmRecordsView, 'type' => $category, 'record' => $savedId]);
        }

        if (in_array($action, ['post_record', 'cancel_record', 'reverse_record'], true)) {
            $recordId = intval($_POST['record_id'] ?? 0);
            mysqli_begin_transaction($conn);
            $recordId = acd_lock($conn, $recordId);
            $record = acm_get_record($conn, $recordId, $acmScope);
            if (!$record) throw new Exception('Charge record not found.');
            $oldStatus = strtoupper((string)$record['status']);
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($action === 'post_record') {
                throw new Exception('Charges are posted by Billing approval only.');
            } elseif ($action === 'cancel_record') {
                if (!in_array($oldStatus, ['DRAFT', 'POSTED'], true)) throw new Exception('This record can no longer be cancelled.');
                if ($reason === '') throw new Exception('Cancellation reason is required.');
                $newStatus = 'CANCELLED'; $logAction = 'CANCEL';
                // A Draft still in the Billing flow must leave Billing Review too.
                $extra = ", billing_status=IF(billing_status IN ('SUBMITTED','RECEIVED','RETURNED'),'CANCELLED',billing_status)";
            } else {
                if (!$isAudit) throw new RuntimeException('You are not allowed to do this.', 403); // Audit only, never the submitter (checked again here, not only by the default-deny gate above)
                if (!acm_can_reverse($record)) throw new Exception('Only submitted charges can be reversed.');
                if ($reason === '') throw new Exception('Reversal reason is required.');
                $newStatus = 'REVERSED'; $logAction = 'REVERSE';
                // Takes effect at once (no Billing acknowledgement); a charge still in Billing Review leaves that queue like a cancel does.
                $extra = ", billing_status=IF(billing_status IN ('SUBMITTED','RECEIVED'),'CANCELLED',billing_status)";
            }
            $reasonSql = $reason !== '' ? ', remarks=CONCAT(COALESCE(remarks,\'\'), ' . acm_q($conn, "\n{$logAction}: {$reason}") . ')' : '';
            if (!mysqli_query($conn, "UPDATE audit_charge_monitoring SET status=" . acm_q($conn, $newStatus) . "{$extra}{$reasonSql} WHERE id={$recordId} AND status=" . acm_q($conn, $oldStatus)) || mysqli_affected_rows($conn) !== 1) throw new Exception('Unable to update charge status.');
            acd_log($conn, $recordId, $record['record_no'], $logAction, $oldStatus, $newStatus, $reason, $userId, $userEmail);
            acd_sync($conn, $recordId, $userId, $userEmail, $logAction);
            if (!mysqli_commit($conn)) throw new Exception('Unable to commit charge status.');
            acm_flash('success', acm_display_status($newStatus) . ' saved.');
            acm_redirect(['view' => 'records', 'type' => $record['category'], 'record' => $recordId]);
        }

        if ($action === 'add_settlement') {
            $recordId = intval($_POST['record_id'] ?? 0);
            mysqli_begin_transaction($conn);
            $recordId = acd_lock($conn, $recordId);
            $record = acm_get_record($conn, $recordId, $acmScope);
            if (!$record || !in_array($record['status'], ['POSTED', 'CLOSED'], true)) throw new Exception('Settlement can only be recorded against a Posted charge.');
            $settlementType = strtoupper(trim((string)($_POST['settlement_type'] ?? '')));
            $allowedTypes = ['EMPLOYEE_DEDUCTION', 'PRIME_COLLECTION', 'OTHER_COLLECTION', 'REVERSAL'];
            if (!in_array($settlementType, $allowedTypes, true)) throw new Exception('Invalid settlement type.');
            $amount = (float)($_POST['settlement_amount'] ?? 0);
            if ($amount <= 0) throw new Exception('Settlement amount must be greater than zero.');
            $date = acm_date_value($_POST['settlement_date'] ?? '') ?: date('Y-m-d');
            $reference = trim((string)($_POST['settlement_reference'] ?? ''));
            $remarks = trim((string)($_POST['settlement_remarks'] ?? ''));
            $chargeAmount = max(0, (float)$record['charge_amount']);
            $existingSettled = max(0, (float)$record['settled_amount']);
            if (($existingSettled + $amount) > ($chargeAmount + 0.005)) throw new Exception('Settlement exceeds the remaining balance of ' . acm_money(max(0, $chargeAmount - $existingSettled)) . '.');

            $stmt = mysqli_prepare($conn, "INSERT INTO audit_charge_monitoring_settlements (charge_id, settlement_type, amount, settlement_date, reference_no, remarks, created_by, created_by_email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception('Unable to prepare settlement.');
            mysqli_stmt_bind_param($stmt, 'isdsssis', $recordId, $settlementType, $amount, $date, $reference, $remarks, $userId, $userEmail);
            if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to save settlement.');
            $settlementId = intval(mysqli_insert_id($conn));
            mysqli_stmt_close($stmt);
            acd_sync_settlement($conn, $recordId, $settlementId);
            $newSettled = $existingSettled + $amount;
            $newStatus = $newSettled + 0.005 >= $chargeAmount ? 'CLOSED' : 'POSTED';
            acd_query($conn, "UPDATE audit_charge_monitoring SET status=" . acm_q($conn, $newStatus) . ', closed_at=' . ($newStatus === 'CLOSED' ? 'NOW()' : 'NULL') . " WHERE id={$recordId}");
            acd_log($conn, $recordId, $record['record_no'], 'ADD_SETTLEMENT', $record['status'], $newStatus, $settlementType . ' ' . acm_money($amount) . ($reference ? ' / ' . $reference : ''), $userId, $userEmail);
            acd_sync($conn, $recordId, $userId, $userEmail, 'ADD_SETTLEMENT');
            if (!mysqli_commit($conn)) throw new Exception('Unable to commit settlement.');
            acm_flash('success', 'Settlement recorded. Remaining balance updated automatically.');
            acm_redirect(['view' => 'records', 'type' => $record['category'], 'record' => $recordId]);
        }

        if ($action === 'save_bulk_records') {
            $category = strtoupper(trim((string)($_POST['category'] ?? '')));
            if (!acm_valid_category($category)) throw new Exception('Invalid bulk charge category.');
            $rows = $_POST['rows'] ?? [];
            if (!is_array($rows)) throw new Exception('Invalid bulk entry data.');
            if (count($rows) > 100) throw new Exception('Bulk Entry supports a maximum of 100 rows per save.');

            $batchLocation = $_POST['location'] ?? '';
            $prepared = [];
            $errors = [];
            $batchKeys = [];
            foreach ($rows as $index => $row) {
                if (!is_array($row)) continue;
                $rowNo = intval($index) + 1;
                $hasData = false;
                foreach (['branch_section','area_ho','ho_department','ho_section','company','control_no','employee_code','employee_name','employee_status','charge_status','detail_category','negative_category','positive_category','code','code_negative','qty_negative','code_positive','qty_positive','particular','charge_amount','remarks'] as $key) {
                    if (trim((string)($row[$key] ?? '')) !== '') { $hasData = true; break; }
                }
                if (!$hasData) continue;

                [$transactionDate, $year, $month, $quarter] = acm_period_from_values($row['transaction_date'] ?? '', 0, 0);
                $businessGroup = strtoupper(trim((string)($row['business_group'] ?? '')));
                $area = acm_normalize_area_ho($row['area_ho'] ?? '');
                $branch = strtoupper(trim((string)($row['branch_section'] ?? '')));
                $company = acm_normalize_company($row['company'] ?? '');
                $controlNo = trim((string)($row['control_no'] ?? ''));
                $employeeCode = trim((string)($row['employee_code'] ?? ''));
                $employeeName = trim((string)($row['employee_name'] ?? ''));
                $employeeStatus = strtoupper(trim((string)($row['employee_status'] ?? '')));
                $chargeStatus = acm_charge_status_clean($row['charge_status'] ?? '');
                $detailCategory = strtoupper(trim((string)($row['detail_category'] ?? '')));
                $negativeCategory = strtoupper(trim((string)($row['negative_category'] ?? '')));
                $positiveCategory = strtoupper(trim((string)($row['positive_category'] ?? '')));
                $code = trim((string)($row['code'] ?? ''));
                $codeNegative = trim((string)($row['code_negative'] ?? ''));
                $qtyNegative = abs((float)($row['qty_negative'] ?? 0));
                $codePositive = trim((string)($row['code_positive'] ?? ''));
                $qtyPositive = abs((float)($row['qty_positive'] ?? 0));
                $particular = trim((string)($row['particular'] ?? ''));
                $quantity = abs((float)($row['quantity'] ?? 0));
                $amount = (float)($row['charge_amount'] ?? 0);
                $remarks = trim((string)($row['remarks'] ?? ''));

                $rowErrors = [];
                try {
                    $loc = acm_resolve_location($acmActor, $batchLocation, $row['ho_department'] ?? '', $row['ho_section'] ?? '', $area, $branch, $businessGroup, null);
                    $area = $loc['area']; $branch = $loc['branch']; $businessGroup = $loc['group'];
                    if ($loc['company'] !== null) $company = $loc['company'];
                } catch (Exception $e) {
                    $rowErrors[] = rtrim($e->getMessage(), '.');
                }
                if ($company !== '' && !isset($companyOptionMap[$company])) $rowErrors[] = 'Company must come from the Audit Company masterlist';
                if ($amount <= 0) $rowErrors[] = 'Charge amount must be greater than zero';
                if ($chargeStatus === null) $rowErrors[] = 'Select a valid Charges Status';
                if ($category === 'EMPLOYEE') {
                    if ($employeeName === '') $rowErrors[] = 'Employee name is required';
                    $quantity = 1;
                } elseif ($category === 'SR') {
                    if ($codeNegative === '' || $codePositive === '' || $qtyNegative <= 0 || $qtyPositive <= 0) $rowErrors[] = 'Negative/positive codes and quantities are required';
                    $quantity = max($qtyNegative, $qtyPositive);
                } elseif ($category === 'ACCOUNTABILITY') {
                    if ($particular === '') $rowErrors[] = 'Particular is required';
                    if ($quantity <= 0) $rowErrors[] = 'Quantity must be greater than zero';
                } else {
                    if ($code === '' && $particular === '') $rowErrors[] = 'Code or particular is required';
                    if ($quantity <= 0) $rowErrors[] = 'Quantity must be greater than zero';
                }

                $duplicateKey = hash('sha256', implode('|', [
                    $category, $year, $month, $branch, $controlNo, number_format($amount, 2, '.', ''),
                    $category === 'EMPLOYEE' ? $employeeName : ($category === 'SR' ? $codeNegative . '>' . $codePositive : $code)
                ]));
                if (isset($batchKeys[$duplicateKey])) $rowErrors[] = 'Possible duplicate of Bulk Row ' . $batchKeys[$duplicateKey];
                else $batchKeys[$duplicateKey] = $rowNo;

                if (!$rowErrors) {
                    $dupParts = [
                        "category=" . acm_q($conn, $category),
                        "report_year=" . intval($year),
                        "report_month=" . intval($month),
                        "branch_section=" . acm_q($conn, $branch),
                        "COALESCE(control_no,'')=" . acm_q($conn, $controlNo),
                        "ABS(charge_amount-(" . (float)$amount . "))<0.001"
                    ];
                    if ($category === 'EMPLOYEE') $dupParts[] = "COALESCE(employee_name,'')=" . acm_q($conn, $employeeName);
                    elseif ($category === 'SR') $dupParts[] = "COALESCE(code_negative,'')=" . acm_q($conn, $codeNegative) . " AND COALESCE(code_positive,'')=" . acm_q($conn, $codePositive);
                    else $dupParts[] = "COALESCE(code,'')=" . acm_q($conn, $code);
                    if (acm_count($conn, 'SELECT COUNT(*) AS total FROM audit_charge_monitoring WHERE ' . implode(' AND ', $dupParts)) > 0) {
                        $rowErrors[] = 'Possible duplicate already exists in Records';
                    }
                }

                if ($rowErrors) {
                    $errors[] = 'Row ' . $rowNo . ': ' . implode('; ', $rowErrors) . '.';
                    continue;
                }

                $prepared[] = compact(
                    'transactionDate', 'year', 'month', 'quarter', 'businessGroup', 'detailCategory', 'negativeCategory', 'positiveCategory', 'area', 'branch', 'company', 'controlNo',
                    'employeeCode', 'employeeName', 'employeeStatus', 'chargeStatus', 'code', 'codeNegative', 'qtyNegative',
                    'codePositive', 'qtyPositive', 'particular', 'quantity', 'amount', 'remarks'
                );
            }

            if ($errors) {
                $message = implode(' ', array_slice($errors, 0, 8));
                if (count($errors) > 8) $message .= ' Plus ' . (count($errors) - 8) . ' more row error(s).';
                throw new Exception('Bulk Entry was not saved. ' . $message);
            }
            if (!$prepared) throw new Exception('Add at least one complete Bulk Entry row.');

            mysqli_begin_transaction($conn);
            foreach ($prepared as $data) {
                $recordNo = acm_record_no($conn, $category);
                $dateSql = $data['transactionDate'] ? acm_q($conn, $data['transactionDate']) : 'NULL';
                $sql = "INSERT INTO audit_charge_monitoring
                    (record_no,category,detail_category,negative_category,positive_category,transaction_date,report_year,report_month,report_quarter,business_group,area_ho,branch_section,company,control_no,employee_code,employee_name,employee_status,charge_status,code,code_negative,qty_negative,code_positive,qty_positive,particular,quantity,charge_amount,status,remarks,duplicate_override,created_by,created_by_email" . ($category === 'EMPLOYEE' ? '' : ',billing_status,billing_at,submitter_department,submitter_section,submitter_branch') . ")
                    VALUES (" . acm_q($conn, $recordNo) . ',' . acm_q($conn, $category) . ',' . acm_q($conn, $data['detailCategory']) . ',' . acm_q($conn, $data['negativeCategory']) . ',' . acm_q($conn, $data['positiveCategory']) . ",{$dateSql}," . intval($data['year']) . ',' . intval($data['month']) . ',' . intval($data['quarter']) . ',' .
                    acm_q($conn, $data['businessGroup']) . ',' . acm_q($conn, $data['area']) . ',' . acm_q($conn, $data['branch']) . ',' . acm_q($conn, $data['company']) . ',' . acm_q($conn, $data['controlNo']) . ',' .
                    acm_q($conn, $data['employeeCode']) . ',' . acm_q($conn, $data['employeeName']) . ',' . acm_q($conn, $data['employeeStatus']) . ',' . acm_q($conn, $data['chargeStatus']) . ',' .
                    acm_q($conn, $data['code']) . ',' . acm_q($conn, $data['codeNegative']) . ',' . (float)$data['qtyNegative'] . ',' . acm_q($conn, $data['codePositive']) . ',' . (float)$data['qtyPositive'] . ',' .
                    acm_q($conn, $data['particular']) . ',' . (float)$data['quantity'] . ',' . (float)$data['amount'] . ",'DRAFT'," . acm_q($conn, $data['remarks']) . ",0,{$userId}," . acm_q($conn, $userEmail)
                    . ($category === 'EMPLOYEE' ? '' : ",'SUBMITTED',NOW()," . acm_q($conn, $acmActor['dept']) . ',' . acm_q($conn, $acmActor['section']) . ',' . ($acmActor['kind'] === 'RETAIL' ? acm_q($conn, $acmActor['branch']) : 'NULL')) . ')';
                if (!mysqli_query($conn, $sql)) { error_log('charges_monitoring bulk: ' . mysqli_error($conn)); throw new Exception('Unable to save a Bulk Entry row.'); }
                $savedId = intval(mysqli_insert_id($conn));
                acm_log($conn, $savedId, $recordNo, $category === 'EMPLOYEE' ? 'CREATE_DRAFT_BULK' : 'CREATE_SUBMITTED_BULK', '', $category === 'EMPLOYEE' ? 'DRAFT' : 'SUBMITTED', 'Created through Bulk Entry.', $userId, $userEmail);
            }
            mysqli_commit($conn);
            if ($category === 'EMPLOYEE') {
                acm_flash('success', number_format(count($prepared)) . ' Bulk Entry drafts saved. Review them in Records before posting.');
                acm_redirect(['view' => 'records', 'type' => $category, 'status' => 'DRAFT']);
            }
            acm_flash('success', number_format(count($prepared)) . ' charges submitted to Billing.');
            acm_redirect(['view' => $acmRecordsView, 'type' => $category]);
        }

        if ($action === 'delete_imported_audit_data') {
            if (!$canResetAuditImport) throw new Exception('Only the Audit Team Coordinator or System Admin can delete imported Audit data.');
            $confirmation = strtoupper(trim((string)($_POST['delete_confirmation'] ?? '')));
            if ($confirmation !== 'DELETE IMPORTED DATA') {
                throw new Exception('Type DELETE IMPORTED DATA exactly to confirm the reset.');
            }
            $resetStats = acm_delete_imported_audit_data($conn, $systemAdminActionUserId, $systemAdminActionEmail);
            acm_flash(
                'success',
                number_format($resetStats['deleted_records']) . ' imported Audit records were deleted. '
                . number_format($resetStats['preserved_manual_records']) . ' manual record(s) were preserved. '
                . 'You can now import the verified workbook from a clean baseline.'
            );
            acm_redirect(['view' => 'import']);
        }

        if ($action === 'upload_import') {
            [$originalName, $storedPath, $localPath] = acm_save_import_upload('import_file');
            mysqli_begin_transaction($conn);
            try {
                $batchId = acm_create_import_batch($conn, $originalName, $storedPath, $localPath, $userId, $userEmail);
                mysqli_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                throw $e;
            }
            acm_flash('success', 'Excel read successfully. Review the preview before importing.');
            acm_redirect(['view' => 'import', 'batch' => $batchId]);
        }

        if ($action === 'commit_import') {
            $batchId = intval($_POST['batch_id'] ?? 0);
            $importMode = (string)($_POST['import_mode'] ?? ($canResetAuditImport ? 'append' : 'upsert'));
            $importMode = $importMode === 'append' ? 'append' : 'upsert';
            if ($importMode === 'append' && !$canResetAuditImport) throw new Exception('Only the Audit Team Coordinator or System Admin can add to existing data.');
            $importStats = acm_commit_import_batch($conn, $batchId, $userId, $userEmail, $importMode);
            acm_flash(
                'success',
                'Import completed' . ($importMode === 'append' ? ' (Add to existing data)' : '') . ': '
                . number_format($importStats['new']) . ' new, '
                . number_format($importStats['updated']) . ' updated, '
                . number_format($importStats['unchanged']) . ' unchanged'
                . ($importMode === 'append' ? ', ' . number_format($importStats['skipped']) . ' already existing skipped' : '') . '. '
                . 'No matching Audit record was duplicated.'
            );
            acm_redirect(['view' => 'import', 'batch' => $batchId]);
        }

        if ($action === 'undo_import') {
            $batchId = intval($_POST['batch_id'] ?? 0);
            $removed = acm_undo_import_batch($conn, $batchId, $userId, $userEmail);
            acm_flash('success', number_format($removed) . ' imported records were removed. Other Charges Report records were not changed.');
            acm_redirect(['view' => 'import', 'batch' => $batchId]);
        }
    } catch (Throwable $e) {
        @mysqli_rollback($conn);
        if ($e instanceof mysqli_sql_exception) {
            error_log('charges_monitoring: ' . $e->getMessage());
            acm_flash('error', 'Something went wrong while saving. Please try again.');
        } else {
            acm_flash('error', $e->getMessage());
        }
        $redirect = ['view' => $view];
        if (in_array($view, ['entry', 'bulk', 'records'], true)) $redirect = ['view' => $view, 'type' => $type ?: ($_POST['category'] ?? 'EMPLOYEE')];
        if ($view === 'entry' && !empty($_POST['charges_details'])) {
            $entryFields = ['transaction_date','business_group','branch_section','area_ho','location','ho_department','ho_section','company','control_no',
                'employee_code','employee_name','employee_status','charge_status','detail_category',
                'negative_category','positive_category','code','code_negative','qty_negative',
                'code_positive','qty_positive','particular','quantity','charge_amount','remarks','category','record_id','allow_duplicate'];
            $retry = [];
            foreach ($entryFields as $field) if (isset($_POST[$field]) && is_scalar($_POST[$field])) $retry[$field] = (string)$_POST[$field];
            if (isset($_POST['items']) && is_array($_POST['items'])) {
                $retry['items'] = [];
                foreach (array_slice($_POST['items'], 0, 100) as $item) {
                    if (!is_array($item)) continue;
                    $retry['items'][] = array_map(function ($value) { return is_scalar($value) ? substr((string)$value, 0, 1024) : ''; },
                        array_intersect_key($item, array_flip(['detail_category','negative_category','positive_category','code','code_negative','code_positive','particular','quantity','qty_negative','qty_positive','unit_price','amount'])));
                }
            }
            $_SESSION['acd_entry_retry'] = $retry;
            $redirect['type'] = $_POST['category'] ?? '';
            if (!empty($_POST['record_id'])) {
                $redirect['record'] = intval($_POST['record_id']);
                $redirect['edit'] = 1;
            }
        }
        if ($view === 'import') $redirect = ['view' => 'import', 'batch' => intval($_POST['batch_id'] ?? 0)];
        acm_redirect($redirect);
    }
}

$success = acm_get_flash('success');
$error = acm_get_flash('error');

$fixedCategory = ($view === 'records' && !$isAllRecords) ? $type : '';
if ($view === 'dashboard') {
    $requestedPeriod = strtolower(trim((string)($_GET['period'] ?? 'monthly')));
    if ($requestedPeriod === 'quarterly') $_GET['month'] = 0;
    else $_GET['quarter'] = 0;
}
$filters = acm_filter_state($conn, $fixedCategory);
$whereSql = implode(' AND ', $filters['where']);

if ($view === 'import' && !empty($_GET['download']) && strtolower((string)$_GET['download']) === 'issues') {
    $downloadBatchId = intval($_GET['batch'] ?? 0);
    $batchRows = acm_rows($conn, "SELECT * FROM audit_charge_monitoring_import_batches WHERE id={$downloadBatchId} LIMIT 1");
    if (!$batchRows) { http_response_code(404); exit('Import batch not found.'); }
    $issueRows = acm_rows($conn, "SELECT * FROM audit_charge_monitoring_import_rows WHERE batch_id={$downloadBatchId} AND validation_status IN ('WARNING','DUPLICATE','ERROR') ORDER BY source_sheet,source_row");
    $safeFile = preg_replace('/[^A-Za-z0-9._-]+/', '-', pathinfo($batchRows[0]['original_file_name'], PATHINFO_FILENAME));
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safeFile . '-IMPORT-ISSUES.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sheet','Row','Category','Import Action','Validation','Issue','Branch / Section','Control No.','Employee / Code','Amount']);
    foreach ($issueRows as $row) {
        $payload = json_decode((string)$row['payload_json'], true) ?: [];
        $who = ($payload['employee_name'] ?? '') ?: (($payload['code'] ?? '') ?: ($payload['code_negative'] ?? ''));
        fputcsv($out, [$row['source_sheet'],intval($row['source_row']),acm_category_label($row['category']),acm_import_action_label($row['import_action'] ?? ''),acm_import_status_label($row['validation_status']),$row['validation_message'],$payload['branch_section'] ?? '',$payload['control_no'] ?? '',$who,$payload['charge_amount'] ?? 0]);
    }
    fclose($out);
    exit;
}

if (!empty($_GET['export']) && strtolower((string)$_GET['export']) === 'xlsx') {
    $exportRows = acm_rows($conn, "SELECT c.*, COALESCE(s.settled_amount,0) settled_amount,
        GREATEST(CASE WHEN c.charge_amount>0 AND c.status NOT IN ('CANCELLED','REVERSED') THEN c.charge_amount-COALESCE(s.settled_amount,0) ELSE 0 END,0) outstanding_amount
        FROM audit_charge_monitoring c
        LEFT JOIN (SELECT charge_id, SUM(amount) settled_amount FROM audit_charge_monitoring_settlements GROUP BY charge_id) s ON s.charge_id=c.id
        WHERE {$whereSql} ORDER BY ".acm_records_order()."");
    $exportRows = acm_apply_company_mapping($conn, $exportRows);
    $exportRows = acm_filter_company_rows($exportRows, $filters['company']);
    $headers = ['Record No','Category','Detail Category','Negative Category','Positive Category','Transaction Date','Year','Month','Quarter','SW/Ocampos','Area/H.O','Branch/Section','Company','Control No','Employee Code','Employee Name','Employee Status','Charge Status','Code','Negative Code','Negative Qty','Positive Code','Positive Qty','Particular','Quantity','Charge Amount','Settled/Collected','Outstanding','System Status','Remarks','Source File','Source Sheet','Source Row','Created At'];
    $data = [];
    foreach ($exportRows as $row) {
        $data[] = [
            $row['record_no'], acm_category_label($row['category']), $row['detail_category'], $row['negative_category'], $row['positive_category'], $row['transaction_date'], $row['report_year'], acm_month_name($row['report_month']), 'Q' . $row['report_quarter'],
            $row['business_group'], acm_normalize_area_ho($row['area_ho'] ?? ''), $row['branch_section'], $row['company'], $row['control_no'], $row['employee_code'], $row['employee_name'], $row['employee_status'], $row['charge_status'],
            $row['code'], $row['code_negative'], $row['qty_negative'], $row['code_positive'], $row['qty_positive'], $row['particular'], $row['quantity'], $row['charge_amount'], $row['settled_amount'], $row['outstanding_amount'],
            $row['status'], $row['remarks'], $row['source_file'], $row['source_sheet'], $row['source_row'], $row['created_at']
        ];
    }
    $filename = 'ORDESK-Charges-' . date('Ymd-His') . '.xlsx';
    if (!acm_export_xlsx($filename, $headers, $data)) acm_export_excel_fallback($filename, $headers, $data);
}

$years = acm_rows($conn, "SELECT DISTINCT report_year FROM audit_charge_monitoring c WHERE {$acmScope} ORDER BY report_year DESC");
$branches = acm_rows($conn, "SELECT DISTINCT branch_section FROM audit_charge_monitoring c WHERE COALESCE(branch_section,'')<>'' AND {$acmScope} ORDER BY branch_section");
$businessGroupOptions = acm_master_options($conn, 'BUSINESS_GROUP');
$areaOptions = array_values(array_unique(array_filter(array_map('acm_normalize_area_ho', acm_master_options($conn, 'AREA_HO')))));
sort($areaOptions, SORT_NATURAL | SORT_FLAG_CASE);
$branchOptions = acm_master_options($conn, 'BRANCH_SECTION');
$employeeStatusOptions = acm_master_options($conn, 'EMPLOYEE_STATUS');
$detailCategoryOptions = acm_master_options($conn, 'DETAIL_CATEGORY', $type);
$branchDirectory = [];
// Branch auto-fill may use historical metadata, but Company is accepted only
// when it resolves to the authoritative Company masterlist.
foreach (acm_rows($conn, "SELECT branch_section,area_ho,company,business_group,id FROM audit_charge_monitoring c WHERE COALESCE(branch_section,'')<>'' AND {$acmScope} ORDER BY id DESC") as $row) {
    $branchKey = strtoupper(trim((string)$row['branch_section']));
    if ($branchKey === '') continue;
    if (!isset($branchDirectory[$branchKey])) $branchDirectory[$branchKey] = ['area' => '', 'company' => '', 'group' => ''];
    if ($branchDirectory[$branchKey]['area'] === '' && trim((string)$row['area_ho']) !== '') $branchDirectory[$branchKey]['area'] = acm_normalize_area_ho($row['area_ho']);
    if ($branchDirectory[$branchKey]['group'] === '' && trim((string)$row['business_group']) !== '') $branchDirectory[$branchKey]['group'] = strtoupper(trim((string)$row['business_group']));
    $rowCompany = acm_normalize_company($row['company'] ?? '');
    if ($branchDirectory[$branchKey]['company'] === '' && $rowCompany !== '' && isset($companyOptionMap[$rowCompany])) $branchDirectory[$branchKey]['company'] = $rowCompany;
}
$employeeDirectory = [];
foreach (acm_rows($conn, "SELECT employee_code, MAX(employee_name) employee_name, MAX(employee_status) employee_status FROM audit_charge_monitoring c WHERE category='EMPLOYEE' AND COALESCE(employee_code,'')<>'' AND {$acmScope} GROUP BY employee_code ORDER BY employee_code LIMIT 5000") as $row) {
    $employeeDirectory[(string)$row['employee_code']] = ['name' => $row['employee_name'], 'status' => $row['employee_status']];
}

$dashboardYear = intval($_GET['year'] ?? date('Y'));
if ($dashboardYear < 2000 || $dashboardYear > 2100) $dashboardYear = intval(date('Y'));
$periodMode = strtolower(trim((string)($_GET['period'] ?? 'monthly')));
if (!in_array($periodMode, ['monthly', 'quarterly'], true)) $periodMode = 'monthly';
$dashboardCategory = strtoupper(trim((string)($_GET['category'] ?? '')));
if ($dashboardCategory !== '' && !acm_valid_category($dashboardCategory)) $dashboardCategory = '';
$dashboardWhere = ['c.report_year=' . $dashboardYear, $acmScope, acm_counted_sql('c')];
if ($dashboardCategory !== '') $dashboardWhere[] = 'c.category=' . acm_q($conn, $dashboardCategory);
$selectedMonth = intval($_GET['month'] ?? 0);
$selectedQuarter = intval($_GET['quarter'] ?? 0);
if ($periodMode === 'monthly' && $selectedMonth >= 1 && $selectedMonth <= 12) $dashboardWhere[] = 'c.report_month=' . $selectedMonth;
if ($periodMode === 'quarterly' && $selectedQuarter >= 1 && $selectedQuarter <= 4) $dashboardWhere[] = 'c.report_quarter=' . $selectedQuarter;
$dashboardWhereSql = implode(' AND ', $dashboardWhere);

$kpis = ['records' => 0, 'gross' => 0, 'net' => 0, 'settled' => 0, 'outstanding' => 0, 'reversed' => 0];
$kpiRows = acm_rows($conn, "SELECT COUNT(*) records,
    COALESCE(SUM(CASE WHEN c.charge_amount>0 AND c.status NOT IN ('CANCELLED','REVERSED') THEN c.charge_amount ELSE 0 END),0) gross,
    COALESCE(SUM(CASE WHEN c.status<>'CANCELLED' THEN c.charge_amount ELSE 0 END),0) net,
    COALESCE(SUM(CASE WHEN c.status NOT IN ('CANCELLED','REVERSED') THEN COALESCE(s.settled_amount,0) ELSE 0 END),0) settled,
    COALESCE(SUM(CASE WHEN c.status IN ('CANCELLED','REVERSED') THEN 0 WHEN c.charge_amount>0 THEN GREATEST(c.charge_amount-COALESCE(s.settled_amount,0),0) ELSE 0 END),0) outstanding,
    COALESCE(SUM(CASE WHEN c.status='REVERSED' OR c.charge_amount<0 THEN ABS(c.charge_amount) ELSE 0 END),0) reversed
    FROM audit_charge_monitoring c LEFT JOIN (SELECT charge_id,SUM(amount) settled_amount FROM audit_charge_monitoring_settlements GROUP BY charge_id) s ON s.charge_id=c.id
    WHERE {$dashboardWhereSql}");
if ($kpiRows) $kpis = array_merge($kpis, $kpiRows[0]);

$trendRows = [];
if ($periodMode === 'quarterly') {
    $raw = acm_rows($conn, "SELECT report_quarter period_no, COUNT(*) records, COALESCE(SUM(CASE WHEN status NOT IN ('CANCELLED','REVERSED') THEN charge_amount ELSE 0 END),0) total FROM audit_charge_monitoring c WHERE {$dashboardWhereSql} GROUP BY report_quarter ORDER BY report_quarter");
    for ($i = 1; $i <= 4; $i++) {
        $found = null; foreach ($raw as $row) if (intval($row['period_no']) === $i) $found = $row;
        $trendRows[] = ['label' => 'Q' . $i, 'records' => intval($found['records'] ?? 0), 'total' => (float)($found['total'] ?? 0)];
    }
} else {
    $raw = acm_rows($conn, "SELECT report_month period_no, COUNT(*) records, COALESCE(SUM(CASE WHEN status NOT IN ('CANCELLED','REVERSED') THEN charge_amount ELSE 0 END),0) total FROM audit_charge_monitoring c WHERE {$dashboardWhereSql} GROUP BY report_month ORDER BY report_month");
    for ($i = 1; $i <= 12; $i++) {
        $found = null; foreach ($raw as $row) if (intval($row['period_no']) === $i) $found = $row;
        $trendRows[] = ['label' => substr(acm_month_name($i), 0, 3), 'records' => intval($found['records'] ?? 0), 'total' => (float)($found['total'] ?? 0)];
    }
}
$trendMax = 1;
foreach ($trendRows as $row) $trendMax = max($trendMax, (float)$row['total']);
$categoryTotals = acm_rows($conn, "SELECT category, COUNT(*) records, COALESCE(SUM(CASE WHEN status NOT IN ('CANCELLED','REVERSED') THEN charge_amount ELSE 0 END),0) total FROM audit_charge_monitoring c WHERE {$dashboardWhereSql} GROUP BY category ORDER BY total DESC");
$branchTotals = acm_rows($conn, "SELECT branch_section, COUNT(*) records, COALESCE(SUM(CASE WHEN status NOT IN ('CANCELLED','REVERSED') THEN charge_amount ELSE 0 END),0) total FROM audit_charge_monitoring c WHERE {$dashboardWhereSql} GROUP BY branch_section ORDER BY total DESC LIMIT 12");
$employeeTotals = acm_rows($conn, "SELECT employee_name, employee_code, COUNT(*) records, COALESCE(SUM(CASE WHEN status NOT IN ('CANCELLED','REVERSED') THEN charge_amount ELSE 0 END),0) total FROM audit_charge_monitoring c WHERE {$dashboardWhereSql} AND category='EMPLOYEE' AND COALESCE(employee_name,'')<>'' GROUP BY employee_name,employee_code ORDER BY total DESC LIMIT 10");

$recordRows = [];
$totalRecords = 0;
$currentPage = max(1, intval($_GET['page'] ?? 1));
$perPage = 50;
if ($view === 'records') {
    $offset = ($currentPage - 1) * $perPage;
    if ($filters['company'] !== '') {
        // Company is canonicalized after loading because historical malformed rows
        // may resolve from a matching transaction instead of their raw c.company cell.
        $allMatchingRows = acm_rows($conn, "SELECT c.*, COALESCE(s.settled_amount,0) settled_amount,
            GREATEST(CASE WHEN c.charge_amount>0 AND c.status NOT IN ('CANCELLED','REVERSED') THEN c.charge_amount-COALESCE(s.settled_amount,0) ELSE 0 END,0) outstanding_amount
            FROM audit_charge_monitoring c LEFT JOIN (SELECT charge_id,SUM(amount) settled_amount FROM audit_charge_monitoring_settlements GROUP BY charge_id) s ON s.charge_id=c.id
            WHERE {$whereSql} ORDER BY ".acm_records_order()."");
        $allMatchingRows = acm_apply_company_mapping($conn, $allMatchingRows);
        $allMatchingRows = acm_filter_company_rows($allMatchingRows, $filters['company']);
        $totalRecords = count($allMatchingRows);
        $recordRows = array_slice($allMatchingRows, $offset, $perPage);
    } else {
        $totalRecords = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE {$whereSql}");
        $recordRows = acm_rows($conn, "SELECT c.*, COALESCE(s.settled_amount,0) settled_amount,
            GREATEST(CASE WHEN c.charge_amount>0 AND c.status NOT IN ('CANCELLED','REVERSED') THEN c.charge_amount-COALESCE(s.settled_amount,0) ELSE 0 END,0) outstanding_amount
            FROM audit_charge_monitoring c LEFT JOIN (SELECT charge_id,SUM(amount) settled_amount FROM audit_charge_monitoring_settlements GROUP BY charge_id) s ON s.charge_id=c.id
            WHERE {$whereSql} ORDER BY ".acm_records_order()." LIMIT {$perPage} OFFSET {$offset}");
        $recordRows = acm_apply_company_mapping($conn, $recordRows);
    }
}
$selectedRecord = !empty($_GET['record']) ? acm_get_record($conn, intval($_GET['record']), $acmScope) : null;
$selectedImportMeta = $selectedRecord ? (acm_rows($conn, 'SELECT ir.batch_id,ir.source_sheet,ir.source_row,b.original_file_name,b.created_at batch_created_at,b.committed_at,b.committed_by_email FROM audit_charge_monitoring_import_rows ir JOIN audit_charge_monitoring_import_batches b ON b.id=ir.batch_id WHERE ir.imported_record_id=' . intval($selectedRecord['id']) . ' ORDER BY ir.id DESC LIMIT 1')[0] ?? null) : null;
$settlements = $selectedRecord ? acm_rows($conn, 'SELECT * FROM audit_charge_monitoring_settlements WHERE charge_id=' . intval($selectedRecord['id']) . ' ORDER BY settlement_date DESC,id DESC') : [];
$logs = $selectedRecord ? acm_rows($conn, 'SELECT * FROM audit_charge_monitoring_logs WHERE charge_id=' . intval($selectedRecord['id']) . ' ORDER BY id DESC LIMIT 30') : [];
$editRecord = ($view === 'entry' && !empty($_GET['edit']) && $selectedRecord && $selectedRecord['status'] === 'DRAFT') ? $selectedRecord : null;
if ($editRecord) {
    $editPair = acd_pair($conn, intval($editRecord['id']));
    if ($editPair) $editRecord = acm_get_record($conn, intval($editPair['financial_charge_id']), $acmScope);
    if (!$editRecord) $editRecord = null;
    $type = $editRecord['category'] ?? $type;
}
$recordBaseParams = $_GET;
unset($recordBaseParams['record'], $recordBaseParams['edit']);
$recordBaseParams['view'] = $acmTab;
$recordBaseParams['type'] = $type;
$recordCloseUrl = 'charges_monitoring.php?' . http_build_query($recordBaseParams);


$batchId = intval($_GET['batch'] ?? 0);
$importBatch = null;
$importRows = [];
if ($view === 'import' && $batchId > 0) {
    $batchData = acm_rows($conn, "SELECT * FROM audit_charge_monitoring_import_batches WHERE id={$batchId} LIMIT 1");
    $importBatch = $batchData[0] ?? null;
    if ($importBatch) $importRows = acm_rows($conn, "SELECT * FROM audit_charge_monitoring_import_rows WHERE batch_id={$batchId} ORDER BY FIELD(validation_status,'ERROR','DUPLICATE','WARNING','VALID','IMPORTED'),FIELD(import_action,'UPDATE','NEW','UNCHANGED','DUPLICATE','ERROR'),source_sheet,source_row LIMIT 250");
}
$importSheetSummary = ($view === 'import' && $batchId > 0) ? acm_rows($conn, "SELECT source_sheet,category,COUNT(*) total_rows,SUM(validation_status='VALID') ready_rows,SUM(validation_status='WARNING') review_rows,SUM(validation_status='DUPLICATE') duplicate_rows,SUM(validation_status='ERROR') error_rows,SUM(import_action='NEW') new_rows,SUM(import_action='UPDATE') update_rows,SUM(import_action='UNCHANGED') unchanged_rows,SUM(validation_status='IMPORTED') imported_rows FROM audit_charge_monitoring_import_rows WHERE batch_id={$batchId} GROUP BY source_sheet,category ORDER BY FIELD(category,'EMPLOYEE','LOST_PRODUCT','SR','ACCOUNTABILITY','SERVICES','OTHER_CHARGES')") : [];
$recentBatches = $view === 'import' ? acm_rows($conn, 'SELECT * FROM audit_charge_monitoring_import_batches ORDER BY id DESC LIMIT 20') : [];

$adminImportedAuditCount = 0;
$adminManualAuditCount = 0;
if ($view === 'import' && $canResetAuditImport) {
    $adminImportedWhere = "(COALESCE(TRIM(c.import_hash),'')<>'' OR COALESCE(TRIM(c.source_file),'')<>'' OR c.record_no LIKE '%-IMP-%' OR EXISTS (SELECT 1 FROM audit_charge_monitoring_import_rows ir WHERE ir.imported_record_id=c.id))";
    $adminImportedAuditCount = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE {$adminImportedWhere}");
    $adminManualAuditCount = acm_count($conn, "SELECT COUNT(*) total FROM audit_charge_monitoring c WHERE NOT {$adminImportedWhere}");
}
?>
<!DOCTYPE html><!-- patch-v2.760 -->
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Charges Report | ORDESK</title>
<link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<style>
*{box-sizing:border-box;font-family:Inter,"Segoe UI",Arial,sans-serif}html,body{max-width:100%;overflow-x:hidden}body{margin:0;background:#f4f7fb;color:#15366b}.main{margin-left:260px;padding:28px}.hero,.panel{background:#fff;border:1px solid #e0e8f7;border-radius:20px;box-shadow:0 10px 28px rgba(18,61,120,.07);padding:22px;margin-bottom:18px}.hero{display:flex;justify-content:space-between;align-items:flex-start;gap:18px}.hero h1{margin:0;color:#174793;font-size:30px}.hero p{margin:8px 0 0;color:#667085;font-weight:600}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.tab,.btn{border:0;border-radius:11px;padding:10px 14px;font-weight:800;text-decoration:none;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:7px}.tab{background:#eef4ff;color:#2453a5}.tab.active,.btn-primary{background:#245ac4;color:#fff}.btn-success{background:#178a4b;color:#fff}.btn-warning{background:#d97706;color:#fff}.btn-danger{background:#c93636;color:#fff}.btn-light{background:#eef3fb;color:#254b8f}.btn-sm{padding:7px 10px;font-size:12px}.grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}.stat{background:#fff;border:1px solid #e0e8f7;border-radius:17px;padding:15px 13px;min-width:0;min-height:122px;display:flex;flex-direction:column;justify-content:center}.stat span{display:block;color:#6b7890;font-weight:800;font-size:11px;line-height:1.25;text-transform:uppercase;min-height:28px}.stat strong{font-size:clamp(17px,1.2vw,22px);line-height:1.08;letter-spacing:-.65px;color:#174793;display:block;max-width:100%;margin-top:7px;white-space:nowrap;overflow:visible;overflow-wrap:normal;word-break:normal;font-variant-numeric:tabular-nums}.form-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.form-group label{display:block;font-size:12px;font-weight:900;color:#46566f;margin-bottom:6px}input,select,textarea{width:100%;border:1px solid #ced9ea;border-radius:10px;padding:10px;background:#fff;color:#203b68}textarea{min-height:85px;resize:vertical}.table-wrap{overflow:auto;border:1px solid #e0e8f7;border-radius:14px}table{width:100%;border-collapse:collapse;min-width:1160px}th{background:#edf4ff;color:#244e96;font-size:11px;text-transform:uppercase;text-align:left;padding:11px;white-space:nowrap}td{padding:11px;border-bottom:1px solid #edf1f7;vertical-align:top;color:#33445f}.pill{display:inline-flex;padding:6px 9px;border-radius:999px;font-size:11px;font-weight:900}.pill.green{background:#dcf7e8;color:#13733c}.pill.orange{background:#fff0d4;color:#a45b00}.pill.blue{background:#e4efff;color:#1851a4}.pill.red{background:#ffe2e2;color:#a82121}.pill.gray{background:#edf0f5;color:#5e6879}.alert{padding:13px 15px;border-radius:12px;margin-bottom:14px;font-weight:800}.alert.success{background:#e2f8ea;color:#157541}.alert.error{background:#ffe4e4;color:#ac2424}.section-title{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:14px}.section-title h2{margin:0;color:#174793}.meta{color:#68768c;font-size:12px;font-weight:700;margin-top:5px}.inline-form{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end}.inline-form .form-group{min-width:135px;flex:1}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:13px}.two-col{display:grid;grid-template-columns:1.25fr .75fr;gap:16px}.three-col{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}.empty{text-align:center;padding:25px;color:#738096;font-weight:800}.bars{display:flex;align-items:flex-end;gap:10px;min-height:230px;padding:20px 8px 0}.bar-item{flex:1;min-width:36px;text-align:center}.bar-value{font-size:10px;font-weight:900;color:#315786;display:block;margin-bottom:5px;white-space:nowrap}.bar{height:8px;min-height:8px;background:linear-gradient(180deg,#2867d4,#7aa9f4);border-radius:8px 8px 3px 3px;transition:.2s}.bar-label{display:block;font-size:10px;font-weight:900;color:#667085;margin-top:7px}.trend{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:7px;align-items:end;min-height:210px;padding-top:16px}.monthbar{text-align:center;min-width:0}.trend-value{display:block;font-size:10px;font-weight:900;color:#315786;margin-bottom:5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.barwrap{height:150px;display:flex;align-items:flex-end;justify-content:center}.trend .bar{width:70%;min-height:4px;border-radius:7px 7px 2px 2px;background:#2d67c7}.monthbar small{display:block;font-weight:800;color:#6b7890;margin-top:6px}.trend-records{display:block;font-size:10px;color:#7a8799;font-weight:800;margin-top:3px}.mini-list{display:grid;gap:8px}.mini-row{display:grid;grid-template-columns:1fr auto;gap:12px;padding:10px 0;border-bottom:1px solid #edf1f7}.mini-row:last-child{border-bottom:0}.detail-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.detail-box{background:#f6f9fe;border-radius:12px;padding:12px}.detail-box label{font-size:10px;font-weight:900;text-transform:uppercase;color:#738096;display:block}.detail-box b{display:block;color:#193f7a;margin-top:5px;overflow-wrap:anywhere}.warning-box{background:#fff8e7;border:1px solid #f0d79b;color:#875a00;border-radius:12px;padding:12px;font-weight:700}.import-summary{display:grid;grid-template-columns:repeat(5,1fr);gap:10px}.import-status{font-size:11px;font-weight:900}.import-status.ERROR{color:#b42318}.import-status.DUPLICATE{color:#a15c00}.import-status.WARNING{color:#9a6700}.import-status.VALID,.import-status.IMPORTED{color:#13733c}.pagination{display:flex;gap:6px;flex-wrap:wrap;margin-top:14px}.pagination a{padding:8px 11px;background:#eef4ff;color:#2453a5;border-radius:9px;text-decoration:none;font-weight:800}.pagination a.active{background:#245ac4;color:#fff}.record-link{color:#174793;font-weight:900;text-decoration:none}.source{font-size:11px;color:#728098;max-width:190px;overflow-wrap:anywhere}.category-fields{display:none}.category-fields.active{display:contents}.checkline{display:flex;gap:8px;align-items:center;font-size:12px;font-weight:800;color:#55647b}.checkline input{width:auto}.category-nav{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px}.category-nav a{padding:9px 12px;border-radius:10px;background:#fff;border:1px solid #dce6f5;color:#315792;font-size:12px;font-weight:900;text-decoration:none}.category-nav a.active{background:#174793;color:#fff;border-color:#174793}.bulk-wrap{overflow:auto;border:1px solid #dce6f5;border-radius:14px}.bulk-table{min-width:1500px}.bulk-table th{position:sticky;top:0;z-index:2}.bulk-table td{padding:7px}.bulk-table input,.bulk-table select{min-width:105px;padding:8px;border-radius:8px}.bulk-table .wide{min-width:170px}.bulk-table .amount{min-width:120px}.bulk-row-no{font-weight:900;color:#174793;text-align:center;min-width:42px}.bulk-summary{display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin-top:14px;padding:12px;background:#f4f8ff;border-radius:12px}.bulk-summary strong{color:#174793}.mobile-note{display:none}
.import-steps{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:18px}.import-step{background:#fff;border:1px solid #dce6f5;border-radius:15px;padding:13px 14px;display:flex;gap:10px;align-items:flex-start}.import-step strong{display:block;color:#174793;font-size:13px}.step-no{width:27px;height:27px;border-radius:50%;background:#245ac4;color:#fff;font-weight:900;display:flex;align-items:center;justify-content:center;flex:0 0 auto}.upload-zone{border:1.5px dashed #91afe1;background:#f8fbff;border-radius:15px;padding:17px}.sheet-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.sheet-card{border:1px solid #dce6f5;background:#fff;border-radius:12px;padding:10px 12px;min-width:0}.sheet-card b{display:block;color:#1d4d98;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.sheet-card .meta{margin-top:4px}.import-actions-box{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.result-banner{border:1px solid #b9e4ca;background:#effbf4;border-radius:15px;padding:15px;color:#126d3c}.source-badge{display:inline-flex;align-items:center;border:1px solid #cbdaf2;background:#edf4ff;color:#2453a5;border-radius:999px;padding:5px 9px;font-size:11px;font-weight:900}.import-status.ROLLED_BACK{background:#eef2f7;color:#5d6979}.import-status.IMPORTED{background:#dcfce7;color:#16733e}.import-status.VALID{background:#dcfce7;color:#16733e}.import-status.WARNING{background:#fff3cd;color:#9a5a00}.import-status.DUPLICATE{background:#eee8ff;color:#6242a8}.import-status.ERROR{background:#ffe4e4;color:#b52b2b}.batch-actions{display:flex;gap:6px;flex-wrap:nowrap}.batch-actions form{margin:0}.import-table{min-width:0!important;table-layout:fixed}.import-table th,.import-table td{padding:9px 8px;overflow-wrap:anywhere}.import-table th{white-space:normal}
.records-heading-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.records-filter-bar{display:grid;grid-template-columns:repeat(5,minmax(110px,1fr)) minmax(130px,1fr) minmax(230px,1.5fr) auto;gap:10px;align-items:end}.records-filter-bar .form-group{min-width:0}.records-filter-bar .btn{min-height:41px;white-space:nowrap}.records-filter-bar select,.records-filter-bar input{transition:border-color .16s ease,box-shadow .16s ease}.records-filter-bar select:focus,.records-filter-bar input:focus{border-color:#6f9ee9;box-shadow:0 0 0 3px rgba(36,90,196,.10);outline:0}.filter-hint{font-size:9px;color:#8390a5;font-weight:800;margin-top:4px}.records-clear-filters{align-self:end}.record-view-link{white-space:normal}.record-row-selected{background:#f7faff}
.records-multi-group{position:relative}.records-multi{position:relative;width:100%}.records-multi summary{list-style:none;width:100%;min-height:41px;border:1px solid #ced9ea;border-radius:10px;padding:10px 12px;background:#fff;color:#203b68;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:13px;white-space:nowrap;overflow:hidden}.records-multi summary::-webkit-details-marker{display:none}.records-multi summary [data-summary-text]{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.records-multi .multi-chevron{flex:0 0 auto;color:#70809a;font-size:11px;transition:transform .16s ease}.records-multi[open] .multi-chevron{transform:rotate(180deg)}.records-multi[open] summary{border-color:#6f9ee9;box-shadow:0 0 0 3px rgba(36,90,196,.10)}.records-multi-menu{position:absolute;left:0;top:calc(100% + 6px);z-index:90;width:max(100%,230px);max-width:320px;max-height:310px;overflow-y:auto;background:#fff;border:1px solid #d7e2f2;border-radius:12px;box-shadow:0 14px 34px rgba(22,59,111,.16);padding:8px}.records-multi-menu label.records-check{display:flex!important;align-items:center!important;min-height:40px;margin:0!important;padding:8px 10px!important;border-radius:8px;color:#334a70;font-size:12px;font-weight:800;cursor:pointer;line-height:1.35}.records-multi-menu label.records-check:hover{background:#f1f6ff}.records-multi-menu label.records-check:focus-within{background:#f1f6ff;outline:2px solid rgba(36,90,196,.18);outline-offset:-2px}.records-multi-menu .records-check-control{display:flex!important;align-items:center;justify-content:center;flex:0 0 18px;width:18px;min-width:18px;height:18px;margin:0 12px 0 0!important;padding:0!important}.records-multi-menu .records-check input[type=checkbox]{appearance:none;-webkit-appearance:none;width:16px!important;height:16px!important;min-width:16px!important;max-width:16px!important;flex:0 0 16px;margin:0!important;padding:0!important;border:1.5px solid #9fb0c8!important;border-radius:4px!important;background:#fff!important;box-shadow:none!important;cursor:pointer;position:relative}.records-multi-menu .records-check input[type=checkbox]:checked{background:#245ac4!important;border-color:#245ac4!important}.records-multi-menu .records-check input[type=checkbox]:checked::after{content:"";position:absolute;left:4px;top:1px;width:4px;height:8px;border:solid #fff;border-width:0 2px 2px 0;transform:rotate(45deg)}.records-multi-menu .records-check input[type=checkbox]:focus-visible{outline:2px solid rgba(36,90,196,.28);outline-offset:2px}.records-multi-menu .records-check-label{display:block!important;flex:1 1 auto;min-width:0;margin:0!important;padding:0!important;line-height:1.35;overflow-wrap:anywhere}.records-multi-menu label.records-check-all{color:#174793;font-weight:900}.records-check-divider{height:1px;background:#edf1f7;margin:6px 8px}.records-multi-menu::-webkit-scrollbar{width:7px}.records-multi-menu::-webkit-scrollbar-thumb{background:#c8d5e8;border-radius:10px}
.records-table-wrap{overflow-x:hidden;overflow-y:visible}
.records-table{min-width:0!important;width:100%;table-layout:fixed}
.records-table th,.records-table td{padding:13px 11px;overflow:hidden;word-break:normal;vertical-align:middle}
.records-table th{white-space:normal;line-height:1.15;font-size:10px;letter-spacing:.02em}
.records-table tbody tr{transition:background .15s ease}.records-table tbody tr:hover{background:#f8fbff}
.records-table .col-record{width:18%}.records-table .col-period{width:8.5%}.records-table .col-branch{width:18%}.records-table .col-detail{width:22.5%}.records-table .col-amount{width:10.5%}.records-table .col-outstanding{width:9.5%}.records-table .col-status{width:7%}.records-table .col-action{width:6%;text-align:center}
.records-table td.col-action{vertical-align:middle}.records-table td.col-action .btn{width:auto;min-width:58px;padding:7px 9px;white-space:nowrap}
.records-table .record-link{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;overflow-wrap:anywhere;word-break:normal;font-size:12.5px;line-height:1.22;letter-spacing:-.01em}
.records-table .record-meta{display:flex;flex-wrap:wrap;gap:3px 6px;margin-top:5px;color:#748196;font-size:9.5px;font-weight:700;line-height:1.25}
.records-table .record-meta span{white-space:nowrap}.records-table .record-meta span+span:before{content:'•';margin-right:6px;color:#a0acc0}
.records-table .period-main{display:block;font-size:12.5px;font-weight:900;color:#30466b;white-space:nowrap;line-height:1.2;text-transform:none}
.records-table .col-period .meta{font-size:10px;margin-top:4px}
.records-table .branch-main{display:block;font-size:13px;font-weight:900;color:#30466b;line-height:1.2;overflow-wrap:anywhere}
.records-table .branch-sub{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;overflow-wrap:anywhere;word-break:normal;margin-top:4px;color:#68768c;font-size:10.5px;font-weight:700;line-height:1.25}
.records-table .detail-main{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;overflow-wrap:anywhere;font-size:13px;font-weight:900;color:#243d66;line-height:1.2}
.records-table .detail-sub{display:flex;flex-wrap:wrap;gap:4px 5px;margin-top:5px;color:#68768c;font-size:9.5px;font-weight:800;line-height:1.2}.records-table .detail-sub span{display:inline-flex;align-items:center;min-width:0;white-space:nowrap}.records-table .detail-sub span+span:before{content:'•';margin-right:5px;color:#a1adbf}
.records-table .money-stack{display:grid;gap:3px}.records-table .money-stack b,.records-table td.col-outstanding b{white-space:nowrap;font-size:12.5px;color:#263f68}.records-table .money-stack .meta{margin-top:0;white-space:nowrap;font-size:9.5px}.records-table td.col-outstanding.is-due b{color:#9f2f2f}.records-table td.col-outstanding.is-clear b{color:#177245}
.records-table .pill{white-space:nowrap;padding:5px 8px;font-size:10px}.records-table .col-category{width:138px}.records-table .category-pill{max-width:132px;white-space:normal;line-height:1.15;text-align:center}
.records-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:14px}.records-count{color:#6f7d91;font-size:11px;font-weight:800}.records-footer .pagination{margin-top:0}
@media(max-width:1280px){.records-filter-bar{grid-template-columns:repeat(3,minmax(0,1fr));}.records-filter-bar .form-group:nth-child(6){grid-column:span 2}.records-filter-bar .btn{width:100%}.records-table th,.records-table td{padding:11px 8px}.records-table .record-link,.records-table .period-main,.records-table .money-stack b,.records-table td.col-outstanding b{font-size:11.5px}.records-table .branch-main,.records-table .detail-main{font-size:12px}.records-table .branch-sub{font-size:10px}.records-table .detail-sub,.records-table .record-meta{font-size:9px}}
@media(max-width:900px){.records-filter-bar{grid-template-columns:repeat(2,minmax(0,1fr))}.records-filter-bar .form-group:nth-child(6){grid-column:span 2}.records-filter-bar .btn{grid-column:span 2}.records-table-wrap{border:0;overflow:visible}.records-table,.records-table tbody{display:block}.records-table thead{display:none}.records-table tr{display:grid;grid-template-columns:1.15fr .85fr;gap:11px 14px;background:#fff;border:1px solid #e0e8f7;border-radius:14px;padding:14px;margin-bottom:10px}.records-table td{display:block!important;width:auto!important;border:0;padding:0!important;overflow:visible}.records-table td.col-record,.records-table td.col-branch,.records-table td.col-detail{grid-column:span 2}.records-table td.col-action{grid-column:span 2;text-align:left}.records-table td.col-action .btn{width:auto;min-width:92px}.records-table td:before{display:block;font-size:9px;font-weight:900;text-transform:uppercase;color:#8290a6;margin-bottom:4px}.records-table td.col-category:before{content:'Category'}.records-table td.col-period:before{content:'Period'}.records-table td.col-branch:before{content:'Branch / Section / Company'}.records-table td.col-detail:before{content:'Charge Detail'}.records-table td.col-amount:before{content:'Amount / Settled'}.records-table td.col-outstanding:before{content:'Outstanding'}.records-table td.col-status:before{content:'Status'}.employee-records-table td.col-status:before{content:'Employee Status'}.records-footer{align-items:flex-start;flex-direction:column}}
@media(max-width:560px){.records-filter-bar{grid-template-columns:1fr}.records-filter-bar .form-group:nth-child(6),.records-filter-bar .btn{grid-column:auto}.records-heading-actions{width:100%}.records-heading-actions .btn{width:100%}}
.record-drawer-backdrop{position:fixed;inset:0;background:rgba(13,35,73,.48);backdrop-filter:blur(2px);z-index:1200}.record-drawer{position:fixed;top:0;right:0;width:min(520px,94vw);height:100vh;background:#f8faff;z-index:1201;box-shadow:-18px 0 50px rgba(12,38,82,.24);display:flex;flex-direction:column;border-left:1px solid #dce6f5}.record-drawer-head{background:#fff;padding:22px 22px 16px;border-bottom:1px solid #e3eaf5;position:sticky;top:0;z-index:2}.record-drawer-title{display:flex;justify-content:space-between;gap:14px;align-items:flex-start}.record-drawer-title h2{margin:0;color:#174793;font-size:22px;overflow-wrap:anywhere}.drawer-close{width:36px;height:36px;border:0;border-radius:10px;background:#eef3fb;color:#234b8d;font-size:22px;font-weight:800;cursor:pointer;display:flex;align-items:center;justify-content:center;text-decoration:none}.record-drawer-body{padding:16px 18px 96px;overflow-y:auto;overscroll-behavior:contain}.drawer-section{background:#fff;border:1px solid #e0e8f7;border-radius:16px;padding:15px;margin-bottom:12px}.drawer-section h3{margin:0 0 12px;color:#173f7a;font-size:15px}.drawer-money-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.drawer-money{border:1px solid #dfe8f6;background:#fbfdff;border-radius:13px;padding:12px;text-align:center;min-width:0}.drawer-money span{display:block;color:#738096;font-size:10px;font-weight:900;text-transform:uppercase}.drawer-money strong{display:block;color:#174793;font-size:18px;margin-top:7px;overflow-wrap:anywhere}.drawer-money.outstanding strong{color:#b42318}.drawer-info-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px 16px}.drawer-info label{display:block;color:#738096;font-size:10px;font-weight:900;text-transform:uppercase}.drawer-info strong,.drawer-info div.value{display:block;color:#263f68;margin-top:4px;font-size:13px;font-weight:800;overflow-wrap:anywhere;white-space:normal}.drawer-wide{grid-column:1/-1}.drawer-source{display:grid;grid-template-columns:1fr 1fr;gap:10px 16px}.drawer-timeline{display:grid;gap:0}.timeline-item{position:relative;padding:0 0 16px 24px;border-left:2px solid #d9e5f6;margin-left:6px}.timeline-item:last-child{padding-bottom:0;border-left-color:transparent}.timeline-dot{position:absolute;width:12px;height:12px;border-radius:50%;left:-7px;top:2px;background:#2f68c8;border:2px solid #fff;box-shadow:0 0 0 1px #c9d8ee}.timeline-item.success .timeline-dot{background:#1c9b56}.timeline-item small{display:block;color:#7a879a;font-weight:700;margin-bottom:4px}.timeline-item b{color:#254b86}.timeline-item .meta{line-height:1.45}.drawer-settlement-form{display:none}.drawer-settlement-form.open{display:block}.drawer-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.drawer-form-grid .wide{grid-column:1/-1}.record-drawer-foot{position:absolute;bottom:0;left:0;right:0;padding:12px 16px;background:#fff;border-top:1px solid #dce6f5;display:flex;gap:9px;justify-content:flex-end;z-index:3}.record-drawer-foot .btn{min-height:42px}.drawer-secondary-actions{display:flex;gap:8px;flex-wrap:wrap}.drawer-secondary-actions form{margin:0;flex:1;min-width:190px}.drawer-secondary-actions .inline-form{display:grid;grid-template-columns:1fr auto;gap:7px;align-items:end}.drawer-secondary-actions .btn{white-space:nowrap}.drawer-note{background:#edf5ff;border:1px solid #cfe0f7;color:#315889;border-radius:12px;padding:10px 12px;font-size:12px;font-weight:700;line-height:1.45}.drawer-empty{color:#78869b;font-size:12px;font-weight:700}.drawer-open-body{overflow:hidden}.tl-chip{display:flex;justify-content:space-between;gap:12px;font-size:13px;padding:6px 10px;background:#eef3fb;border-radius:8px;margin-top:6px;color:#1c2b45;max-width:100%;box-sizing:border-box}.tl-chip span{min-width:0;overflow-wrap:anywhere}.tl-chip b{white-space:nowrap}.ordesk-admin-mode-active .record-drawer{top:46px;height:calc(100vh - 46px)}
@media(max-width:1450px){.grid{grid-template-columns:repeat(3,minmax(0,1fr))}.stat{min-height:108px;padding:14px 16px}.stat span{min-height:auto}.stat strong{font-size:22px}}
@media(max-width:1180px){.import-steps{grid-template-columns:repeat(2,minmax(0,1fr))}.sheet-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.form-grid{grid-template-columns:repeat(2,1fr)}.detail-grid{grid-template-columns:repeat(2,1fr)}.three-col{grid-template-columns:1fr}}
@media(max-width:980px){.main{margin-left:0;padding:16px}.two-col{grid-template-columns:1fr}.hero{flex-direction:column}.import-summary{grid-template-columns:repeat(2,1fr)}.mobile-note{display:block}.trend{grid-template-columns:repeat(6,1fr)}}
@media(max-width:560px){.record-drawer{width:100vw}.drawer-money-grid{grid-template-columns:1fr}.drawer-info-grid,.drawer-source,.drawer-form-grid{grid-template-columns:1fr}.record-drawer-foot{justify-content:stretch;flex-wrap:wrap}.record-drawer-foot .btn{flex:1}.import-steps,.sheet-grid{grid-template-columns:1fr}.grid,.form-grid,.detail-grid{grid-template-columns:1fr}.tabs .tab{flex:1}.actions .btn{width:100%}.bar-value{font-size:8px}.import-summary{grid-template-columns:1fr}.trend{grid-template-columns:repeat(3,1fr)}}
/* Billing flow (charges-billing-flow T13/T14) */
.acm-page .records-filter-bar{grid-template-columns:repeat(5,minmax(100px,1fr)) minmax(120px,1fr) minmax(200px,1.5fr) minmax(110px,1fr) auto}
.acm-page .acm-area-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 14px}
.acm-page .acm-area-tabs a{padding:8px 12px;border-radius:10px;background:#fff;border:1px solid #dce6f5;color:#315792;font-size:12px;font-weight:900;text-decoration:none}
.acm-page .acm-area-tabs a.active{background:#174793;color:#fff;border-color:#174793}
.acm-page .acm-area-tabs a:focus-visible,.acm-page .tabs .tab:focus-visible{outline:2px solid #245ac4;outline-offset:2px}
.acm-page .records-table:not(.employee-records-table) .col-record{width:13.5%}.acm-page .records-table:not(.employee-records-table) .col-branch{width:13%}.acm-page .records-table:not(.employee-records-table) .col-detail{width:15%}.acm-page .records-table:not(.employee-records-table) .col-outstanding{width:10.5%}.acm-page .records-table:not(.employee-records-table) .col-status{width:11%}.acm-page .records-table:not(.employee-records-table) .col-action{width:7.5%}.acm-page .records-table td.col-status .pill{white-space:nowrap}.acm-page .records-table .col-record{width:15%}.acm-page .records-table .col-branch{width:15%}.acm-page .records-table .col-detail{width:18%}.acm-page .records-table .col-billing{width:10%}.acm-page .records-table .col-dept{width:12%}
.acm-page .records-table .pill.acm-chip{max-width:100%;white-space:normal;line-height:1.15;text-align:center}
.acm-page .acm-billing-banner{background:#fff8e7;border:1px solid #f0d79b;color:#6e4a00;border-radius:14px;padding:14px 16px;margin-bottom:16px}
.acm-page .acm-billing-banner h3{margin:0 0 6px;font-size:15px;color:#875a00}
.acm-page .acm-billing-banner p{margin:0;font-weight:700;line-height:1.45;overflow-wrap:anywhere}
.acm-page .acm-billing-actions{display:grid;grid-template-columns:1fr;gap:12px;margin-top:12px}
.acm-page .acm-billing-actions form{margin:0;display:grid;gap:7px;align-content:start;border:1px solid #dbe5f3;border-radius:12px;padding:14px;background:#fbfdff}
.acm-page .acm-billing-actions form h4{margin:0 0 2px;font-size:14px;color:#193f7a}
.acm-page .acm-billing-actions form .acm-form-hint{margin:0 0 4px;font-size:12px;font-weight:600;color:#5b6b85}
.acm-page .acm-billing-actions form label{margin-top:4px}
.acm-page .acm-billing-actions textarea{min-height:64px;font-size:13px!important;font-weight:600!important}
.acm-page .acm-billing-actions .btn{width:100%}
.acm-page .acm-billing-actions label{overflow-wrap:anywhere}.acm-page .acm-billing-actions input{width:100%;min-width:0;box-sizing:border-box}.acm-page .acm-billing-actions input[readonly]{background:#f3f6fb}
.acm-page .records-table .col-ar{width:7%;font-size:12px;font-weight:800;overflow-wrap:anywhere}.acm-page .records-table:has(th.col-ar) .col-detail{width:11.5%}
.acm-page .acm-billing-reason{margin-top:10px;background:#f6f9fe;border-radius:12px;padding:10px 12px;font-size:12px;font-weight:700;color:#33445f;overflow-wrap:anywhere}
@media(max-width:1280px){.acm-page .records-filter-bar{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:900px){.acm-page .records-filter-bar{grid-template-columns:repeat(2,minmax(0,1fr))}.acm-page .records-table td.col-billing:before{content:'Billing'}.acm-page .records-table td.col-dept:before{content:'Department / Section'}.acm-page .records-table td.col-ar:before{content:'AR No'}}
@media(max-width:560px){.acm-page .records-filter-bar{grid-template-columns:1fr}.acm-page .acm-billing-actions{grid-template-columns:1fr}.acm-page .acm-area-tabs a{flex:1;text-align:center}}
</style>
<link rel="stylesheet" href="assets/charges_details.css?v=537">
</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main acm-page">
<div class="hero"><div><h1>Charges Report</h1><p><?php echo $isAudit ? 'Charges Details, automatic period totals, monthly/quarterly dashboard, historical Excel migration, and export.' : 'Submit charges for Billing review and track their status.'; ?></p>
<nav class="tabs" aria-label="Charges pages">
<?php if(acm_actor_can($acmActor,'dashboard')): ?><a class="tab <?php echo $view==='dashboard'?'active':''; ?>" href="audit_dashboard.php">Dashboard</a><?php endif; ?>
<?php if(acm_actor_can($acmActor,'billing')): ?><a class="tab <?php echo $acmTab==='billing'?'active':''; ?>" href="charges_monitoring.php?view=billing">Billing Review</a><?php endif; ?>
<?php if(acm_actor_can($acmActor,'entry')): ?><a class="tab <?php echo $view==='entry'?'active':''; ?>" href="charges_monitoring.php?view=entry&type=<?php echo acm_h($type==='ALL'||$type==='NOT_APPLICABLE'?'EMPLOYEE':$type); ?>">New Entry</a><?php endif; ?>
<?php if(acm_actor_can($acmActor,'bulk')): ?><a class="tab <?php echo $view==='bulk'?'active':''; ?>" href="charges_monitoring.php?view=bulk&type=<?php echo acm_h($type); ?>">Bulk Entry</a><?php endif; ?>
<a class="tab <?php echo $acmTab===$acmRecordsView?'active':''; ?>" href="charges_monitoring.php?view=<?php echo $acmRecordsView; ?>&type=<?php echo acm_h($type); ?>"><?php echo $acmRecordsView==='my'?'My Entries':'Records'; ?></a>
<?php if(acm_actor_can($acmActor,'import')): ?><a class="tab <?php echo $view==='import'?'active':''; ?>" href="charges_monitoring.php?view=import">Import / Export</a><?php endif; ?>
</nav></div><span class="pill blue"><?php echo $isAudit ? 'AUDIT WORKSPACE' : 'CHARGES'; ?></span></div>
<?php if(in_array($view,['bulk','records'],true)): ?><?php $categoryNavBase=[];if($view==='records'){$categoryNavBase=$_GET;unset($categoryNavBase['record'],$categoryNavBase['edit'],$categoryNavBase['page'],$categoryNavBase['export']);$categoryNavBase['view']=$acmTab;} ?><div class="category-nav"><?php foreach($categories as $key=>$meta): ?><?php $categoryHref=$view==='records'?'charges_monitoring.php?'.http_build_query(array_merge($categoryNavBase,['type'=>$key])):'charges_monitoring.php?view='.rawurlencode($view).'&type='.rawurlencode($key); ?><a class="<?php echo $type===$key?'active':''; ?>" href="<?php echo acm_h($categoryHref); ?>"><?php echo acm_h($meta['label']); ?></a><?php endforeach; ?><?php if($view==='records'): ?><a class="<?php echo $type==='NOT_APPLICABLE'?'active':''; ?>" href="<?php echo acm_h('charges_monitoring.php?'.http_build_query(array_merge($categoryNavBase,['type'=>'NOT_APPLICABLE']))); ?>">Cancel</a><?php $allHref='charges_monitoring.php?'.http_build_query(array_merge($categoryNavBase,['type'=>'ALL'])); ?><a class="<?php echo $isAllRecords?'active':''; ?>" href="<?php echo acm_h($allHref); ?>">All</a><?php endif; ?></div><?php endif; ?>
<?php if($view==='records'): $areaNavBase=$categoryNavBase;unset($areaNavBase['area']); ?><nav class="acm-area-tabs" aria-label="Area"><?php foreach(array_filter(['' => 'All Areas', 'branch' => 'Branch (Retail)', 'ho' => $acmCanHo ? 'Head Office' : '']) as $areaKey=>$areaLabel): ?><a class="<?php echo $acmArea===$areaKey?'active':''; ?>" href="<?php echo acm_h('charges_monitoring.php?'.http_build_query($areaKey===''?$areaNavBase:array_merge($areaNavBase,['area'=>$areaKey]))); ?>"<?php echo $acmArea===$areaKey?' aria-current="page"':''; ?>><?php echo acm_h($areaLabel); ?></a><?php endforeach; ?></nav><?php endif; ?>
<?php if($success!==''): ?><div class="alert success"><?php echo acm_h($success); ?></div><?php endif; ?>
<?php if($error!==''): ?><div class="alert error"><?php echo acm_h($error); ?></div><?php endif; ?>

<?php if($view==='dashboard'): ?>
<div class="panel"><div class="section-title"><div><h2>Monthly / Quarterly Dashboard</h2><div class="meta">All cards and reports follow the selected year, period, and category.</div></div><a class="btn btn-success" href="charges_monitoring.php?view=dashboard&year=<?php echo $dashboardYear; ?>&period=<?php echo acm_h($periodMode); ?>&month=<?php echo $selectedMonth; ?>&quarter=<?php echo $selectedQuarter; ?>&category=<?php echo acm_h($dashboardCategory); ?>&export=xlsx">Export Filtered Excel</a></div>
<form method="GET" class="inline-form"><input type="hidden" name="view" value="dashboard"><div class="form-group"><label>Year</label><select name="year"><?php $yearOptions=[];foreach($years as $r)$yearOptions[]=intval($r['report_year']);if(!in_array($dashboardYear,$yearOptions,true))$yearOptions[]=$dashboardYear;rsort($yearOptions);foreach($yearOptions as $y):?><option value="<?php echo $y; ?>" <?php echo $dashboardYear===$y?'selected':''; ?>><?php echo $y; ?></option><?php endforeach;?></select></div><div class="form-group"><label>View</label><select name="period"><option value="monthly" <?php echo $periodMode==='monthly'?'selected':''; ?>>Monthly</option><option value="quarterly" <?php echo $periodMode==='quarterly'?'selected':''; ?>>Quarterly</option></select></div><div class="form-group"><label>Specific Month</label><select name="month"><option value="0">All Months</option><?php for($m=1;$m<=12;$m++):?><option value="<?php echo $m; ?>" <?php echo $selectedMonth===$m?'selected':''; ?>><?php echo acm_h(acm_month_name($m)); ?></option><?php endfor;?></select></div><div class="form-group"><label>Specific Quarter</label><select name="quarter"><option value="0">All Quarters</option><?php for($q=1;$q<=4;$q++):?><option value="<?php echo $q; ?>" <?php echo $selectedQuarter===$q?'selected':''; ?>>Q<?php echo $q; ?></option><?php endfor;?></select></div><div class="form-group"><label>Category</label><select name="category"><option value="">All Categories</option><?php foreach($categories as $key=>$meta):?><option value="<?php echo acm_h($key); ?>" <?php echo $dashboardCategory===$key?'selected':''; ?>><?php echo acm_h($meta['label']); ?></option><?php endforeach;?></select></div><button class="btn btn-primary">Apply</button></form></div>
<div class="grid" style="margin-bottom:18px"><div class="stat"><span>Records</span><strong><?php echo number_format((int)$kpis['records']); ?></strong></div><div class="stat"><span>Gross Charges</span><strong><?php echo acm_money($kpis['gross']); ?></strong></div><div class="stat"><span>Net Charges</span><strong><?php echo acm_money($kpis['net']); ?></strong></div><div class="stat"><span>Deducted / Collected</span><strong><?php echo acm_money($kpis['settled']); ?></strong></div><div class="stat"><span>Outstanding</span><strong><?php echo acm_money($kpis['outstanding']); ?></strong></div><div class="stat"><span>Reversed</span><strong><?php echo acm_money($kpis['reversed']); ?></strong></div></div>
<?php if($periodMode==='monthly'): ?>
<div class="panel"><div class="section-title"><div><h2><?php echo $dashboardYear; ?> Monthly Charges Trend</h2><div class="meta">Each month shows gross active charges and record count using the same year, month and category filters as the dashboard KPI cards.</div></div></div><div class="trend"><?php foreach($trendRows as $row):$height=max(4,(int)round(((float)$row['total']/$trendMax)*140));?><div class="monthbar"><span class="trend-value"><?php echo $row['total']>0?acm_h(acm_money($row['total'])):'₱0.00'; ?></span><div class="barwrap"><div class="bar" style="height:<?php echo $height; ?>px" title="<?php echo acm_h(acm_money($row['total'])); ?>"></div></div><small><?php echo acm_h($row['label']); ?></small><span class="trend-records"><?php echo number_format($row['records']); ?> rec</span></div><?php endforeach;?></div></div>
<?php else: ?>
<div class="panel"><div class="section-title"><div><h2><?php echo $dashboardYear; ?> Quarterly Charges Trend</h2><div class="meta">Gross active charges by quarter using the same dashboard filters.</div></div></div><div class="bars"><?php foreach($trendRows as $row):$height=max(8,(int)round(((float)$row['total']/$trendMax)*180));?><div class="bar-item"><span class="bar-value"><?php echo $row['total']>0?acm_money($row['total']):'₱0.00'; ?></span><div class="bar" style="height:<?php echo $height; ?>px"></div><span class="bar-label"><?php echo acm_h($row['label']); ?><br><?php echo number_format($row['records']); ?> rec</span></div><?php endforeach;?></div></div>
<?php endif; ?>
<div class="three-col"><div class="panel"><h2>Charges by Category</h2><div class="mini-list"><?php foreach($categoryTotals as $row):?><div class="mini-row"><div><b><?php echo acm_h(acm_category_label($row['category'])); ?></b><div class="meta"><?php echo number_format($row['records']); ?> records</div></div><b><?php echo acm_money($row['total']); ?></b></div><?php endforeach;if(!$categoryTotals):?><div class="empty">No data.</div><?php endif;?></div></div><div class="panel"><h2>Top Branches / Sections</h2><div class="mini-list"><?php foreach($branchTotals as $row):?><div class="mini-row"><div><b><?php echo acm_h($row['branch_section']?:'UNASSIGNED'); ?></b><div class="meta"><?php echo number_format($row['records']); ?> records</div></div><b><?php echo acm_money($row['total']); ?></b></div><?php endforeach;if(!$branchTotals):?><div class="empty">No data.</div><?php endif;?></div></div><div class="panel"><h2>Most Charged Employees</h2><div class="mini-list"><?php foreach($employeeTotals as $row):?><div class="mini-row"><div><b><?php echo acm_h($row['employee_name']); ?></b><div class="meta"><?php echo acm_h($row['employee_code']); ?> • <?php echo number_format($row['records']); ?> records</div></div><b><?php echo acm_money($row['total']); ?></b></div><?php endforeach;if(!$employeeTotals):?><div class="empty">No employee charge data.</div><?php endif;?></div></div></div>
<?php endif; ?>

<?php if($view==='entry' && $editRecord && strtoupper((string)($editRecord['billing_status']??''))==='RETURNED'): $rId=intval($editRecord['id']); ?>
<div class="acm-billing-banner" role="alert">
  <h3>Returned by Billing</h3>
  <p><?php echo nl2br(acm_h(($editRecord['billing_reason']??'')?:'No reason was given.')); ?></p>
  <p class="meta">Fix the charge below and save it to resubmit, or resubmit or withdraw it here.</p>
  <div class="acm-billing-actions">
    <form method="POST" onsubmit="return confirm('Resubmit this charge without changes?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_resubmit"><input type="hidden" name="record_id" value="<?php echo $rId; ?>"><button class="btn btn-primary">Resubmit</button></form>
    <form method="POST" onsubmit="return confirm('Withdraw this charge? It will be cancelled.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_withdraw"><input type="hidden" name="record_id" value="<?php echo $rId; ?>"><label for="acmBannerWithdraw">Withdraw reason</label><textarea id="acmBannerWithdraw" name="reason" required minlength="5" maxlength="500" placeholder="Why this charge is withdrawn (5-500 characters)"></textarea><button class="btn btn-danger">Withdraw</button></form>
  </div>
</div>
<?php endif; ?>
<?php if($view==='entry' && (!$editRecord || acd_pair($conn, intval($editRecord['id'])))): ?>
<?php require __DIR__ . '/helpers/charges_details_form.php'; ?>
<?php endif; ?>
<?php if($view==='entry' && $editRecord && !acd_pair($conn, intval($editRecord['id']))): ?>
<?php $form=$editRecord?:[]; ?>
<div class="panel"><div class="section-title"><div><h2><?php echo $editRecord?'Edit Draft':'New ' . acm_h(acm_category_label($type)); ?></h2><div class="meta">Entry form only. Saved data is reviewed separately in Records.</div></div><a class="btn btn-light" href="charges_monitoring.php?view=records&type=<?php echo acm_h($type); ?>">Open Records</a></div>
<form method="POST" enctype="multipart/form-data" id="chargeForm"><?php echo csrf_field(); ?><input type="hidden" name="action" value="save_record"><input type="hidden" name="category" value="<?php echo acm_h($type); ?>"><input type="hidden" name="record_id" value="<?php echo intval($editRecord['id']??0); ?>">
<div class="form-grid"><div class="form-group"><label>Transaction Date</label><input type="date" name="transaction_date" value="<?php echo acm_h($form['transaction_date']??date('Y-m-d')); ?>"></div><div class="form-group"><label>SW / Ocampos</label><select name="business_group" id="businessGroup"><option value="">Select</option><?php foreach($businessGroupOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo strtoupper($form['business_group']??'')===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Branch / Section *</label><select id="branchSection" name="branch_section" required><option value="">Select Branch / Section</option><?php $currentBranch=strtoupper((string)($form['branch_section']??''));if($currentBranch!==''&&!in_array($currentBranch,$branchOptions,true))$branchOptions[]=$currentBranch;foreach($branchOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentBranch===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Area / H.O</label><select id="areaHo" name="area_ho"><option value="">Select Area / H.O</option><?php $currentArea=acm_normalize_area_ho($form['area_ho']??'');if($currentArea!==''&&!in_array($currentArea,$areaOptions,true))$areaOptions[]=$currentArea;foreach($areaOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentArea===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Company</label><select id="company" name="company"><option value="">Select Company</option><?php $currentCompany=acm_normalize_company($form['company']??'');if(!isset($companyOptionMap[$currentCompany]))$currentCompany='';foreach($companyOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentCompany===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Control No.</label><input name="control_no" value="<?php echo acm_h($form['control_no']??''); ?>"></div>
<?php if($type==='EMPLOYEE'): ?><div class="form-group"><label>Employee Code</label><input list="employeeCodeList" id="employeeCode" name="employee_code" value="<?php echo acm_h($form['employee_code']??''); ?>"></div><div class="form-group"><label>Employee Name *</label><input id="employeeName" name="employee_name" required value="<?php echo acm_h($form['employee_name']??''); ?>"></div><div class="form-group"><label>Employee Status</label><select id="employeeStatus" name="employee_status"><option value="">Select Employee Status</option><?php $currentEmployeeStatus=strtoupper((string)($form['employee_status']??''));if($currentEmployeeStatus!==''&&!in_array($currentEmployeeStatus,$employeeStatusOptions,true))$employeeStatusOptions[]=$currentEmployeeStatus;foreach($employeeStatusOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentEmployeeStatus===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Charges Status</label><?php echo acm_charge_status_select($form['charge_status']??''); ?></div><input type="hidden" name="quantity" value="1">
<?php elseif($type==='SR'): ?><div class="form-group"><label>Negative Variance Category</label><select name="negative_category"><option value="">Select Category</option><?php $currentNeg=strtoupper((string)($form['negative_category']??''));if($currentNeg!==''&&!in_array($currentNeg,$detailCategoryOptions,true))$detailCategoryOptions[]=$currentNeg;foreach($detailCategoryOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentNeg===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Negative Variance Code *</label><input name="code_negative" required value="<?php echo acm_h($form['code_negative']??''); ?>"></div><div class="form-group"><label>Negative Qty *</label><input type="number" min="0.01" step="0.01" name="qty_negative" required value="<?php echo acm_h($form['qty_negative']??''); ?>"></div><div class="form-group"><label>Positive Variance Category</label><select name="positive_category"><option value="">Select Category</option><?php $currentPos=strtoupper((string)($form['positive_category']??''));if($currentPos!==''&&!in_array($currentPos,$detailCategoryOptions,true))$detailCategoryOptions[]=$currentPos;foreach($detailCategoryOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentPos===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Positive Variance Code *</label><input name="code_positive" required value="<?php echo acm_h($form['code_positive']??''); ?>"></div><div class="form-group"><label>Positive Qty *</label><input type="number" min="0.01" step="0.01" name="qty_positive" required value="<?php echo acm_h($form['qty_positive']??''); ?>"></div>
<?php elseif($type==='ACCOUNTABILITY'): ?><div class="form-group"><label>Category</label><select name="detail_category"><option value="">Select Category</option><?php $currentDetail=strtoupper((string)($form['detail_category']??''));if($currentDetail!==''&&!in_array($currentDetail,$detailCategoryOptions,true))$detailCategoryOptions[]=$currentDetail;foreach($detailCategoryOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentDetail===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Code</label><input name="code" value="<?php echo acm_h($form['code']??''); ?>"></div><div class="form-group"><label>Particular *</label><input name="particular" required value="<?php echo acm_h($form['particular']??''); ?>"></div><div class="form-group"><label>Quantity *</label><input type="number" min="0.01" step="0.01" name="quantity" required value="<?php echo acm_h($form['quantity']??'1'); ?>"></div>
<?php else: ?><div class="form-group"><label>Category</label><select name="detail_category"><option value="">Select Category</option><?php $currentDetail=strtoupper((string)($form['detail_category']??''));if($currentDetail!==''&&!in_array($currentDetail,$detailCategoryOptions,true))$detailCategoryOptions[]=$currentDetail;foreach($detailCategoryOptions as $v):?><option value="<?php echo acm_h($v); ?>" <?php echo $currentDetail===$v?'selected':''; ?>><?php echo acm_h($v); ?></option><?php endforeach;?></select></div><div class="form-group"><label>Code / Description *</label><input name="code" required value="<?php echo acm_h($form['code']??''); ?>"></div><div class="form-group"><label>Particular / Details</label><input name="particular" value="<?php echo acm_h($form['particular']??''); ?>"></div><div class="form-group"><label>Quantity *</label><input type="number" min="0.01" step="0.01" name="quantity" required value="<?php echo acm_h($form['quantity']??'1'); ?>"></div><?php endif; ?>
<div class="form-group"><label>Charge Amount *</label><input type="number" min="0.01" step="0.01" name="charge_amount" required value="<?php echo acm_h($form['charge_amount']??''); ?>"></div><div class="form-group"><label>Attachment</label><input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div><div class="form-group" style="grid-column:span 2"><label>Remarks</label><textarea name="remarks"><?php echo acm_h($form['remarks']??''); ?></textarea></div></div>
<div class="actions"><?php if($isAudit): ?><label class="checkline"><input type="checkbox" name="allow_duplicate" value="1"> Allow duplicate after review</label><?php endif; ?><button class="btn btn-primary" name="save_mode" value="SUBMITTED">Submit to Billing</button><?php if($editRecord):?><a class="btn btn-light" href="charges_monitoring.php?view=records&type=<?php echo acm_h($type); ?>&record=<?php echo intval($editRecord['id']); ?>">Cancel Edit</a><?php endif;?></div></form></div>
<?php endif; ?>

<?php if($view==='bulk'): ?>
<div class="panel"><div class="section-title"><div><h2>Bulk Entry — <?php echo acm_h(acm_category_label($type)); ?></h2><div class="meta">Encode many rows, validate everything, then save the whole batch as Draft. No Records table is shown on this page.</div></div><a class="btn btn-light" href="charges_monitoring.php?view=records&type=<?php echo acm_h($type); ?>">Open Records</a></div>
<div class="warning-box">All-or-nothing save: if any row is invalid or duplicated, no rows will be saved until the entire batch is corrected.</div>
<form method="POST" id="bulkEntryForm" style="margin-top:14px"><?php echo csrf_field(); ?><input type="hidden" name="action" value="save_bulk_records"><input type="hidden" name="category" value="<?php echo acm_h($type); ?>">
<div class="form-group"><span class="acd-loc-label" id="bulkLocLabel" style="display:block;margin-bottom:6px;font-weight:850">Location * <span class="meta">(applies to the whole batch)</span></span><div class="acm-loc-group" role="group" aria-labelledby="bulkLocLabel" style="display:flex;flex-wrap:wrap;gap:8px"><button type="button" class="acd-loc" data-loc="HO" aria-pressed="false">H.O</button><button type="button" class="acd-loc" data-loc="RETAIL" aria-pressed="false">Retail</button></div><input type="hidden" name="location" id="bulkLocation" value=""><div class="meta" id="bulkLocError" role="alert" hidden style="color:#b42318">Select a Location.</div></div>
<div class="bulk-wrap"><table class="bulk-table"><thead><tr><th>#</th><th>Date</th><th>SW / Ocampos</th><th class="bulk-h-ho" hidden>Department *</th><th class="bulk-h-ho" hidden>Section</th><th class="bulk-h-retail" hidden>Area *</th><th class="bulk-h-retail" hidden>Branch *</th><th>Company</th><th>Control No.</th>
<?php if($type==='EMPLOYEE'): ?><th>Employee Code</th><th>Employee Name *</th><th>Employee Status</th><th>Charge Status</th>
<?php elseif($type==='SR'): ?><th>Negative Category</th><th>Negative Code *</th><th>Negative Qty *</th><th>Positive Category</th><th>Positive Code *</th><th>Positive Qty *</th>
<?php else: ?><th>Category</th><th>Code<?php echo $type==='ACCOUNTABILITY'?'':' / Description'; ?></th><th>Particular<?php echo $type==='ACCOUNTABILITY'?' *':''; ?></th><th>Qty *</th><?php endif; ?>
<th>Amount *</th><th>Remarks</th><th>Action</th></tr></thead><tbody id="bulkRows"></tbody></table></div>
<div class="bulk-summary"><div><strong id="bulkRowCount">0 active rows</strong><div class="meta">Maximum 100 rows per batch. Attachments can be added later while editing the Draft in Records.</div></div><div><strong id="bulkAmountTotal">₱0.00</strong><div class="meta">Current batch total</div></div></div>
<div class="actions"><button type="button" class="btn btn-light" id="addBulkRow">Add Row</button><button type="button" class="btn btn-light" id="addFiveBulkRows">Add 5 Rows</button><button type="submit" class="btn btn-primary" onclick="return confirm('Validate and save all complete rows as Draft?');">Save All as Draft</button></div></form></div>
<?php endif; ?>

<?php if($view==='records'): ?>
<div class="panel"><div class="section-title"><div><h2><?php echo $acmTab==='billing' ? 'Billing Review' : ($acmTab==='my' ? 'My Entries' : ($isAllRecords ? 'All Charge Records' : acm_h(acm_category_label($type)) . ' Records')); ?></h2><div class="meta"><?php echo number_format($totalRecords); ?> matching records. <?php echo $acmTab==='billing' ? 'Submitted charges waiting for Billing. Open a record to return it or approve it to generate the AR.' : ($isAllRecords ? 'All charge categories are combined in this view.' : 'Entry fields are kept on separate New Entry and Bulk Entry pages.'); ?></div></div><div class="records-heading-actions"><?php if(!$isAllRecords): ?><?php if(acm_actor_can($acmActor,'entry')): ?><a class="btn btn-light" href="charges_monitoring.php?view=entry&type=<?php echo acm_h($type==='NOT_APPLICABLE'?'EMPLOYEE':$type); ?>">New Entry</a><?php endif; ?><?php if(acm_actor_can($acmActor,'bulk')): ?><a class="btn btn-light" href="charges_monitoring.php?view=bulk&type=<?php echo acm_h($type); ?>">Bulk Entry</a><?php endif; ?><?php endif; ?><a class="btn btn-success" href="charges_monitoring.php?<?php echo acm_h(http_build_query(array_merge($_GET,['export'=>'xlsx']))); ?>">Export Filtered Excel</a></div></div>
<?php
$recordYearOptions=[];foreach($years as $r){$y=intval($r['report_year']);if($y>=2000&&$y<=2100)$recordYearOptions[(string)$y]=(string)$y;}
$recordMonthOptions=[];$recordMonthLabels=[];for($m=1;$m<=12;$m++){$name=acm_month_name($m);$recordMonthOptions[(string)$m]=$name;$recordMonthLabels[(string)$m]=$name;}
$recordQuarterOptions=[];$recordQuarterLabels=[];for($q=1;$q<=4;$q++){$recordQuarterOptions[(string)$q]='Q'.$q;$recordQuarterLabels[(string)$q]='Q'.$q;}
$statusOptions=$isAllRecords?['ACTIVE','RESIGNED','AWOL','TERMINATED','CANCEL DISCREPANCY','N/A','DRAFT','POSTED','CLOSED','CANCELLED','REVERSED']:($type==='EMPLOYEE'?['ACTIVE','RESIGNED','AWOL','TERMINATED','CANCEL DISCREPANCY','N/A']:['DRAFT','POSTED','CLOSED','CANCELLED','REVERSED']);
$recordStatusOptions=[];foreach($statusOptions as $s)$recordStatusOptions[$s]=$s;
$recordBranchOptions=[];foreach($branches as $r){$b=strtoupper(trim((string)$r['branch_section']));if($b!=='')$recordBranchOptions[$b]=$b;}
?>
<form method="GET" class="records-filter-bar" id="recordsFilterForm" autocomplete="off">
<input type="hidden" name="view" value="<?php echo acm_h($acmTab); ?>"><input type="hidden" name="type" value="<?php echo acm_h($type); ?>"><?php if($acmArea!==''): ?><input type="hidden" name="area" value="<?php echo acm_h($acmArea); ?>"><?php endif; ?>
<?php acm_render_records_multi_filter('year','Year','All Years','Years',$filters['years'],$recordYearOptions); ?>
<?php acm_render_records_multi_filter('month','Month','All Months','Months',$filters['months'],$recordMonthOptions,$recordMonthLabels); ?>
<?php acm_render_records_multi_filter('quarter','Quarter','All Quarters','Quarters',$filters['quarters'],$recordQuarterOptions,$recordQuarterLabels); ?>
<?php acm_render_records_multi_filter('status',$isAllRecords?'Status':($type==='EMPLOYEE'?'Employee Status':'Status'),'All Statuses','Statuses',$filters['statuses'],$recordStatusOptions); ?>
<?php acm_render_records_multi_filter('branch','Branch / Section','All Branches / Sections','Branches / Sections',$filters['branches'],$recordBranchOptions); ?>
<div class="form-group"><label for="recordsSort">Sort</label><select id="recordsSort" name="sort"><?php $curSort=(string)($_GET['sort']??'new');foreach(acm_sort_options() as $sk=>$sl): ?><option value="<?php echo acm_h($sk); ?>"<?php echo $curSort===$sk?' selected':''; ?>><?php echo acm_h($sl); ?></option><?php endforeach; ?></select></div>
<div class="form-group"><label>Search</label><input id="recordsLiveSearch" name="q" value="<?php echo acm_h($filters['search']); ?>" placeholder="Search anything: name, code, control, branch, row, amount" aria-label="Live search records"></div>
<?php if($acmTab!=='billing') acm_render_records_multi_filter('billing_status','Billing','All Billing','Billing',$filters['billingStatuses'],['DRAFT'=>'Draft','SUBMITTED'=>'Submitted','RECEIVED'=>'Received','RETURNED'=>'Returned','APPROVED'=>'Approved','CANCELLED'=>'Cancelled','LEGACY'=>'Approved (legacy)']); ?>
<a class="btn btn-light records-clear-filters" href="charges_monitoring.php?view=<?php echo acm_h($acmTab); ?>&amp;type=<?php echo acm_h($type); ?><?php echo $acmArea!==''?'&amp;area='.acm_h($acmArea):''; ?>">Clear Filters</a>
</form></div>
<div class="panel"><div class="table-wrap records-table-wrap"><table class="records-table <?php echo $type==='EMPLOYEE'?'employee-records-table':''; ?>"><thead><tr><th class="col-record">Record</th><?php if($isAllRecords): ?><th class="col-category">Category</th><?php endif; ?><th class="col-period">Period</th><th class="col-branch">Branch / Section / Company</th><?php if($acmArea==='ho'): ?><th class="col-dept">Department / Section</th><?php endif; ?><th class="col-detail">Charge Detail</th><th class="col-amount">Amount / Settled</th><th class="col-outstanding">Outstanding</th><th class="col-status"><?php echo $type==='EMPLOYEE'?'Employee Status':'Status'; ?></th><th class="col-billing">Billing</th><?php if($acmTab==='my'): ?><th class="col-ar">AR No</th><?php endif; ?><th class="col-action">Action</th></tr></thead><tbody><?php foreach($recordRows as $row):$rowDate=!empty($row['transaction_date'])?date('M j, Y',strtotime($row['transaction_date'])):'-';$isClear=((float)$row['outstanding_amount']<=0.00001);$rowCategory=strtoupper(trim((string)($row['category']??'')));?><tr class="<?php echo ($selectedRecord && intval($selectedRecord['id'])===intval($row['id']))?'record-row-selected':''; ?>"><td class="col-record"><a class="record-link record-view-link" title="<?php echo acm_h($row['record_no']); ?>" href="charges_monitoring.php?<?php echo acm_h(http_build_query(array_merge($recordBaseParams,['record'=>intval($row['id'])]))); ?>"><?php echo acm_h($row['record_no']); ?></a><div class="record-meta"><span><?php echo acm_h($rowDate); ?></span><?php if($row['source_row']):?><span>Excel row <?php echo intval($row['source_row']); ?></span><?php endif;?></div></td><?php if($isAllRecords): ?><td class="col-category"><span class="pill blue category-pill"><?php echo acm_h(acm_category_label($rowCategory)); ?></span></td><?php endif; ?><td class="col-period"><span class="period-main"><?php echo acm_h(substr(acm_month_name($row['report_month']),0,3)); ?> <?php echo intval($row['report_year']); ?></span><div class="meta">Q<?php echo intval($row['report_quarter']); ?></div></td><td class="col-branch"><span class="branch-main"><?php echo acm_h($row['branch_section']?:'-'); ?></span><div class="branch-sub"><?php echo acm_h(acm_normalize_area_ho($row['area_ho']??'')?:'-'); ?><?php if($row['company']):?> • <?php echo acm_h($row['company']); ?><?php endif;?></div></td><?php if($acmArea==='ho'): ?><td class="col-dept"><span class="branch-main"><?php echo acm_h(($row['submitter_department']??'')?:'-'); ?></span><div class="branch-sub"><?php echo acm_h(($row['submitter_section']??'')?:'-'); ?></div></td><?php endif; ?><td class="col-detail"><?php if($rowCategory==='EMPLOYEE'):?><div class="detail-main"><?php echo acm_h($row['employee_name']?:'-'); ?></div><div class="detail-sub"><?php if($row['employee_code']):?><span><?php echo acm_h($row['employee_code']); ?></span><?php endif;?><?php if($row['control_no']):?><span>Control <?php echo acm_h($row['control_no']); ?></span><?php endif;?><span>Qty <?php echo acm_number($row['quantity']); ?></span></div><?php elseif($rowCategory==='SR'):?><div class="detail-main"><?php echo acm_h($row['code_negative']); ?> → <?php echo acm_h($row['code_positive']); ?></div><div class="detail-sub"><?php if($row['negative_category']||$row['positive_category']):?><span><?php echo acm_h(($row['negative_category']?:'-').' / '.($row['positive_category']?:'-')); ?></span><?php endif;?><span><?php echo acm_number($row['qty_negative']); ?> / <?php echo acm_number($row['qty_positive']); ?></span><?php if($row['control_no']):?><span>Control <?php echo acm_h($row['control_no']); ?></span><?php endif;?></div><?php else:?><div class="detail-main"><?php echo acm_h($row['code']?:$row['particular']); ?></div><div class="detail-sub"><?php if($row['detail_category']):?><span><?php echo acm_h($row['detail_category']); ?></span><?php endif;?><?php if($row['particular']):?><span><?php echo acm_h($row['particular']); ?></span><?php endif;?><?php if($row['control_no']):?><span>Control <?php echo acm_h($row['control_no']); ?></span><?php endif;?><span>Qty <?php echo acm_number($row['quantity']); ?></span></div><?php endif;?></td><td class="col-amount"><div class="money-stack"><b><?php echo acm_money($row['charge_amount']); ?></b><span class="meta">Settled <?php echo acm_money($row['settled_amount']); ?></span></div></td><td class="col-outstanding <?php echo $isClear?'is-clear':'is-due'; ?>"><b><?php echo acm_money($row['outstanding_amount']); ?></b></td><td class="col-status"><?php if($rowCategory==='EMPLOYEE'):$employeeStatus=strtoupper(trim((string)($row['employee_status']??'')));?><span class="pill <?php echo acm_employee_status_class($employeeStatus); ?>"><?php echo acm_h($employeeStatus!==''?$employeeStatus:'-'); ?></span><?php else:?><?php $stChip=acm_record_status_chip($row); ?><span class="pill <?php echo acm_h($stChip[1]); ?>"><?php echo acm_h($stChip[0]); ?></span><?php endif;?></td><td class="col-billing"><?php $chip=acm_billing_chip($row['billing_status']??null,$row['status']??''); ?><span class="pill acm-chip <?php echo $chip[1]; ?>"><?php echo acm_h($chip[0]); ?></span></td><?php if($acmTab==='my'): ?><td class="col-ar"><?php echo acm_h(($row['ar_no']??'')?:'-'); ?></td><?php endif; ?><td class="col-action"><a class="btn btn-light btn-sm record-view-link" href="charges_monitoring.php?<?php echo acm_h(http_build_query(array_merge($recordBaseParams,['record'=>intval($row['id'])]))); ?>">View</a></td></tr><?php endforeach;if(!$recordRows):?><tr><td colspan="<?php echo ($isAllRecords?10:9)+($acmArea==='ho'?1:0)+($acmTab==='my'?1:0); ?>" class="empty" role="status"><?php echo $acmTab==='billing'?'No charges waiting for Billing review.':($acmTab==='my'?'You have no charge entries yet.':'No records found.'); ?></td></tr><?php endif;?></tbody></table></div><?php $pages=(int)ceil($totalRecords/$perPage);$showFrom=$totalRecords?($currentPage-1)*$perPage+1:0;$showTo=min($totalRecords,$currentPage*$perPage);?><div class="records-footer"><div class="records-count">Showing <?php echo number_format($showFrom); ?>–<?php echo number_format($showTo); ?> of <?php echo number_format($totalRecords); ?> records</div><?php if($pages>1):?><div class="pagination"><?php for($p=max(1,$currentPage-3);$p<=min($pages,$currentPage+3);$p++):$query=array_merge($_GET,['page'=>$p]);?><a class="<?php echo $p===$currentPage?'active':''; ?>" href="charges_monitoring.php?<?php echo acm_h(http_build_query($query)); ?>"><?php echo $p; ?></a><?php endfor;?></div><?php endif;?></div></div>

<?php if($selectedRecord):
    $detailLabel = 'Charge Details';
    $detailValue = $selectedRecord['particular'] ?: ($selectedRecord['code'] ?: '-');
    if ($selectedRecord['category'] === 'EMPLOYEE') { $detailLabel = 'Employee'; $detailValue = $selectedRecord['employee_name'] ?: '-'; }
    elseif ($selectedRecord['category'] === 'SR') { $detailLabel = 'Variance Codes'; $detailValue = trim(($selectedRecord['code_negative'] ?: '-') . ' → ' . ($selectedRecord['code_positive'] ?: '-')); }
    $sourceIsImport = !empty($selectedRecord['source_file']) || !empty($selectedImportMeta);
    $importedAt = $selectedImportMeta['committed_at'] ?? ($selectedImportMeta['batch_created_at'] ?? $selectedRecord['created_at']);
    $timelineItems = [];
    foreach ($logs as $log) {
        $logLabel = acm_display_status($log['action']); $logDetails = $log['details']; $logChips = [];
        if ($log['action'] === 'SAVE_ITEM_DETAILS') { // readable item lines; old rows stored raw JSON
            $logText = ltrim((string)$logDetails) !== '' && ltrim((string)$logDetails)[0] === '[' ? aci_activity_text($logDetails) : (string)$logDetails;
            $logChips = array_values(array_filter(explode("
", $logText), 'strlen'));
            $logLabel = 'Item details saved' . (count($logChips) > 1 ? ' (' . count($logChips) . ' items)' : ''); $logDetails = '';
        }
        $timelineItems[] = ['when'=>$log['created_at'],'label'=>$logLabel,'details'=>$logDetails,'chips'=>$logChips,'by'=>$log['user_email'],'kind'=>'log'];
    }
    foreach ($settlements as $settlement) $timelineItems[] = ['when'=>$settlement['created_at'] ?? $settlement['settlement_date'],'label'=>'Settlement Recorded','details'=>acm_display_status($settlement['settlement_type']).' • '.acm_money($settlement['amount']).($settlement['reference_no']?' • '.$settlement['reference_no']:''),'by'=>$settlement['created_by_email'],'kind'=>'settlement'];
    usort($timelineItems, function($a,$b){ return strcmp((string)$b['when'], (string)$a['when']); });
?>
<div class="record-drawer-backdrop" id="recordDrawerBackdrop" aria-hidden="true"></div>
<aside class="record-drawer" id="recordDrawer" role="dialog" aria-modal="true" aria-labelledby="recordDrawerTitle">
  <div class="record-drawer-head">
    <div class="record-drawer-title">
      <div>
        <div class="meta" style="margin:0 0 5px"><?php echo acm_h(acm_category_label($selectedRecord['category'])); ?></div>
        <h2 id="recordDrawerTitle">Record Details</h2>
        <div style="margin-top:5px;color:#284f8d;font-size:13px;font-weight:900;overflow-wrap:anywhere"><?php echo acm_h($selectedRecord['record_no']); ?></div>
        <div class="actions" style="margin-top:9px">
          <?php $stChip=acm_record_status_chip($selectedRecord); ?><span class="pill <?php echo acm_h($stChip[1]); ?>"><?php echo acm_h($stChip[0]); ?></span>
          <?php if($sourceIsImport): ?><span class="source-badge">Imported from Excel<?php if($selectedImportMeta):?> • Batch #<?php echo intval($selectedImportMeta['batch_id']); ?><?php endif;?></span><?php endif; ?>
        </div>
      </div>
      <a class="drawer-close" id="recordDrawerClose" href="<?php echo acm_h($recordCloseUrl); ?>" aria-label="Close record details">×</a>
    </div>
  </div>
  <div class="record-drawer-body">
    <div class="drawer-money-grid" style="margin-bottom:12px">
      <div class="drawer-money"><span>Charge Amount</span><strong><?php echo acm_money($selectedRecord['charge_amount']); ?></strong></div>
      <div class="drawer-money"><span>Settled</span><strong><?php echo acm_money($selectedRecord['settled_amount']); ?></strong></div>
      <div class="drawer-money outstanding"><span>Outstanding</span><strong><?php echo acm_money($selectedRecord['outstanding_amount']); ?></strong></div>
    </div>

    <section class="drawer-section">
      <h3>Record Details</h3>
      <div class="drawer-info-grid">
        <div class="drawer-info"><label>Period</label><strong><?php echo intval($selectedRecord['report_year']); ?> / <?php echo acm_h(substr(acm_month_name($selectedRecord['report_month']),0,3)); ?> (Q<?php echo intval($selectedRecord['report_quarter']); ?>)</strong></div>
        <div class="drawer-info"><label>Transaction Date</label><strong><?php echo acm_h($selectedRecord['transaction_date'] ?: '-'); ?></strong></div>
        <div class="drawer-info"><label>Branch / Section</label><strong><?php echo acm_h($selectedRecord['branch_section'] ?: '-'); ?></strong></div>
        <div class="drawer-info"><label>Company</label><strong><?php echo acm_h($selectedRecord['company'] ?: '-'); ?></strong></div>
        <div class="drawer-info"><label>Control No.</label><strong><?php echo acm_h($selectedRecord['control_no'] ?: '-'); ?></strong></div>
        <div class="drawer-info"><label>Quantity</label><strong><?php echo acm_number($selectedRecord['quantity']); ?></strong></div>
        <?php if($selectedRecord['category']==='SR' && ($selectedRecord['negative_category'] || $selectedRecord['positive_category'])): ?><div class="drawer-info"><label>Variance Categories</label><strong><?php echo acm_h(($selectedRecord['negative_category']?:'-').' / '.($selectedRecord['positive_category']?:'-')); ?></strong></div><?php elseif($selectedRecord['category']!=='EMPLOYEE' && $selectedRecord['detail_category']): ?><div class="drawer-info"><label>Category</label><strong><?php echo acm_h($selectedRecord['detail_category']); ?></strong></div><?php endif; ?>
        <?php if($selectedRecord['category']==='EMPLOYEE'): ?>
          <div class="drawer-info"><label>Employee</label><strong><?php echo acm_h($selectedRecord['employee_name'] ?: '-'); ?></strong></div>
          <div class="drawer-info"><label>Employee Code / Status</label><strong><?php echo acm_h(($selectedRecord['employee_code'] ?: '-') . ' • ' . ($selectedRecord['employee_status'] ?: '-')); ?></strong></div>
        <?php elseif($selectedRecord['category']==='SR'): ?>
          <div class="drawer-info"><label>Negative Code / Qty</label><strong><?php echo acm_h($selectedRecord['code_negative'] ?: '-'); ?> • <?php echo acm_number($selectedRecord['qty_negative']); ?></strong></div>
          <div class="drawer-info"><label>Positive Code / Qty</label><strong><?php echo acm_h($selectedRecord['code_positive'] ?: '-'); ?> • <?php echo acm_number($selectedRecord['qty_positive']); ?></strong></div>
        <?php else: ?>
          <div class="drawer-info"><label>Code</label><strong><?php echo acm_h($selectedRecord['code'] ?: '-'); ?></strong></div>
          <div class="drawer-info"><label>Particular</label><strong><?php echo acm_h($selectedRecord['particular'] ?: '-'); ?></strong></div>
        <?php endif; ?>
        <?php if(trim((string)$selectedRecord['remarks'])!==''): ?><div class="drawer-info drawer-wide"><label>Remarks</label><div class="value"><?php echo nl2br(acm_h($selectedRecord['remarks'])); ?></div></div><?php endif; ?>
        <?php if(trim((string)$selectedRecord['attachment_name'])!==''): ?><div class="drawer-info drawer-wide"><label>Attachment</label><strong><?php echo acm_h($selectedRecord['attachment_name']); ?></strong></div><?php endif; ?>
      </div>
    </section>

    <?php $bStatus=strtoupper((string)($selectedRecord['billing_status']??''));$bChip=acm_billing_chip($bStatus,$selectedRecord['status']??'');$bId=intval($selectedRecord['id']);$bSubmitter=acm_is_submitter($acmActor,$selectedRecord)&&acm_actor_can($acmActor,'billing_withdraw'); ?>
    <section class="drawer-section" aria-labelledby="acmBillingTitle">
      <h3 id="acmBillingTitle">Billing</h3>
      <div class="drawer-info-grid">
        <div class="drawer-info"><label>Billing Status</label><strong><span class="pill <?php echo $bChip[1]; ?>"><?php echo acm_h($bChip[0]); ?></span></strong></div>
        <?php $bById=intval($selectedRecord['billing_by']??0);$bByName=$bById?(string)(acm_rows($conn,"SELECT full_name FROM users WHERE id={$bById} LIMIT 1")[0]['full_name']??''):''; ?>
        <div class="drawer-info"><label>Updated</label><strong><?php echo acm_h(trim($bByName.' '.($selectedRecord['billing_at']??''))?:'-'); ?></strong></div>
        <?php if(intval($selectedRecord['resubmit_count']??0)>0): ?><div class="drawer-info"><label>Resubmitted</label><strong><?php echo intval($selectedRecord['resubmit_count']); ?>x</strong></div><?php endif; ?>
        <?php if(!empty($selectedRecord['ar_path']) && acm_actor_can($acmActor,'ar_download')): ?><div class="drawer-info"><label>Acknowledgement Receipt</label><strong><?php if(!empty($selectedRecord['ar_no'])): ?>AR No <?php echo acm_h($selectedRecord['ar_no']); ?><br><?php endif; ?><a class="record-link" href="charges_monitoring.php?ar=<?php echo $bId; ?>" target="_blank" rel="noopener"><?php echo acm_h($selectedRecord['ar_name']?:'View AR'); ?></a></strong></div><?php endif; ?>
        <?php if(!empty($selectedRecord['ar_no'])): ?><div class="drawer-info"><label>Mode of payment</label><strong><?php echo acm_h(($selectedRecord['ar_payment_mode']??'')?:'-'); ?></strong></div><div class="drawer-info"><label>Reference No</label><strong><?php echo acm_h(($selectedRecord['ar_reference_no']??'')?:'-'); ?></strong></div><?php endif; ?>
      </div>
      <?php if(trim((string)($selectedRecord['billing_reason']??''))!==''): ?><div class="acm-billing-reason"><b><?php echo $bStatus==='CANCELLED'?'Withdraw reason':'Billing reason'; ?>:</b> <?php echo nl2br(acm_h($selectedRecord['billing_reason'])); ?></div><?php endif; ?>
      <?php $revPos=($selectedRecord['status']??'')==='REVERSED'?strrpos((string)$selectedRecord['remarks'],"\nREVERSE: "):false; if($revPos!==false): ?><div class="acm-billing-reason"><b>Reversal reason:</b> <?php echo nl2br(acm_h(substr((string)$selectedRecord['remarks'],$revPos+10))); ?></div><?php endif; ?>
      <div class="acm-billing-actions">
        <?php if($bStatus==='SUBMITTED' && acm_actor_can($acmActor,'billing_receive')): ?>
          <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_receive"><input type="hidden" name="record_id" value="<?php echo $bId; ?>"><h4>Receive this charge</h4><p class="acm-form-hint">Confirm Billing received it. After that you can return it if something is wrong, or approve it.</p><button class="btn btn-primary">Receive Charge</button></form>
        <?php endif; ?>
        <?php if($bStatus==='RECEIVED' && acm_actor_can($acmActor,'billing_return')): ?>
          <?php try { $bItems = aci_load($conn, $bId); } catch (Throwable $e) { $bItems = []; } if (!$bItems) $bItems = [['particular'=>$detailValue]]; ?>
          <form method="POST" onsubmit="return confirm('Approve this charge and generate the AR?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_approve"><input type="hidden" name="record_id" value="<?php echo $bId; ?>">
            <h4>Approve and generate AR</h4><p class="acm-form-hint">Posts the charge to Records and creates the Acknowledgement Receipt.</p>
            <label for="acmPreparedBy">Prepared by</label><input id="acmPreparedBy" type="text" value="<?php echo acm_h(trim((string)($_SESSION['full_name'] ?? ''))); ?>" readonly>
            <label for="acmIdNo">ID No.</label><input id="acmIdNo" type="text" name="id_no" maxlength="30" placeholder="Optional">
            <label for="acmPayMode">Mode of payment *</label><input id="acmPayMode" type="text" name="pay_mode" maxlength="60" list="acmPayModes" required><datalist id="acmPayModes"><option value="CASH"><option value="BPI QRPH"><option value="BPI QRPH / CASH"><option value="SALARY DEDUCTION"></datalist>
            <label for="acmRefNo">Reference No</label><input id="acmRefNo" type="text" name="ref_no" maxlength="80">
            <?php foreach (array_values($bItems) as $i => $it): $itDesc = trim((string)(($it['particular'] ?? '') ?: (($it['code'] ?? '') ?: trim(($it['code_negative'] ?? '') . ' → ' . ($it['code_positive'] ?? ''), ' →')))); ?>
            <label for="acmUom<?php echo $i; ?>">UOM, Item <?php echo $i + 1; ?>: <?php echo acm_h($itDesc !== '' ? $itDesc : '-'); ?></label><input id="acmUom<?php echo $i; ?>" type="text" name="uom[<?php echo $i; ?>]" value="PC" maxlength="10">
            <?php endforeach; ?>
            <button class="btn btn-success">Approve + Generate AR</button></form>
          <form method="POST" onsubmit="return confirm('Approve this charge without an AR?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_approve_noar"><input type="hidden" name="record_id" value="<?php echo $bId; ?>"><h4>Approve without AR</h4><p class="acm-form-hint">Posts the charge to Records. No Acknowledgement Receipt is created.</p><button class="btn btn-light">Approve without AR</button></form>
          <form method="POST" onsubmit="return confirm('Return this charge to the submitter?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_return"><input type="hidden" name="record_id" value="<?php echo $bId; ?>"><h4>Return to submitter</h4><p class="acm-form-hint">Use this when something is wrong. The submitter fixes it and resubmits.</p><label for="acmReturnReason">Return reason</label><textarea id="acmReturnReason" name="reason" required minlength="5" maxlength="500" placeholder="What needs to be fixed (5-500 characters)"></textarea><button class="btn btn-warning">Return</button></form>
        <?php endif; ?>
        <?php if($bStatus==='RETURNED' && $bSubmitter): ?>
          <a class="btn btn-primary" href="charges_monitoring.php?view=entry&type=<?php echo acm_h($selectedRecord['category']); ?>&record=<?php echo $bId; ?>&edit=1">Edit and Resubmit</a>
          <form method="POST" onsubmit="return confirm('Resubmit this charge without changes?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_resubmit"><input type="hidden" name="record_id" value="<?php echo $bId; ?>"><button class="btn btn-light">Resubmit</button></form>
        <?php endif; ?>
        <?php if(in_array($bStatus,['SUBMITTED','RETURNED'],true) && $bSubmitter): ?>
          <form method="POST" onsubmit="return confirm('Withdraw this charge? It will be cancelled.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_withdraw"><input type="hidden" name="record_id" value="<?php echo $bId; ?>"><h4>Withdraw this charge</h4><label for="acmWithdrawReason">Withdraw reason</label><textarea id="acmWithdrawReason" name="reason" required minlength="5" maxlength="500" placeholder="Why this charge is withdrawn (5-500 characters)"></textarea><button class="btn btn-danger">Withdraw</button></form>
        <?php endif; ?>
      </div>
    </section>

    <?php aci_render($conn, $selectedRecord); ?>

    <section class="drawer-section">
      <h3>Source Information</h3>
      <?php if($sourceIsImport): ?>
      <div class="drawer-source">
        <div class="drawer-info"><label>Source</label><strong>Excel Import</strong></div>
        <div class="drawer-info"><label>Import Batch</label><strong><?php echo $selectedImportMeta ? '#'.intval($selectedImportMeta['batch_id']) : '-'; ?></strong></div>
        <div class="drawer-info drawer-wide"><label>Workbook</label><strong><?php echo acm_h($selectedImportMeta['original_file_name'] ?? $selectedRecord['source_file']); ?></strong></div>
        <div class="drawer-info"><label>Worksheet</label><strong><?php echo acm_h($selectedRecord['source_sheet'] ?: ($selectedImportMeta['source_sheet'] ?? '-')); ?></strong></div>
        <div class="drawer-info"><label>Excel Row</label><strong><?php echo intval($selectedRecord['source_row'] ?: ($selectedImportMeta['source_row'] ?? 0)); ?></strong></div>
        <div class="drawer-info drawer-wide"><label>Imported</label><strong><?php echo acm_h($importedAt ?: '-'); ?></strong></div>
      </div>
      <?php else: ?>
      <div class="drawer-info"><label>Source</label><strong>Manual Entry</strong></div>
      <?php endif; ?>
    </section>

    <?php if(acm_actor_can($acmActor,'add_settlement') && in_array($selectedRecord['status'],['POSTED','CLOSED'],true) && (float)$selectedRecord['outstanding_amount']>0): ?>
    <section class="drawer-section drawer-settlement-form" id="drawerSettlementForm">
      <h3>Add Settlement</h3>
      <div class="drawer-note" style="margin-bottom:12px">The remaining balance updates automatically. Amounts above the outstanding balance are blocked.</div>
      <form method="POST" class="drawer-form-grid">
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="add_settlement"><input type="hidden" name="record_id" value="<?php echo intval($selectedRecord['id']); ?>">
        <div class="form-group"><label>Settlement Type</label><select name="settlement_type" required><option value="EMPLOYEE_DEDUCTION">Employee Deduction</option><option value="PRIME_COLLECTION">Prime Collection</option><option value="OTHER_COLLECTION">Other Collection</option><option value="REVERSAL">Adjustment Credit</option></select></div>
        <div class="form-group"><label>Amount</label><input type="number" name="settlement_amount" min="0.01" max="<?php echo acm_h($selectedRecord['outstanding_amount']); ?>" step="0.01" required></div>
        <div class="form-group"><label>Date</label><input type="date" name="settlement_date" value="<?php echo date('Y-m-d'); ?>" required></div>
        <div class="form-group"><label>Reference No.</label><input name="settlement_reference"></div>
        <div class="form-group wide"><label>Remarks</label><input name="settlement_remarks" placeholder="Optional note"></div>
        <div class="wide"><button class="btn btn-success" style="width:100%">Save Settlement</button></div>
      </form>
    </section>
    <?php endif; ?>

    <section class="drawer-section">
      <h3>Activity History</h3>
      <?php if($timelineItems): ?><div class="drawer-timeline">
      <?php foreach($timelineItems as $item): ?>
        <div class="timeline-item <?php echo $item['kind']==='settlement'?'success':''; ?>">
          <span class="timeline-dot"></span>
          <small><?php echo acm_h($item['when']); ?></small>
          <b><?php echo acm_h($item['label']); ?></b>
          <?php foreach(($item['chips'] ?? []) as $chip): [$chipName,$chipVal]=array_pad(explode(' | ',$chip,2),2,''); ?><div class="tl-chip"><span><?php echo acm_h($chipName); ?></span><b><?php echo acm_h($chipVal); ?></b></div><?php endforeach; ?>
          <?php if(trim((string)$item['details'])!==''): ?><div class="meta"><?php echo acm_h($item['details']); ?></div><?php endif; ?>
          <?php if(trim((string)$item['by'])!==''): ?><div class="meta">By <?php echo acm_h($item['by']); ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div><?php else: ?><div class="drawer-empty">No activity recorded yet.</div><?php endif; ?>
    </section>

    <?php $bAuditEdit = $selectedRecord['status']==='DRAFT' && (($bStatus==='' && acm_actor_can($acmActor,'post_record')) || acm_is_own_draft($acmActor,$selectedRecord)); // flow rows are edited via Billing, not Post; an author reopens own Draft ?>
    <?php if(acm_actor_can($acmActor,'cancel_record') && ($selectedRecord['status']==='DRAFT' || in_array($selectedRecord['status'],['POSTED','CLOSED'],true))): ?>
    <section class="drawer-section">
      <h3>Record Actions</h3>
      <div class="drawer-secondary-actions">
        <?php if($bAuditEdit): ?>
          <a class="btn btn-light" href="charges_monitoring.php?view=entry&type=<?php echo acm_h($selectedRecord['category']); ?>&record=<?php echo intval($selectedRecord['id']); ?>&edit=1">Edit Draft</a>
        <?php endif; ?>
        <?php if(in_array($selectedRecord['status'],['DRAFT','POSTED'],true)): ?>
          <form method="POST" onsubmit="return confirm('Cancel this record?');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="cancel_record"><input type="hidden" name="record_id" value="<?php echo intval($selectedRecord['id']); ?>"><div class="inline-form"><div class="form-group"><input name="reason" required placeholder="Cancellation reason"></div><button class="btn btn-danger">Cancel</button></div></form>
        <?php endif; ?>
        <?php if($isAudit && acm_can_reverse($selectedRecord)): ?>
          <form method="POST" onsubmit="return confirm('Reverse this record? It leaves every total at once and Billing is notified.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reverse_record"><input type="hidden" name="record_id" value="<?php echo intval($selectedRecord['id']); ?>"><div class="inline-form"><div class="form-group"><input name="reason" required placeholder="Reversal reason"></div><button class="btn btn-danger">Reverse</button></div></form>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>
  </div>
  <div class="record-drawer-foot">
    <a class="btn btn-light" id="recordDrawerCloseFooter" href="<?php echo acm_h($recordCloseUrl); ?>">Close</a>
    <?php if($bAuditEdit): ?><a class="btn btn-primary" href="charges_monitoring.php?view=entry&type=<?php echo acm_h($selectedRecord['category']); ?>&record=<?php echo intval($selectedRecord['id']); ?>&edit=1">Edit Draft</a><?php endif; ?>
    <?php if(acm_actor_can($acmActor,'add_settlement') && in_array($selectedRecord['status'],['POSTED','CLOSED'],true) && (float)$selectedRecord['outstanding_amount']>0): ?><button type="button" class="btn btn-success" id="drawerAddSettlement">Add Settlement</button><?php endif; ?>
  </div>
</aside>
<?php endif; ?>
<?php endif; ?>

<?php if($view==='import'): ?>
<?php if($canResetAuditImport): ?>
<div class="panel" style="border-color:#efc8c8;background:#fffafa">
  <div class="section-title">
    <div>
      <h2>Audit Data Management</h2>
      <div class="meta">Audit TC / System Admin only. Use this once to clear the currently imported Audit transaction data before the clean workbook re-import.</div>
    </div>
    <span class="pill red">TC / ADMIN ONLY</span>
  </div>
  <div class="three-col" style="margin-top:12px">
    <div class="stat"><span>Imported Audit Records</span><strong><?php echo number_format($adminImportedAuditCount); ?></strong></div>
    <div class="stat"><span>Manual Records Preserved</span><strong><?php echo number_format($adminManualAuditCount); ?></strong></div>
    <div class="stat"><span>Master Data / Settings</span><strong>Preserved</strong></div>
  </div>
  <div class="warning-box" style="margin-top:14px">
    This removes imported Audit transactions, their linked settlements/history, and old import batch history. Companies, branches, users, permissions, master options, dashboard preferences, and manual Audit records are not removed.
  </div>
  <form method="POST" style="margin-top:14px" onsubmit="return confirm('Delete all imported Audit transaction data now? This cannot be undone.');">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="delete_imported_audit_data">
    <div class="inline-form">
      <div class="form-group">
        <label>Type DELETE IMPORTED DATA to confirm</label>
        <input name="delete_confirmation" autocomplete="off" required placeholder="DELETE IMPORTED DATA">
      </div>
      <button class="btn btn-danger" <?php echo $adminImportedAuditCount<1?'disabled':''; ?>>Delete Imported Audit Data</button>
    </div>
  </form>
</div>
<?php endif; ?>
<div class="import-steps">
    <div class="import-step"><span class="step-no">1</span><div><strong>Upload Excel</strong><div class="meta">Choose the existing Audit workbook.</div></div></div>
    <div class="import-step"><span class="step-no">2</span><div><strong>Preview & Validate</strong><div class="meta">ORDESK checks all six Charges sheets.</div></div></div>
    <div class="import-step"><span class="step-no">3</span><div><strong>Apply Safe Import</strong><div class="meta">New rows are added, matching rows are updated, unchanged rows stay as one record, and workbook duplicates are blocked.</div></div></div>
    <div class="import-step"><span class="step-no">4</span><div><strong>Available in Records</strong><div class="meta">Imported entries become normal Charges records.</div></div></div>
</div>
<div class="two-col">
<div class="panel"><div class="section-title"><div><h2>Import Historical Charges Excel</h2><div class="meta">Upload the existing General Charges Monitoring workbook as-is. No manual re-entry or sheet renaming is required.</div></div></div>
<?php if(!class_exists('ZipArchive')):?><div class="warning-box">Excel import is unavailable because PHP ZipArchive is disabled. Ask the system administrator to enable the zip extension.</div><?php endif;?>
<form method="POST" enctype="multipart/form-data" class="upload-zone" style="margin-top:12px"><?php echo csrf_field(); ?><input type="hidden" name="action" value="upload_import"><div class="form-group"><label>Excel File (.xlsx, max 10MB)</label><input type="file" name="import_file" accept=".xlsx" required></div><div class="actions" style="margin-top:12px"><button class="btn btn-primary" <?php echo !class_exists('ZipArchive')?'disabled':''; ?>>Read File + Preview</button></div><div class="meta" style="margin-top:10px">The original workbook is stored with the import batch for Audit traceability.</div></form></div>
<div class="panel"><h2>Expected Worksheets</h2><div class="meta" style="margin-bottom:12px">ORDESK recognizes these six worksheets. Hidden helper sheets such as <b>D</b> are ignored.</div><div class="sheet-grid"><?php foreach($categories as $categoryKey=>$categoryMeta):?><div class="sheet-card"><b><?php echo acm_h($categoryMeta['sheet']); ?></b><div class="meta">Automatically mapped to <?php echo acm_h($categoryMeta['label']); ?></div></div><?php endforeach;?></div></div>
</div>
<?php if($importBatch): ?>
<div class="panel"><div class="section-title"><div><h2>Workbook Preview</h2><div class="meta"><b><?php echo acm_h($importBatch['original_file_name']); ?></b> • Batch #<?php echo intval($importBatch['id']); ?></div></div><span class="pill <?php echo $importBatch['status']==='COMPLETED'?'green':'orange'; ?>"><?php echo acm_h(acm_display_status($importBatch['status'])); ?></span></div>
<div class="sheet-grid" style="margin-top:14px"><?php foreach($importSheetSummary as $sheet):?><div class="sheet-card"><b>✓ <?php echo acm_h($sheet['source_sheet']); ?></b><div class="meta"><?php echo number_format($sheet['total_rows']); ?> rows detected<?php if((int)$sheet['review_rows']>0):?> • <?php echo number_format($sheet['review_rows']); ?> need review<?php endif;?><?php if((int)$sheet['error_rows']>0):?> • <?php echo number_format($sheet['error_rows']); ?> errors<?php endif;?></div></div><?php endforeach;?></div>
<div class="import-summary" style="margin-top:14px"><div class="stat"><span>Total Rows</span><strong><?php echo number_format($importBatch['total_rows']); ?></strong></div><div class="stat"><span>New</span><strong><?php echo number_format($importBatch['new_rows']); ?></strong></div><div class="stat"><span>Will Update</span><strong><?php echo number_format($importBatch['updated_rows']); ?></strong></div><div class="stat"><span>Unchanged</span><strong><?php echo number_format($importBatch['unchanged_rows']); ?></strong></div><div class="stat"><span>Needs Review</span><strong><?php echo number_format($importBatch['warning_rows']); ?></strong></div><div class="stat"><span>Workbook Duplicates</span><strong><?php echo number_format($importBatch['duplicate_rows']); ?></strong></div><div class="stat"><span>Errors</span><strong><?php echo number_format($importBatch['error_rows']); ?></strong></div></div>
<?php if($importBatch['status']==='PREVIEW'):?><?php $importableRows=(int)$importBatch['valid_rows']+(int)$importBatch['warning_rows']; ?><div class="import-actions-box" style="margin-top:14px"><form method="POST" onsubmit="return confirm('Apply this safe import with the selected option? New records are inserted, nothing is duplicated, and Error/Duplicate rows are skipped. Only Update existing + add changes matching records.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="commit_import"><input type="hidden" name="batch_id" value="<?php echo intval($importBatch['id']); ?>"><?php if($canResetAuditImport): ?><div style="margin-bottom:10px"><label style="display:block"><input type="radio" name="import_mode" value="append" checked> <strong>Add to existing data</strong> - insert new records only; existing records are not changed</label><label style="display:block"><input type="radio" name="import_mode" value="upsert"> <strong>Update existing + add</strong> - also overwrite matching records that changed in the workbook</label></div><?php endif; ?><button class="btn btn-success" <?php echo $importableRows<1?'disabled':''; ?>>Apply Safe Import (<?php echo number_format($importableRows); ?>)</button></form><?php if(((int)$importBatch['warning_rows']+(int)$importBatch['duplicate_rows']+(int)$importBatch['error_rows'])>0):?><a class="btn btn-light" href="charges_monitoring.php?view=import&batch=<?php echo intval($importBatch['id']); ?>&download=issues">Download Issues CSV</a><?php endif;?></div>
<?php elseif($importBatch['status']==='COMPLETED'):?>
<div class="result-banner" style="margin-top:14px"><b>Safe Import Complete</b><div style="margin-top:5px"><?php echo number_format($importBatch['new_rows']); ?> new record(s) added, <?php echo number_format($importBatch['updated_rows']); ?> existing record(s) updated, and <?php echo number_format($importBatch['unchanged_rows']); ?> already-current record(s) left unchanged. No matching record was inserted twice.<?php if((int)$importBatch['warning_rows']>0):?> <?php echo number_format($importBatch['warning_rows']); ?> non-blocking review note(s) were retained.<?php endif;?><?php if((int)$importBatch['error_rows']>0):?> <?php echo number_format($importBatch['error_rows']); ?> error row(s) still need correction.<?php endif;?><?php if((int)$importBatch['duplicate_rows']>0):?> <?php echo number_format($importBatch['duplicate_rows']); ?> duplicate/conflict row(s) were skipped.<?php endif;?></div></div>
<div class="import-actions-box" style="margin-top:12px"><a class="btn btn-primary" href="charges_monitoring.php?view=records&type=EMPLOYEE">View in Records</a><?php if(((int)$importBatch['warning_rows']+(int)$importBatch['duplicate_rows']+(int)$importBatch['error_rows'])>0):?><a class="btn btn-light" href="charges_monitoring.php?view=import&batch=<?php echo intval($importBatch['id']); ?>&download=issues">Download Issues CSV</a><?php endif;?><?php [$undoAllowed,$undoReason]=acm_import_batch_undo_check($conn,intval($importBatch['id'])); if($undoAllowed):?><form method="POST" onsubmit="return confirm('Undo this import batch? Only records from this batch will be removed.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="undo_import"><input type="hidden" name="batch_id" value="<?php echo intval($importBatch['id']); ?>"><button class="btn btn-light">Undo Import Batch</button></form><?php else:?><span class="meta"><?php echo acm_h($undoReason); ?></span><?php endif;?></div>
<?php elseif($importBatch['status']==='ROLLED_BACK'):?><div class="alert" style="margin-top:14px">This import batch was undone. Its imported records were removed without changing other Charges Report records.</div><?php endif;?></div>
<div class="panel"><div class="section-title"><div><h2>Preview & Validation Results</h2><div class="meta">Issues appear first. Preview shows up to 250 rows; totals above cover the full workbook.</div></div></div><div class="table-wrap"><table class="import-table"><thead><tr><th>Sheet / Row</th><th>Category</th><th>Import Action</th><th>Validation</th><th>Issue</th><th>Branch / Section</th><th>Control</th><th>Employee / Code</th><th>Amount</th></tr></thead><tbody><?php foreach($importRows as $row):$payload=json_decode($row['payload_json'],true)?:[];?><tr><td><b><?php echo acm_h($row['source_sheet']); ?></b><div class="meta">Row <?php echo intval($row['source_row']); ?></div></td><td><?php echo acm_h(acm_category_label($row['category'])); ?></td><td><b><?php echo acm_h(acm_import_action_label($row['import_action'] ?? 'NEW')); ?></b></td><td><span class="import-status <?php echo acm_h($row['validation_status']); ?>"><?php echo acm_h(acm_import_status_label($row['validation_status'])); ?></span></td><td><?php echo acm_h($row['validation_message']?:'Ready'); ?></td><td><?php echo acm_h($payload['branch_section']??''); ?></td><td><?php echo acm_h($payload['control_no']??''); ?></td><td><?php echo acm_h(($payload['employee_name']??'')?:(($payload['code']??'')?:($payload['code_negative']??''))); ?></td><td><?php echo acm_money($payload['charge_amount']??0); ?></td></tr><?php endforeach;if(!$importRows):?><tr><td colspan="9" class="empty">No preview rows.</td></tr><?php endif;?></tbody></table></div></div>
<?php endif; ?>
<div class="panel"><h2>Recent Import Batches</h2><div class="table-wrap"><table class="import-table"><thead><tr><th>File</th><th>Status</th><th>Total</th><th>New</th><th>Updated</th><th>Unchanged</th><th>Review</th><th>Duplicates</th><th>Errors</th><th>Date</th><th>Action</th></tr></thead><tbody><?php foreach($recentBatches as $batch):?><tr><td><b><?php echo acm_h($batch['original_file_name']); ?></b><div class="meta">Batch #<?php echo intval($batch['id']); ?></div></td><td><span class="pill <?php echo $batch['status']==='COMPLETED'?'green':'orange'; ?>"><?php echo acm_h(acm_display_status($batch['status'])); ?></span></td><td><?php echo number_format($batch['total_rows']); ?></td><td><?php echo number_format($batch['new_rows'] ?? 0); ?></td><td><?php echo number_format($batch['updated_rows'] ?? 0); ?></td><td><?php echo number_format($batch['unchanged_rows'] ?? 0); ?></td><td><?php echo number_format($batch['warning_rows']); ?></td><td><?php echo number_format($batch['duplicate_rows']); ?></td><td><?php echo number_format($batch['error_rows']); ?></td><td><?php echo acm_h($batch['created_at']); ?></td><td><div class="batch-actions"><a class="btn btn-light btn-sm" href="charges_monitoring.php?view=import&batch=<?php echo intval($batch['id']); ?>">Open</a></div></td></tr><?php endforeach;if(!$recentBatches):?><tr><td colspan="11" class="empty">No import batches yet.</td></tr><?php endif;?></tbody></table></div></div>
<?php endif; ?>
</div>
<datalist id="employeeCodeList"><?php foreach($employeeDirectory as $code=>$info):?><option value="<?php echo acm_h($code); ?>"><?php echo acm_h($info['name']); ?></option><?php endforeach;?></datalist>
<script>
(function(){
const branchDirectory=<?php echo json_encode($branchDirectory,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
const employeeDirectory=<?php echo json_encode($employeeDirectory,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
const branch=document.getElementById('branchSection'),area=document.getElementById('areaHo'),company=document.getElementById('company'),group=document.getElementById('businessGroup');
function fillBranch(){if(!branch)return;const key=String(branch.value||'').trim().toUpperCase(),info=branchDirectory[key];if(!info)return;if(area&&!area.value)area.value=info.area||'';if(company&&!company.value)company.value=info.company||'';if(group&&!group.value)group.value=info.group||'';}
if(branch&&!document.getElementById('chargesType')){branch.addEventListener('change',fillBranch);branch.addEventListener('blur',fillBranch);}
const employeeCode=document.getElementById('employeeCode'),employeeName=document.getElementById('employeeName'),employeeStatus=document.getElementById('employeeStatus');
function fillEmployee(){if(!employeeCode)return;const info=employeeDirectory[String(employeeCode.value||'').trim()];if(!info)return;if(employeeName&&!employeeName.value)employeeName.value=info.name||'';if(employeeStatus&&!employeeStatus.value)employeeStatus.value=info.status||'';}
if(employeeCode){employeeCode.addEventListener('change',fillEmployee);employeeCode.addEventListener('blur',fillEmployee);}

const bulkRows=document.getElementById('bulkRows');
if(bulkRows){
    const category=<?php echo json_encode($type); ?>;
    const bulkOptions={
        business:<?php echo json_encode($businessGroupOptions,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>,
        departments:<?php echo json_encode(acm_ho_departments(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>,
        areas:<?php echo json_encode(acm_retail_areas(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>,
        catalog:<?php echo json_encode(acd_entry_catalog()['branches'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>,
        companies:<?php echo json_encode($companyOptions,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>,
        statuses:<?php echo json_encode($employeeStatusOptions,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>,
        chargeStatuses:<?php echo json_encode(acm_charge_status_options(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>,
        details:<?php echo json_encode($detailCategoryOptions,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>
    };
    let nextIndex=0;
    const esc=(value)=>String(value??'').replace(/[&<>"']/g,(ch)=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
    const field=(index,name,type='text',extra='')=>`<input ${extra} type="${type}" name="rows[${index}][${name}]">`;
    const selectField=(index,name,values,cls='')=>`<select class="${cls}" name="rows[${index}][${name}]"><option value="">-</option>${(values||[]).map(v=>`<option value="${esc(v)}">${esc(v)}</option>`).join('')}</select>`;
    function detailCells(index){
        if(category==='EMPLOYEE') return `<td>${field(index,'employee_code','text','list="employeeCodeList" class="bulk-employee-code"')}</td><td>${field(index,'employee_name','text','class="bulk-employee-name wide"')}</td><td>${selectField(index,'employee_status',bulkOptions.statuses,'bulk-employee-status')}</td><td><select name="rows[${index}][charge_status]">${Object.entries(bulkOptions.chargeStatuses).map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join('')}</select></td>`;
        if(category==='SR') return `<td>${selectField(index,'negative_category',bulkOptions.details)}</td><td>${field(index,'code_negative')}</td><td>${field(index,'qty_negative','number','min="0.01" step="0.01"')}</td><td>${selectField(index,'positive_category',bulkOptions.details)}</td><td>${field(index,'code_positive')}</td><td>${field(index,'qty_positive','number','min="0.01" step="0.01"')}</td>`;
        return `<td>${selectField(index,'detail_category',bulkOptions.details)}</td><td>${field(index,'code')}</td><td>${field(index,'particular','text','class="wide"')}</td><td>${field(index,'quantity','number','min="0.01" step="0.01" value="1"')}</td>`;
    }
    const locInput=document.getElementById('bulkLocation'),locError=document.getElementById('bulkLocError'),locButtons=[...document.querySelectorAll('#bulkEntryForm .acd-loc')];
    // H.O rows post only ho_department/ho_section (server builds area/branch); Retail rows post area_ho + branch_section.
    function locCells(index){
        if(locInput.value==='HO') return `<td>${selectField(index,'ho_department',Object.keys(bulkOptions.departments),'bulk-dept wide').replace('>ONLINE AND MARKETING<','>MARKETING / CREATIVES<')}</td><td>${selectField(index,'ho_section',[],'bulk-sec')}</td>`;
        if(locInput.value==='RETAIL') return `<td>${selectField(index,'area_ho',bulkOptions.areas,'bulk-area')}</td><td>${selectField(index,'branch_section',[],'bulk-branch wide')}</td>`;
        return '';
    }
    function fillOptions(select,list,keep){if(!select)return;select.innerHTML='<option value="">-</option>'+list.map(v=>`<option value="${esc(v)}">${esc(v)}</option>`).join('');select.value=list.includes(keep)?keep:'';}
    function syncRow(row){
        const dept=row.querySelector('.bulk-dept'),sec=row.querySelector('.bulk-sec'),area=row.querySelector('.bulk-area'),branch=row.querySelector('.bulk-branch');
        if(dept&&sec){const list=bulkOptions.departments[dept.value]||[];fillOptions(sec,list,sec.value);sec.disabled=!list.length;}
        if(area&&branch)fillOptions(branch,Object.keys(bulkOptions.catalog).filter(code=>area.value&&bulkOptions.catalog[code].area===area.value).sort(),branch.value);
    }
    function rowHtml(index){
        return `<tr data-row-index="${index}"><td class="bulk-row-no">${index+1}</td><td>${field(index,'transaction_date','date',`value="<?php echo date('Y-m-d'); ?>"`)}</td><td>${selectField(index,'business_group',bulkOptions.business)}</td>${locCells(index)}<td>${selectField(index,'company',bulkOptions.companies,'bulk-company wide')}</td><td>${field(index,'control_no')}</td>${detailCells(index)}<td>${field(index,'charge_amount','number','min="0.01" step="0.01" class="bulk-amount amount"')}</td><td>${field(index,'remarks','text','class="wide"')}</td><td><div class="actions" style="margin:0;flex-wrap:nowrap"><button type="button" class="btn btn-light btn-sm bulk-duplicate">Copy</button><button type="button" class="btn btn-danger btn-sm bulk-remove">Remove</button></div></td></tr>`;
    }
    function addRow(values=null){
        if(bulkRows.children.length>=100){alert('Maximum 100 rows per batch.');return;}
        const index=nextIndex++;
        bulkRows.insertAdjacentHTML('beforeend',rowHtml(index));
        const row=bulkRows.lastElementChild;
        if(values){const put=([name,value])=>{const input=row.querySelector(`[name="rows[${index}][${name}]"]`);if(input)input.value=value;};const first=['ho_department','area_ho'];Object.entries(values).filter(([n])=>first.includes(n)).forEach(put);syncRow(row);Object.entries(values).filter(([n])=>!first.includes(n)).forEach(put);}
        updateBulkSummary();
    }
    function rowValues(row){const values={};row.querySelectorAll('input,select').forEach(input=>{const match=input.name.match(/\[([^\]]+)\]$/);if(match)values[match[1]]=input.value;});return values;}
    function fillBulkBranch(input){const row=input.closest('tr'),info=branchDirectory[String(input.value||'').trim().toUpperCase()];if(!row||!info)return;const areaInput=row.querySelector('.bulk-area'),companyInput=row.querySelector('.bulk-company'),groupInput=row.querySelector('select[name$="[business_group]"]');if(areaInput&&!areaInput.value)areaInput.value=info.area||'';if(companyInput&&!companyInput.value)companyInput.value=info.company||'';if(groupInput&&!groupInput.value)groupInput.value=info.group||'';}
    function fillBulkEmployee(input){const row=input.closest('tr'),info=employeeDirectory[String(input.value||'').trim()];if(!row||!info)return;const name=row.querySelector('.bulk-employee-name'),status=row.querySelector('.bulk-employee-status');if(name&&!name.value)name.value=info.name||'';if(status&&!status.value)status.value=info.status||'';}
    function updateBulkSummary(){let active=0,total=0;bulkRows.querySelectorAll('tr').forEach(row=>{const values=rowValues(row);const meaningful=Object.entries(values).some(([name,value])=>!['transaction_date','quantity','business_group'].includes(name)&&String(value).trim()!=='');if(meaningful)active++;total+=Number(values.charge_amount||0)||0;});document.getElementById('bulkRowCount').textContent=`${active} active row${active===1?'':'s'}`;document.getElementById('bulkAmountTotal').textContent=new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(total);}
    function setBulkLocation(value){
        const locKeys=['ho_department','ho_section','area_ho','branch_section'];
        const hasData=[...bulkRows.querySelectorAll('tr')].some(row=>Object.entries(rowValues(row)).some(([n,v])=>!['transaction_date','quantity','business_group',...locKeys].includes(n)&&String(v).trim()!==''||locKeys.includes(n)&&String(v).trim()!==''));
        if(hasData&&!confirm('Changing the Location clears the rows entered so far. Continue?'))return;
        locInput.value=value;
        locButtons.forEach(b=>b.setAttribute('aria-pressed',b.dataset.loc===value?'true':'false'));
        document.querySelectorAll('.bulk-h-ho').forEach(th=>th.hidden=value!=='HO');
        document.querySelectorAll('.bulk-h-retail').forEach(th=>th.hidden=value!=='RETAIL');
        locError.hidden=true;
        bulkRows.replaceChildren();nextIndex=0;
        for(let i=0;i<5;i++)addRow();
    }
    locButtons.forEach(b=>b.addEventListener('click',()=>{if(b.dataset.loc!==locInput.value)setBulkLocation(b.dataset.loc);}));
    document.getElementById('bulkEntryForm').addEventListener('submit',(event)=>{if(!locInput.value){event.preventDefault();locError.hidden=false;locButtons[0].focus();}});
    bulkRows.addEventListener('change',(event)=>{if(event.target.classList.contains('bulk-dept')||event.target.classList.contains('bulk-area'))syncRow(event.target.closest('tr'));if(event.target.classList.contains('bulk-branch'))fillBulkBranch(event.target);if(event.target.classList.contains('bulk-employee-code'))fillBulkEmployee(event.target);updateBulkSummary();});
    bulkRows.addEventListener('input',updateBulkSummary);
    bulkRows.addEventListener('click',(event)=>{const row=event.target.closest('tr');if(!row)return;if(event.target.classList.contains('bulk-remove')){row.remove();updateBulkSummary();}if(event.target.classList.contains('bulk-duplicate'))addRow(rowValues(row));});
    document.getElementById('addBulkRow').addEventListener('click',()=>addRow());
    document.getElementById('addFiveBulkRows').addEventListener('click',()=>{for(let i=0;i<5;i++)addRow();});
    for(let i=0;i<5;i++)addRow();
}
})();
</script>

<script>
(function(){
  const filterForm=document.getElementById('recordsFilterForm');
  if(filterForm){
    const liveSearch=document.getElementById('recordsLiveSearch');
    const multiFilters=Array.from(filterForm.querySelectorAll('[data-records-multi]'));
    let searchTimer=null;
    let filterTimer=null;
    let submitting=false;
    const submitFilters=(keepSearchFocus,openFilterKey)=>{
      if(submitting)return;
      submitting=true;
      sessionStorage.setItem('acmRecordsFilterScroll',String(window.scrollY));
      if(keepSearchFocus)sessionStorage.setItem('acmRecordsSearchFocus','1');
      else sessionStorage.removeItem('acmRecordsSearchFocus');
      if(openFilterKey)sessionStorage.setItem('acmRecordsOpenFilter',openFilterKey);
      else sessionStorage.removeItem('acmRecordsOpenFilter');
      if(typeof filterForm.requestSubmit==='function')filterForm.requestSubmit();else filterForm.submit();
    };
    const scheduleFilterSubmit=(openFilterKey,delay=550)=>{
      clearTimeout(filterTimer);
      filterTimer=setTimeout(()=>submitFilters(false,openFilterKey),delay);
    };
    const updateMultiSummary=(multi)=>{
      const allBox=multi.querySelector('[data-select-all]');
      const options=Array.from(multi.querySelectorAll('[data-filter-option]'));
      const selected=options.filter(option=>option.checked);
      if(allBox)allBox.checked=selected.length===0;
      const summary=multi.querySelector('[data-summary-text]');
      if(!summary)return;
      const allLabel=multi.dataset.allLabel||'All';
      const noun=multi.dataset.noun||'items';
      if(selected.length===0)summary.textContent=allLabel;
      else if(selected.length===1)summary.textContent=selected[0].dataset.optionLabel||selected[0].value;
      else summary.textContent=`${selected.length} ${noun} selected`;
    };
    multiFilters.forEach(multi=>{
      const allBox=multi.querySelector('[data-select-all]');
      const options=Array.from(multi.querySelectorAll('[data-filter-option]'));
      const key=multi.dataset.filterKey||'';
      updateMultiSummary(multi);
      multi.addEventListener('toggle',()=>{
        if(multi.open)multiFilters.forEach(other=>{if(other!==multi)other.open=false;});
      });
      if(allBox){
        allBox.addEventListener('change',()=>{
          if(allBox.checked)options.forEach(option=>{option.checked=false;});
          else if(!options.some(option=>option.checked))allBox.checked=true;
          updateMultiSummary(multi);
          scheduleFilterSubmit(key,400);
        });
      }
      options.forEach(option=>option.addEventListener('change',()=>{
        if(allBox)allBox.checked=false;
        updateMultiSummary(multi);
        scheduleFilterSubmit(key,650);
      }));
    });
    document.addEventListener('click',event=>{
      if(!event.target.closest('[data-records-multi]'))multiFilters.forEach(multi=>{multi.open=false;});
    });
    const sortSelect=document.getElementById('recordsSort');
    if(sortSelect)sortSelect.addEventListener('change',()=>submitFilters(false,''));
    if(liveSearch){
      liveSearch.addEventListener('input',()=>{
        clearTimeout(searchTimer);
        clearTimeout(filterTimer);
        searchTimer=setTimeout(()=>submitFilters(true,''),450);
      });
      liveSearch.addEventListener('keydown',event=>{
        if(event.key==='Enter'){event.preventDefault();clearTimeout(searchTimer);clearTimeout(filterTimer);submitFilters(true,'');}
      });
    }
    const savedFilterScroll=sessionStorage.getItem('acmRecordsFilterScroll');
    if(savedFilterScroll!==null){
      requestAnimationFrame(()=>window.scrollTo(0,parseInt(savedFilterScroll,10)||0));
      sessionStorage.removeItem('acmRecordsFilterScroll');
    }
    if(liveSearch&&sessionStorage.getItem('acmRecordsSearchFocus')==='1'){
      sessionStorage.removeItem('acmRecordsSearchFocus');
      requestAnimationFrame(()=>{liveSearch.focus();const end=liveSearch.value.length;try{liveSearch.setSelectionRange(end,end);}catch(e){}});
    }
    const openFilterKey=sessionStorage.getItem('acmRecordsOpenFilter');
    if(openFilterKey){
      sessionStorage.removeItem('acmRecordsOpenFilter');
      const multi=multiFilters.find(item=>item.dataset.filterKey===openFilterKey);
      if(multi)requestAnimationFrame(()=>{multi.open=true;});
    }
  }

  const drawer=document.getElementById('recordDrawer');
  if(drawer){
    document.body.classList.add('drawer-open-body');
    const closeDrawer=(event)=>{
      if(event) event.preventDefault();
      drawer.style.display='none';
      const backdrop=document.getElementById('recordDrawerBackdrop');
      if(backdrop) backdrop.style.display='none';
      document.body.classList.remove('drawer-open-body');
      const url=new URL(window.location.href); url.searchParams.delete('record');
      history.replaceState({},'',url.toString());
    };
    ['recordDrawerClose','recordDrawerCloseFooter'].forEach(id=>{const el=document.getElementById(id);if(el)el.addEventListener('click',closeDrawer);});
    const backdrop=document.getElementById('recordDrawerBackdrop'); if(backdrop)backdrop.addEventListener('click',closeDrawer);
    document.addEventListener('keydown',e=>{if(e.key==='Escape')closeDrawer(e);});
    const add=document.getElementById('drawerAddSettlement');
    if(add) add.addEventListener('click',()=>{const form=document.getElementById('drawerSettlementForm');if(form){form.classList.add('open');form.scrollIntoView({behavior:'smooth',block:'start'});const amount=form.querySelector('input[name="settlement_amount"]');if(amount) setTimeout(()=>amount.focus(),250);}});
    const saved=sessionStorage.getItem('acmRecordsScroll');
    if(saved!==null){requestAnimationFrame(()=>window.scrollTo(0,parseInt(saved,10)||0));sessionStorage.removeItem('acmRecordsScroll');}
  }
  document.querySelectorAll('.record-view-link').forEach(link=>link.addEventListener('click',()=>sessionStorage.setItem('acmRecordsScroll',String(window.scrollY))));
})();
</script>

</body></html>
