<?php
/* V2.1023 PMMD Tracking (PMMD Team Coordinator). CONTROLLER ONLY: guards, CSRF, POST handlers (PRG), data loading, then pmmd_tracking_view.php.
   ===== CONTRACT for pmmd_tracking_view.php (Karen) =====
   URL: pmmd_tracking.php?tab=materials|projects|partners|showcases|dashboard[&id=N] (old tab=reports = dashboard). pmmd_url($tab, $id = 0, array $extra = []) builds links (relative, h() it).
   Always: $isTc (bool), $readOnlyCard (bool: PMMD staff opened a showcase QR; show ONLY the card from $showcase, no tabs/forms/files/history),
     $tab, $id, $tabs [tab => label], $flash (null | ['type'=>'success'|'error','msg'=>string]; show once), $old (POST values of the last failed save, re-fill forms),
     $q (search text), $showArchived (bool, ?archived=1), h($s) = htmlspecialchars, csrf_field(), $notFound (bool: id given but record missing).
   Page chrome: copy audit_directory.php header/footer: <head> + `include __DIR__.'/sidebar.php'` + <div class="main"> ... ; sidebar needs <body> + the usual css.
   Per tab (arrays are plain PHP arrays from helpers/pmmd_tracking.php; bank_account exists ONLY in $partner):
     materials : $materials [id,item_name,brand,current_qty,min_qty,remarks,bought,used,last_bought (Y-m-d|null)] (Low = current_qty <= min_qty, default min 3, sorted Low first), $lowCount,
                 $materialKpis [items,bought,used,low], filters (GET, keep in links): $q, $fLocation (location_id, 0 = all), $fPerson (personnel name, '' = all; options $personnelUsed [names]), $fStatus (status=all|in|low),
                 $locations [id,name] (active), $locationsAll (+is_archived), $users [id,full_name],
                 detail ($id): $material (+bought,used,last_bought; current = current_qty), $moves [move_type IN|OUT,qty,move_date,location_name,personnel_name,remarks,created_by_name,created_at] newest first (filter GET move=IN|OUT), $history [created_at,user_email,action,details]
     projects  : $projects [id,name,description,location_text,contractor_id,contractor_name,supplier_names [names],file_count] (filter GET contractor_id), $projectKpis [projects,contractors,suppliers,files],
                 $contractors, $suppliers [id,name], detail: $project (+suppliers [id,name], supplier_ids, contractor_name),
                 $files [id,kind,original_name,mime,size,amount,doc_date,uploaded_at] (kinds INVOICE|BOQ|PLAN), $history. File link: pmmd_file.php?id=<file id> (&download=1)
     partners  : $partners [id,name,partner_type,services,contact_person,contact_number,has_profile] (filter GET type=CONTRACTOR|SUPPLIER), $partnerKpis [contractors,with_profile,projects_linked,bank_hidden],
                 detail: $partner (all columns EXCEPT bank_account unless $bankRevealed; always bank_masked = digits but last 4 as '*', '' if none), $bankRevealed (bool, one page view after POST bank_reveal),
                 $links ['projects'=>[id,name],'showcases'=>[id,code,branch]], $files (kind PROFILE), $history.
                 Show = POST bank_reveal; Hide = plain link pmmd_url('partners', id). Edit form: NEVER print bank_account into the input (blank = keep; checkbox bank_clear=1 = remove).
                 "Save remarks" = partner_save with the record's other fields as hidden inputs and bank_account blank.
     showcases : $showcases [id,code,width_cm,depth_cm,height_cm,branch,supplier_id,supplier_name,defects,added] (filters GET branch, supplier_id -> $fBranch, $fSupplier), $showcaseKpis [showcases,no_defects,branches,suppliers],
                 $branches [code strings], $suppliers, detail: $showcase (+supplier_name, entries [entry_type DEFECT|REMARK,details,created_at,created_by_name] newest first = timeline),
                 $showcaseUrl (absolute URL for the QR), $history
     dashboard : $dtab (GET dtab) in $dtabs [project_cost=>'Project Cost', materials_used=>'Materials Used', low_stock=>'Low Stock', showcases=>'Showcase Defects'] (default project_cost),
                 $reportModel (JSON for the shared Charges engine; series cost|usage|defects, row maps usage / defects (by branch) / defects_supplier; shape in pmmd_report_model),
                 $lowStock [id,item_name,brand,current_qty,min_qty,bought,used,last_bought] (snapshot; low_stock chart = usage rows limited to these item_name).
                 Download: pmmd_export.php?dtab=<$dtab>&mode=monthly|quarterly|yearly&periods[]=2026-11 (2026-Q4 | 2026); old ?module=materials|projects|showcases still works.
   POST forms: method=post (+enctype=multipart/form-data for file_upload), csrf_field(), hidden action, hidden return_tab + return_id (where to land if the save fails). Disable the submit button after click.
     location_save  location_id(0=new) name                       location_archive (use archive)
     material_save  material_id(0=new) item_name brand min_qty remarks [new only: qty move_date]
     stock_in       material_id qty move_date remarks
     stock_out      material_id qty move_date location_id personnel(user id | "other") personnel_other remarks
     partner_save   partner_id(0=new) name partner_type(CONTRACTOR|SUPPLIER|BOTH) services contact_person contact_number bank_account remarks
     project_save   project_id(0=new) name description location_text contractor_id supplier_ids[]
     file_upload    entity_type(PROJECT|PARTNER) entity_id kind(INVOICE|BOQ|PLAN|PROFILE) files[] (multiple, pdf/jpg/png/xlsx) [INVOICE: amount doc_date]     file_archive  file_id
     showcase_save  showcase_id(0=new) width_cm depth_cm height_cm branch supplier_id remarks
     showcase_entry showcase_id entry_type(DEFECT|REMARK) details
     project_link   project_id op(contractor|supplier_add|supplier_remove) partner_id (contractor: 0 = none)
     bank_reveal    partner_id (logged as BANK_VIEW in the history)
     archive        entity(material|location|partner|project|showcase) record_id restore(1 = un-archive)
   Messages are English strings from the helpers ("Only N left in stock."). Success/failure always comes back as $flash after the redirect. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/pmmd_tracking.php';
require_once __DIR__ . '/helpers/ceo_approvals.php'; // V2.1041: ca_real_admin() for the System Admin delete (pmmd_bulk_delete + view); only this page needs it

// Not logged in: remember a scanned showcase QR so login.php can return to it (whitelisted pattern; John approved 2026-12-10).
if (!ordesk_is_logged_in()) {
    if (($_GET['tab'] ?? '') === 'showcases' && (int)($_GET['id'] ?? 0) > 0) $_SESSION['ordesk_login_return'] = 'pmmd_tracking.php?tab=showcases&id=' . (int)$_GET['id'];
    header('Location: login.php'); exit;
}

// Nothing on this page sends arrays except the supplier checkboxes: a tampered tab[]=x or name[]=x must not reach (string) casts / array offsets.
foreach ($_GET as $k => $v) if (is_array($v)) unset($_GET[$k]);
foreach ($_POST as $k => $v) if (is_array($v) && $k !== 'supplier_ids' && $k !== 'ids') unset($_POST[$k]); // ids: System Admin delete, digits checked in pmmd_bulk_delete
$tabs = ['materials' => 'Materials Inventory', 'projects' => 'Projects', 'partners' => 'Contractors & Suppliers', 'showcases' => 'Showcases', 'dashboard' => 'Dashboard'];
if (($_GET['tab'] ?? '') === 'reports') $_GET['tab'] = 'dashboard'; // old Reports links
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'materials';
$id = max(0, (int)($_GET['id'] ?? 0));
$isTc = ordesk_is_pmmd_tc();
$readOnlyCard = false;
if (!$isTc) {
    // TC: everything. PMMD team (staff/admin acting) on GET: only one showcase card from a QR. Anyone else: 403, no data.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ordesk_is_pmmd_team() && $tab === 'showcases' && $id > 0) $readOnlyCard = true;
    else ordesk_forbidden('PMMD Team Coordinator access required.');
}
// Files bigger than post_max_size: PHP drops every field (token too), so say what happened instead of "Invalid security token".
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    parse_str((string)(parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_QUERY) ?? ''), $rq);
    $rt = is_string($rq['tab'] ?? null) && isset($tabs[$rq['tab']]) ? $rq['tab'] : 'projects';
    $_SESSION['pmmd_flash'] = ['type' => 'error', 'msg' => 'The files are too large to upload together. Upload fewer or smaller files (up to 5 files, ' . pmmd_mb(pmmd_upload_limits()[0]) . ' each, ' . pmmd_mb(pmmd_upload_limits()[1]) . ' together).'];
    header('Location: pmmd_tracking.php?tab=' . $rt . (is_string($rq['id'] ?? null) && (int)$rq['id'] > 0 ? '&id=' . (int)$rq['id'] : '')); exit;
}
require_csrf_for_post();

try {
    pmmd_ensure_schema($conn);
} catch (Throwable $e) {
    error_log('ORDESK PMMD Tracking: ' . $e->getMessage());
    http_response_code(503);
    exit('PMMD Tracking is not set up yet. Please try again later.');
}

if (!function_exists('h')) { function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }
function pmmd_url($tab, $id = 0, array $extra = []) {
    return 'pmmd_tracking.php?' . http_build_query(['tab' => $tab] + ($id ? ['id' => (int)$id] : []) + $extra);
}

if ($readOnlyCard) {
    $row = pmmd_showcase($conn, $id);
    if (!$row || (int)$row['is_archived'] === 1) ordesk_not_found('Showcase not found.');
    $showcase = array_intersect_key($row, array_flip(['code', 'width_cm', 'depth_cm', 'height_cm', 'branch', 'supplier_name', 'entries'])); // no files, bank data or audit columns
    $flash = $old = null; $notFound = false;
    require __DIR__ . '/pmmd_tracking_view.php';
    exit;
}

/* ---------- POST (PRG) ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $back = isset($tabs[$_POST['return_tab'] ?? '']) ? [$_POST['return_tab'], max(0, (int)($_POST['return_id'] ?? 0))] : ['materials', 0];
    $to = $back;
    $msg = 'Saved.';
    $P = fn($k) => $_POST[$k] ?? '';
    try {
        switch ($act) {
            case 'location_save': pmmd_location_save($conn, (int)$P('location_id'), $P('name')); $msg = 'Location saved.'; break;
            case 'material_save':
                $mid = pmmd_material_save($conn, (int)$P('material_id'), $_POST);
                $to = ['materials', $mid]; $msg = 'Item saved.'; break;
            case 'stock_in': pmmd_stock_in($conn, (int)$P('material_id'), $P('qty'), $P('move_date'), $P('remarks')); $msg = 'Stock added.'; break;
            case 'stock_out':
                $who = (string)$P('personnel');
                pmmd_stock_out($conn, (int)$P('material_id'), $P('qty'), $P('move_date'), (int)$P('location_id'), $who === 'other' ? 0 : (int)$who, $P('personnel_other'), $P('remarks'));
                $msg = 'Usage logged.'; break;
            case 'partner_save': $to = ['partners', pmmd_partner_save($conn, (int)$P('partner_id'), $_POST)]; $msg = 'Contractor / supplier saved.'; break;
            case 'project_save': $to = ['projects', pmmd_project_save($conn, (int)$P('project_id'), $_POST)]; $msg = 'Project saved.'; break;
            case 'file_upload':
                $type = (string)$P('entity_type');
                pmmd_file_add($conn, $type, (int)$P('entity_id'), strtoupper((string)$P('kind')), $_POST, $_FILES['files'] ?? null);
                $to = [$type === 'PARTNER' ? 'partners' : 'projects', (int)$P('entity_id')]; $msg = 'File uploaded.'; break;
            case 'file_archive':
                $f = pmmd_file_archive($conn, (int)$P('file_id'));
                $to = [$f['entity_type'] === 'PARTNER' ? 'partners' : 'projects', (int)$f['entity_id']]; $msg = 'File archived.'; break;
            case 'showcase_save': $to = ['showcases', pmmd_showcase_save($conn, (int)$P('showcase_id'), $_POST)]; $msg = 'Showcase saved.'; break;
            case 'showcase_entry': pmmd_showcase_entry_add($conn, (int)$P('showcase_id'), $P('entry_type'), $P('details')); $to = ['showcases', (int)$P('showcase_id')]; $msg = 'Entry added.'; break;
            case 'project_link': pmmd_project_link($conn, (int)$P('project_id'), (string)$P('op'), (int)$P('partner_id')); $to = ['projects', (int)$P('project_id')]; $msg = 'Project updated.'; break;
            case 'bank_reveal':
                $pid = (int)$P('partner_id');
                if (!pmmd_partner($conn, $pid)) throw new InvalidArgumentException('Record not found.');
                pmmd_log($conn, 'partner', $pid, 'BANK_VIEW', 'Bank account shown');
                $_SESSION['pmmd_bank_reveal'] = $pid; // one page view only
                $to = ['partners', $pid]; $msg = 'Bank account shown. It hides again when you leave this page.'; break;
            case 'archive':
                $ent = (string)$P('entity'); $restore = !empty($_POST['restore']);
                pmmd_archive($conn, $ent, (int)$P('record_id'), !$restore);
                $to = [['material' => 'materials', 'location' => 'materials', 'partner' => 'partners', 'project' => 'projects', 'showcase' => 'showcases'][$ent], 0];
                $msg = $restore ? 'Record restored.' : 'Record archived.'; break;
            case 'bulk_delete':
                $ent = (string)$P('entity');
                $res = pmmd_bulk_delete($conn, $ent, is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [], (string)$P('confirm_text'));
                $to = [['material' => 'materials', 'location' => 'materials', 'partner' => 'partners', 'project' => 'projects', 'showcase' => 'showcases'][$ent], 0, !empty($_POST['from_archived']) && $ent !== 'location' ? ['archived' => 1] : []];
                $msg = $res['count'] . ' record' . ($res['count'] === 1 ? '' : 's') . ' deleted permanently.' . ($res['skipped'] ? ' Not deleted: ' . implode(' ', $res['skipped']) : ''); break;
            default: throw new InvalidArgumentException('Unknown action.');
        }
        $_SESSION['pmmd_flash'] = ['type' => 'success', 'msg' => $msg];
    } catch (InvalidArgumentException $e) {
        $_SESSION['pmmd_flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        $_SESSION['pmmd_old'] = array_diff_key($_POST, ['csrf_token' => 1]);
        $to = $back;
    } catch (Throwable $e) {
        error_log('ORDESK PMMD Tracking: ' . $e->getMessage());
        $_SESSION['pmmd_flash'] = ['type' => 'error', 'msg' => 'Could not save. Please try again.'];
        $_SESSION['pmmd_old'] = array_diff_key($_POST, ['csrf_token' => 1]);
        $to = $back;
    }
    header('Location: ' . pmmd_url($to[0], $to[1], $to[2] ?? []));
    exit;
}

/* ---------- GET: load data ---------- */
$flash = $_SESSION['pmmd_flash'] ?? null; unset($_SESSION['pmmd_flash']);
$old = $_SESSION['pmmd_old'] ?? []; unset($_SESSION['pmmd_old']);
$q = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 100);
$showArchived = !empty($_GET['archived']);
$notFound = false;
$history = [];

$gs = fn($k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';

if ($tab === 'materials') {
    $fLocation = max(0, (int)$gs('location_id'));
    $fPerson = mb_substr($gs('personnel'), 0, 120);
    $fStatus = in_array($gs('status'), ['in', 'low'], true) ? $gs('status') : 'all';
    $materials = pmmd_materials($conn, $q, $showArchived, $fLocation, $fPerson, $fStatus);
    $materialKpis = pmmd_material_kpis($conn);
    $lowCount = (int)$materialKpis['low'];
    $personnelUsed = pmmd_personnel_used($conn);
    $locations = pmmd_locations($conn);
    $locationsAll = pmmd_locations($conn, true);
    $users = pmmd_users($conn);
    if ($id) {
        $material = pmmd_material($conn, $id);
        $notFound = !$material;
        $moves = $material ? pmmd_moves($conn, $id, (string)($_GET['move'] ?? '')) : [];
        $history = $material ? pmmd_history($conn, 'material', $id) : [];
    }
} elseif ($tab === 'projects') {
    $projects = pmmd_projects($conn, $q, (int)$gs('contractor_id'), $showArchived);
    $projectKpis = pmmd_project_kpis($conn);
    $contractors = pmmd_partners($conn, '', 'CONTRACTOR');
    $suppliers = pmmd_partners($conn, '', 'SUPPLIER');
    if ($id) {
        $project = pmmd_project($conn, $id);
        $notFound = !$project;
        if ($project) { // an archived partner already on the project stays in the pickers, so saving the form does not drop it
            $contractors = pmmd_partners_keep($conn, $contractors, [$project['contractor_id']]);
            $suppliers = pmmd_partners_keep($conn, $suppliers, $project['supplier_ids']);
        }
        $files = $project ? pmmd_files($conn, 'PROJECT', $id) : [];
        $history = $project ? pmmd_history($conn, 'project', $id) : [];
    }
} elseif ($tab === 'partners') {
    $partners = pmmd_partners($conn, $q, $gs('type'), $showArchived);
    $partnerKpis = pmmd_partner_kpis($conn);
    $bankRevealed = false;
    if ($id) {
        $partner = pmmd_partner($conn, $id);
        $notFound = !$partner;
        $bankRevealed = $partner && ($_SESSION['pmmd_bank_reveal'] ?? 0) === $id;
        unset($_SESSION['pmmd_bank_reveal']);
        if ($partner) {
            $partner['bank_masked'] = pmmd_mask_bank($partner['bank_account'] ?? '');
            if (!$bankRevealed) unset($partner['bank_account']); // full number never reaches the HTML unless just revealed
        }
        $links = $partner ? pmmd_partner_links($conn, $id) : ['projects' => [], 'showcases' => []];
        $files = $partner ? pmmd_files($conn, 'PARTNER', $id) : [];
        $history = $partner ? pmmd_history($conn, 'partner', $id) : [];
    }
} elseif ($tab === 'showcases') {
    $fBranch = strtoupper(mb_substr($gs('branch'), 0, 60));
    $fSupplier = max(0, (int)$gs('supplier_id'));
    $showcases = pmmd_showcases($conn, $q, $showArchived, $fBranch, $fSupplier);
    $showcaseKpis = pmmd_showcase_kpis($conn);
    $branchGroups = pmmd_branch_groups($conn);
    $branches = array_merge(...array_values($branchGroups));
    // the list filter also offers branches that left the catalog but still have showcases (and the current pick), so changing another filter never drops it
    $filterGroups = $branchGroups;
    $filterGroups['Other'] = array_merge($filterGroups['Other'], array_diff(array_unique(array_filter(array_merge(array_column(ap_rows($conn, 'SELECT DISTINCT branch FROM pmmd_showcases'), 'branch'), [$fBranch]))), $branches));
    sort($filterGroups['Other'], SORT_NATURAL | SORT_FLAG_CASE);
    $suppliers = pmmd_partners($conn, '', 'SUPPLIER');
    if ($id) {
        $showcase = pmmd_showcase($conn, $id);
        $notFound = !$showcase;
        if ($showcase) $suppliers = pmmd_partners_keep($conn, $suppliers, [$showcase['supplier_id']]);
        $showcaseUrl = (ordesk_is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\') . '/pmmd_tracking.php?tab=showcases&id=' . $id;
        $history = $showcase ? pmmd_history($conn, 'showcase', $id) : [];
    }
} else {
    $dtabs = ['project_cost' => 'Project Cost', 'materials_used' => 'Materials Used', 'low_stock' => 'Low Stock', 'showcases' => 'Showcase Defects'];
    $dtab = isset($dtabs[$gs('dtab')]) ? $gs('dtab') : 'project_cost';
    $reportModel = pmmd_report_model($conn);
    $lowStock = pmmd_materials($conn, '', false, 0, '', 'low');
    $matLabels = pmmd_material_labels($conn); // same chart labels as the usage model
}

require __DIR__ . '/pmmd_tracking_view.php';
