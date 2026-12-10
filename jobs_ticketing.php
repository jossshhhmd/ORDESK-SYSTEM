<?php
/* PATCH V2 402: Stock Control Monitoring sorts OFJI Jobs, Quotations and BackJobs by submitted date (created_at) newest-to-oldest. */
/* PATCH V2 401: Stock Control Monitoring Dates now show Submitted + Due + Updated; date filters remain based on created_at. */
/* PATCH V2 399: Stock Control sidebar ticket-type split + OFJI-only normal Jobs Monitoring. */
/* PATCH V2 398: Billing Jobs dedicated list/detail UX; restore Billing Ticketing module from mistaken V396/V397 target. */
/* PATCH V2 395: Jobs Monitoring compact Status / Approval UI cleanup and actor-label normalization. */
/* PATCH V2 393: Stock Control Work Queue unified detail UX + route-aware status/completion guards. */
/* PATCH 373: Remove redundant legacy Jobs View selector; keep BackJob status inside Smart Filters. */
/* PATCH 372: Smart Search + server-side pagination pilot for Jobs list views. */
/* PATCH 308: Code of Services moved from Quotation creation to approved Quotation → Job conversion. */
/* PATCH 307: Manager Oversight — all Jobs visibility with separate Active/Completed/Cancelled read-only views. */
/* PATCH 296: Quotation cancellation UX — visible action, friendly confirmation, atomic conversion guard */
/* PATCH 252: Goldsmith Forward Job route visibility */
/* PATCH 221: SW Asia Branch + Goldsmith workspace routing with Jobs/Reports-only access */
/* PATCH 242: Lock Attachment label cleanup + PATCH 241 No Charge flow */
/* PATCH 218: Immediate Fully Paid Billing verification + friendly Billing review UI */
/* PATCH 217: Billing all-branch active Jobs visibility without mixing the action queue */
/* PATCH 216: Required BackJob attachment below Job Description */
/* PATCH 215: BackJob With Charge / Without Charge friendly payment flow */
/* PATCH 213: Fix empty Goldsmith Workspace dropdown during approved Quotation conversion */
/* PATCH 212: Raw Quotations are repaired to Stock Control approval and never routed to Goldsmith */
/* PATCH 211: Friendly Quotation cancellation with audit trail and admin restore */
/* PATCH 210: Friendly Stock Control Quotation approval and Branch conversion flow */
/* PATCH 209: Pre-local audit fix — scope legacy payment upgrades and complete extended-record migration */
/* PATCH 208: Scope guard — extend payment flow only to BackJob and converted-Quotation Job; preserve normal Job behavior */
/* PATCH 207: Unified Job / BackJob / converted-Quotation Partial and Fully Paid flow */
/* PATCH 206: Reliable Billing second-payment detection and stale-stage auto-heal */
/* PATCH 251: Billing Approval Undo + Reopen Review */
/* PATCH 205: Billing second-payment notification navigation label */
/* PATCH 202: Partial Payment second receipt + Branch/Billing friendly flow */
/* PATCH 201: Branch-friendly Jobs UI, simple statuses, and compact ticket list */
/* PATCH 200: Remove OGAL Goldsmith route; OGAL uses OFJI / Stock Control */
/* PATCH 198: Direct Selected Goldsmith Routing + Stock Control Shadow Monitoring */
/* PATCH 197: Auditless Jobs Flow + Zero-Typing Branch Release */
/* PATCH 176: Jobs Required Fields Validation */
/* PATCH 172: SM Submit Jobs / Quotations / BackJobs Access */
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/* PATCH 143: Quotation Final Payment Verification Holding Status */
/* PATCH 140: Quotation Convert Action Moved to Branch */
/* PATCH 128: Converted Quotation Payment Flow Scope + Audit Trigger Fix */
/* PATCH 127: Branch Receive Action After Billing Payment Confirmation */
/* PATCH 125: Jobs Payment Notification Table Helper Fix */
/* PATCH 124: Converted Job Payment Focus + Branch Payment Notification */
/* PATCH 122: Simple Branch Payment Update + Billing Confirmation */
/* PATCH 121: Billing Payment Layer Foundation */
/* PATCH 119: Jobs Quotation Approval + Convert to Job Flow */
/* PATCH 116: Job Number One-Line Queue Fix */
/*
PATCH 99: Jobs Status Pill No-Wrap UI Fix
ORDESK - Office Request & Dispatch System
*/

require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/upload.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/goldsmith.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$user_id = intval($_SESSION["user_id"]);
$full_name = $_SESSION["full_name"] ?? "";
$email = $_SESSION["email"] ?? "";
$role = strtoupper($_SESSION["role"] ?? "");
$department = strtoupper($_SESSION["department"] ?? "");
$branch = function_exists("ordesk_current_branch") ? ordesk_current_branch() : strtoupper($_SESSION["branch"] ?? "");

$is_admin = $role === "ADMIN";
$is_sm = $is_admin || (function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : ($role === "STOCK_CONTROL"));
$is_branch = $role === "RETAIL" && $branch !== "";
$is_billing = $is_admin || (function_exists("ordesk_is_billing_team") ? ordesk_is_billing_team() : (($role === "STAFF" || $role === "MANAGER") && in_array($department, ["BILLING", "BILLING AND COLLECTION"], true)));
$is_manager_oversight = function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight();
// PATCH 197: Audit performs the physical check outside ORDESK. Audit users no longer
// participate in Jobs, BackJobs, or Quotations inside this module.
$is_audit = false;

$can_access = $is_admin || $is_sm || $is_branch || $is_billing || $is_manager_oversight;
if (!$can_access) {
    header("Location: dashboard.php");
    exit;
}

/* PATCH V2 390: Stock Control Jobs Ticketing uses four grouped workspaces.
 * This is a navigation/presentation layer only. Existing Jobs, Quotation,
 * BackJob, Goldsmith, Billing, release, notification and permission logic remains intact.
 */
$jobs_stock_workspace_user = function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : ($role === "STOCK_CONTROL");
$jobs_stock_workspace = "";
$jobs_stock_monitor_view = strtolower(trim((string)($_GET["view"] ?? "")));
$jobs_stock_queue_view = strtolower(trim((string)($_GET["queue"] ?? "my")));
if ($jobs_stock_workspace_user && $_SERVER["REQUEST_METHOD"] === "GET") {
    $requestedWorkspace = strtolower(trim((string)($_GET["workspace"] ?? "")));
    $rawMode = strtolower(trim((string)($_GET["mode"] ?? "")));
    $rawType = strtoupper(trim((string)($_GET["ticket_type"] ?? $_GET["type"] ?? "JOB")));

    if (!in_array($requestedWorkspace, ["overview", "work_queue", "monitoring", "create_submit"], true)) {
        if ($rawMode === "") $requestedWorkspace = "overview";
        elseif ($rawMode === "submit") $requestedWorkspace = "create_submit";
        else $requestedWorkspace = "monitoring";
    }
    $jobs_stock_workspace = $requestedWorkspace;

    if ($jobs_stock_workspace === "monitoring") {
        if (!in_array($jobs_stock_monitor_view, ["all", "quotations", "backjobs", "completed", "cancelled"], true)) {
            if (in_array($rawType, ["QUOTATION", "QUOTATIONS", "QUOTE", "QTN"], true)) $jobs_stock_monitor_view = "quotations";
            elseif (in_array($rawType, ["BACKJOB", "BACKJOBS", "BACK_JOB"], true)) $jobs_stock_monitor_view = "backjobs";
            elseif ($rawMode === "completed") $jobs_stock_monitor_view = "completed";
            elseif ($rawMode === "cancelled") $jobs_stock_monitor_view = "cancelled";
            else $jobs_stock_monitor_view = "all";
        }
        if ($jobs_stock_monitor_view === "quotations") {
            $_GET["ticket_type"] = "quotation";
            if ($rawMode === "" || !in_array($rawMode, ["dashboard", "pending", "in_progress", "completed", "for_receive"], true)) $_GET["mode"] = "dashboard";
        } elseif ($jobs_stock_monitor_view === "backjobs") {
            $_GET["ticket_type"] = "backjob";
            if ($rawMode === "" || !in_array($rawMode, ["dashboard", "pending", "in_progress", "completed", "cancelled", "for_branch_receive"], true)) $_GET["mode"] = "dashboard";
        } elseif ($jobs_stock_monitor_view === "completed") {
            $_GET["ticket_type"] = "job";
            $_GET["mode"] = "completed";
            if (!isset($_GET["status_filter"]) || trim((string)$_GET["status_filter"]) === "") $_GET["status_filter"] = "COMPLETED";
        } elseif ($jobs_stock_monitor_view === "cancelled") {
            $_GET["ticket_type"] = "job";
            $_GET["mode"] = "cancelled";
        } else {
            $_GET["ticket_type"] = "job";
            if ($rawMode === "" || in_array($rawMode, ["pending", "in_progress", "for_branch_receive"], true)) $_GET["mode"] = "dashboard";
        }
    } elseif ($jobs_stock_workspace === "overview" || $jobs_stock_workspace === "work_queue") {
        if ($rawMode === "") $_GET["mode"] = "dashboard";
        if (!isset($_GET["ticket_type"])) $_GET["ticket_type"] = "job";
        if (!in_array($jobs_stock_queue_view, ["my", "all", "forwarded"], true)) $jobs_stock_queue_view = "my";
    } elseif ($jobs_stock_workspace === "create_submit") {
        if (!isset($_GET["ticket_type"])) $_GET["ticket_type"] = "job";
        if ($rawMode === "") $_GET["mode"] = "dashboard";
    }
}

require_csrf_for_post();

if ($_SERVER["REQUEST_METHOD"] === "POST" && $is_manager_oversight) {
    ordesk_forbidden("Manager Oversight is read-only in Jobs Ticketing. You can open every Job and its history, but operational actions stay with the assigned teams.");
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function jobsTicketTypeFromRequest() {
    $raw = strtoupper(trim((string)($_POST["ticket_type"] ?? $_GET["ticket_type"] ?? $_GET["type"] ?? "JOB")));
    if (in_array($raw, ["BACKJOB", "BACKJOBS", "BACK_JOB"], true)) return "BACKJOB";
    if (in_array($raw, ["QUOTATION", "QUOTATIONS", "QUOTE", "QTN"], true)) return "QUOTATION";
    return "JOB";
}

function jobsIsBackJobType($value) {
    return strtoupper(trim((string)$value)) === "BACKJOB";
}

function jobsIsQuotationType($value) {
    $value = strtoupper(trim((string)$value));
    return in_array($value, ["QUOTATION", "QUOTE", "QTN"], true);
}

function jobsIsConvertedQuotationJob($job) {
    if (!is_array($job)) return false;
    if (jobsIsQuotationType($job["ticket_type"] ?? "")) return false;
    return trim((string)($job["source_quotation_no"] ?? "")) !== "" || intval($job["source_quotation_id"] ?? 0) > 0;
}

function jobsConvertedQuotationSql($alias = "j") {
    $prefix = $alias !== "" ? $alias . "." : "";
    return "(COALESCE(" . $prefix . "source_quotation_no,'') <> '' OR COALESCE(" . $prefix . "source_quotation_id,0) > 0)";
}

function jobsTypeWhere($isBackJob, $alias = "", $isQuotation = false) {
    $column = ($alias !== "" ? $alias . "." : "") . "ticket_type";
    if ($isQuotation) return "COALESCE($column, 'JOB') = 'QUOTATION'";
    return $isBackJob ? "COALESCE($column, 'JOB') = 'BACKJOB'" : "COALESCE($column, 'JOB') NOT IN ('BACKJOB','QUOTATION')";
}

function jobsWorkspaceLabel($isBackJob, $isQuotation) {
    if ($isQuotation) return "Quotation";
    return $isBackJob ? "BackJobs" : "Jobs Ticketing";
}

function jobsNormalizeGoldsmith($value) {
    return ordesk_goldsmith_normalize_workspace($value);
}

function jobsGoldsmithProcessorLabel($value) {
    return ordesk_goldsmith_workspace_label($value);
}

function jobsBranchLabel($value) {
    return function_exists('ordesk_branch_label') ? ordesk_branch_label($value) : strtoupper(trim((string)$value));
}

function jobsGoldsmithCanProcess($value, $isAdmin, $isStockTeam, $isBranchUser, $branch) {
    return ordesk_goldsmith_can_process($value, $isAdmin, $isStockTeam, $isBranchUser, $branch);
}

function jobsBackJobStatusFilterOptions() {
    return [
        "" => "All Status",
        "PENDING" => "Pending",
        "SM_PROCESS" => "Goldsmith Process",
        "FOR_BILLING" => "For Billing",
        "BILLING_DONE" => "Billing Done",
        "FOR_BRANCH_RELEASE" => "For Branch Release",
        "COMPLETED" => "Completed",
        "CANCELLED" => "Cancelled"
    ];
}

function jobsBackJobStatusFilterWhere($filter) {
    $filter = strtoupper(trim((string)$filter));

    switch ($filter) {
        case "PENDING":
            return " AND status = 'FOR_GOLDSMITH'";
        case "SM_PROCESS":
            return " AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','WAITING_FINAL_PAYMENT')";
        case "FOR_BILLING":
            return " AND status = 'FOR_BILLING'";
        case "BILLING_DONE":
            return " AND billing_date IS NOT NULL";
        case "FOR_BRANCH_RELEASE":
            return " AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')";
        case "COMPLETED":
            return " AND status = 'COMPLETED'";
        case "CANCELLED":
            return " AND status = 'CANCELLED'";
        default:
            return "";
    }
}

function jobsModeUrl($mode, $isBackJob, $extra = "", $isQuotation = false) {
    $params = ["mode" => $mode];
    if ($isQuotation) $params["ticket_type"] = "quotation";
    elseif ($isBackJob) $params["ticket_type"] = "backjob";
    $url = "jobs_ticketing.php?" . http_build_query($params);
    if ($extra !== "") $url .= "&" . ltrim($extra, "&");
    return $url;
}

function jobsRedirect($mode, $isBackJob, $extra = "", $isQuotation = false) {
    header("Location: " . jobsModeUrl($mode, $isBackJob, $extra, $isQuotation));
    exit;
}

function jobsFlash($type, $message) {
    $_SESSION["jobs_" . $type] = $message;
}

function jobsAlreadyBillingCheckedMessage($job) {
    $by = trim((string)($job["billing_checked_by"] ?? ""));
    $ts = strtotime((string)($job["billing_date"] ?? ""));
    return "Already approved" . ($by !== "" ? " by " . $by : "") . ($ts ? " on " . date("M d, Y g:i A", $ts) : "") . ". No action needed.";
}

function getJobsFlash($type) {
    $key = "jobs_" . $type;
    if (!empty($_SESSION[$key])) {
        $message = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $message;
    }
    return "";
}

function jobsCount($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function jobsCountPrepared($conn, $sql, $types = "", ...$params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return 0;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row["total"] ?? 0);
}

function jobsRows($conn, $sql) {
    $rows = [];
    $result = mysqli_query($conn, $sql);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function jobsRowsPrepared($conn, $sql, $types = "", ...$params) {
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return $rows;
    if ($types !== "") mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function getJobTicket($conn, $id) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM job_tickets WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result ? mysqli_fetch_assoc($result) : null;
}

function jobsUpload($fieldName) {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        return ["", ""];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        "Job attachment"
    );

    if (!$fileInfo) return ["", ""];

    $uploadDir = __DIR__ . "/uploads/jobs";
    ordesk_ensure_upload_dir($uploadDir);

    $safeName = "JOB-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $safeName;

    if (move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        return ["uploads/jobs/" . $safeName, $fileInfo["original_name"]];
    }

    throw new Exception("Failed to save job attachment.");
}

function jobsPaymentProofUpload($fieldName) {
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]["name"])) {
        return ["", ""];
    }

    $fileInfo = ordesk_validate_uploaded_file(
        $_FILES[$fieldName]["tmp_name"],
        $_FILES[$fieldName]["name"],
        $_FILES[$fieldName]["size"],
        $_FILES[$fieldName]["error"],
        "Payment proof"
    );

    if (!$fileInfo) return ["", ""];

    $uploadDir = __DIR__ . "/uploads/jobs/payments";
    ordesk_ensure_upload_dir($uploadDir);

    $safeName = "PAY-" . date("YmdHis") . "-" . bin2hex(random_bytes(4)) . "." . $fileInfo["extension"];
    $targetPath = $uploadDir . "/" . $safeName;

    if (move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
        return ["uploads/jobs/payments/" . $safeName, $fileInfo["original_name"]];
    }

    throw new Exception("Failed to save payment proof.");
}

function jobsDate($value) {
    if (!$value) return "-";
    $ts = strtotime($value);
    return $ts ? date("M d, Y, h:i A", $ts) : $value;
}

function jobsDisplayStatus($status) {
    $status = strtoupper((string)$status);
    $labels = [
        "PENDING" => "Pending",
        "FOR_GOLDSMITH" => "For Goldsmith Processing",
        "SM_RECEIVED" => "Legacy SM Received",
        "JOBS_RECEIVED" => "SM Received",
        "IN_GOLDSMITH_PROCESS" => "Goldsmith Process",
        "IN_PROGRESS" => "Goldsmith Process",
        "RELEASED_TO_BRANCH" => "Forwarded from SM",
        "FOR_BILLING" => "For Billing",
        "FOR_BRANCH_RELEASE" => "For Branch Release",
        "FOR_BRANCH_RECEIVE" => "For Branch Release (Legacy)",
        "BRANCH_RECEIVED" => "Released to Client (Legacy)",
        "FOR_FINAL_SM_CHECK" => "Legacy Final Check (Historical)",
        "FOR_VERIFICATION" => "For Billing Verification",
        "COMPLETED" => "Completed",
        "PENDING_FINAL" => "Pending Final",
        "REJECTED" => "Rejected",
        "CANCELLED" => "Cancelled",
        "BILLING_DONE" => "Billing Done",
        "FOR_AUDIT" => "Legacy Audit Queue",
        "AUDIT_DONE" => "Legacy Audit Complete",
        "QTN_DRAFT" => "Draft",
        "QTN_SENT_TO_SM" => "Quotation Review",
        "QTN_APPROVED" => "Ready to Convert",
        "QTN_CLIENT_APPROVED" => "Ready to Convert",
        "QTN_CLIENT_DECLINED" => "Client Declined",
        "QTN_CATEGORY_CORRECTION" => "Correction Required",
        "QTN_DECLINED" => "Quotation Declined",
        "QTN_CONVERTED" => "Converted to Job",
        "WAITING_FINAL_PAYMENT" => "Waiting for Final Payment",
        "READY_FOR_SM_RELEASE" => "Legacy Ready for SM Release"
    ];

    return $labels[$status] ?? ucwords(strtolower(str_replace("_", " ", $status)));
}

function jobsQuotationCancelReasonLabel($reason) {
    $reason = strtoupper(trim((string)$reason));
    $labels = [
        "CLIENT_CANCELLED" => "Client Cancelled",
        "PRICE_NOT_ACCEPTED" => "Price Not Accepted",
        "NO_RESPONSE" => "Client Not Responding",
        "DUPLICATE" => "Duplicate Quotation",
        "OTHER" => "Other"
    ];
    return $labels[$reason] ?? ($reason !== "" ? ucwords(strtolower(str_replace("_", " ", $reason))) : "-");
}

function jobsQuotationPriceDisplay($price) {
    $amount = max(0, floatval($price));
    return $amount > 0 ? "₱" . number_format($amount, 2) : "Not provided";
}

// PATCH V2 395: Compact list views must not expose long raw actor strings/emails.
// Keep the full audit value in the record/detail page, but show a concise human label in tables.
function jobsCompactActorLabel($value, $fallback = "Pending approval") {
    $value = trim((string)$value);
    if ($value === "" || strtoupper($value) === "PENDING / -" || $value === "-") return $fallback;

    // Common stored forms: "Stock Control 4 (stock4@example.com)" or "Name <email@example.com>".
    $value = preg_replace('/\s*<[^>]*@[^>]*>\s*$/', '', $value);
    $value = preg_replace('/\s*\([^()]*@[^()]*\)\s*$/', '', $value);
    $value = trim((string)$value);

    // If the field is only an email, use the mailbox name instead of showing the full address.
    if ($value !== "" && filter_var($value, FILTER_VALIDATE_EMAIL)) {
        $local = strstr($value, '@', true);
        if ($local !== false && $local !== "") $value = $local;
    }

    return $value !== "" ? $value : $fallback;
}

function jobsQuotationApprovalCompactLabel($row) {
    $status = strtoupper(trim((string)($row["status"] ?? "")));
    $raw = trim((string)($row["quotation_approved_by"] ?? ""));
    $actor = jobsCompactActorLabel($raw, "");

    if ($actor !== "") return "By " . $actor;
    if (in_array($status, ["QTN_SENT_TO_SM", "QTN_DRAFT"], true)) return "Pending approval";
    if ($status === "QTN_CATEGORY_CORRECTION") return "Returned for correction";
    if (in_array($status, ["QTN_DECLINED", "QTN_CLIENT_DECLINED", "CANCELLED"], true)) return "No approval";
    return "Approval recorded";
}

function jobsBranchDisplayStatus($status, $isQuotation = false) {
    $status = strtoupper(trim((string)$status));
    if ($isQuotation) {
        if ($status === "QTN_DRAFT") return "Draft";
        if ($status === "QTN_SENT_TO_SM") return "Quotation Review";
        if (in_array($status, ["FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS"], true)) return "Goldsmith Processing";
        if (in_array($status, ["FOR_BILLING", "FOR_VERIFICATION"], true)) return "Billing Review";
        if (in_array($status, ["QTN_APPROVED", "QTN_CLIENT_APPROVED"], true)) return "Ready to Convert";
        if ($status === "QTN_CATEGORY_CORRECTION") return "Correction Required";
        if ($status === "QTN_DECLINED") return "Quotation Declined";
        if ($status === "QTN_CLIENT_DECLINED") return "Client Declined";
        if ($status === "QTN_CONVERTED") return "Converted to Job";
        if ($status === "CANCELLED") return "Cancelled";
    } else {
        if (in_array($status, ["PENDING", "FOR_GOLDSMITH"], true)) return "Waiting for Goldsmith";
        if (in_array($status, ["SM_RECEIVED", "JOBS_RECEIVED"], true)) return "Goldsmith Queue";
        if (in_array($status, ["IN_GOLDSMITH_PROCESS", "IN_PROGRESS"], true)) return "Goldsmith Processing";
        if ($status === "RELEASED_TO_BRANCH") return "Forwarded from Goldsmith";
        if ($status === "FOR_BILLING") return "For Billing";
        if ($status === "FOR_VERIFICATION") return "Billing Verification";
        if ($status === "WAITING_FINAL_PAYMENT") return "Waiting for Final Payment";
        if ($status === "BILLING_DONE") return "Billing Done";
        if ($status === "FOR_BRANCH_RELEASE") return "For Client Release";
        if ($status === "FOR_BRANCH_RECEIVE") return "For Branch Receive";
        if ($status === "BRANCH_RECEIVED") return "Branch Received";
        if ($status === "COMPLETED") return "Completed";
    }
    if (in_array($status, ["CANCELLED", "REJECTED"], true)) return "Needs Attention";
    return jobsDisplayStatus($status);
}

function jobsBranchStatusClass($status, $isQuotation = false) {
    $label = jobsBranchDisplayStatus($status, $isQuotation);
    if (in_array($label, ["Completed", "Converted to Job", "For Client Release", "Branch Received"], true)) return "green";
    if (in_array($label, ["Needs Attention", "Closed", "Cancelled", "Quotation Declined", "Client Declined"], true)) return "red";
    if (in_array($label, ["Ready to Convert", "Waiting for Final Payment", "Correction Required"], true)) return "orange";
    return "blue";
}

// PATCH V2 394: branch users should see the department/workspace currently responsible for the job,
// not only the original Goldsmith assignment. This prevents a forwarded job from looking like it is
// still being worked by Stock Control after it has already moved to Billing or Branch release.
function jobsBranchCurrentHandler($row, $isQuotation = false) {
    $status = strtoupper(trim((string)($row["status"] ?? "")));
    if ($isQuotation) {
        if (in_array($status, ["QTN_SENT_TO_SM", "QTN_APPROVED"], true)) return "Stock Control";
        if ($status === "QTN_CATEGORY_CORRECTION") return "Branch";
        if ($status === "QTN_CLIENT_APPROVED") return "Branch";
        if (in_array($status, ["QTN_CONVERTED", "QTN_DECLINED", "QTN_CLIENT_DECLINED", "CANCELLED"], true)) return "Closed";
    }

    if (in_array($status, ["FOR_BILLING", "FOR_VERIFICATION", "WAITING_FINAL_PAYMENT", "BILLING_DONE"], true)) return "Billing";
    if (in_array($status, ["FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE", "BRANCH_RECEIVED"], true)) return "Branch";
    if ($status === "COMPLETED") return "Completed";
    if (in_array($status, ["CANCELLED", "REJECTED"], true)) return "Needs Attention";

    $goldsmith = jobsGoldsmithProcessorLabel(($row["process_goldsmith"] ?? "") ?: ($row["goldsmith"] ?? ""));
    if ($goldsmith !== "") return $goldsmith;
    return "Goldsmith";
}

function jobsStatusClass($status) {
    $status = strtoupper((string)$status);
    if (in_array($status, ["COMPLETED", "BILLING_DONE", "QTN_CLIENT_APPROVED", "QTN_CONVERTED"], true)) return "green";
    if (in_array($status, ["PENDING", "FOR_GOLDSMITH", "SM_RECEIVED", "JOBS_RECEIVED", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS", "RELEASED_TO_BRANCH", "FOR_BILLING", "FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE", "BRANCH_RECEIVED", "FOR_VERIFICATION", "QTN_SENT_TO_SM", "QTN_APPROVED", "WAITING_FINAL_PAYMENT", "READY_FOR_SM_RELEASE"], true)) return "blue";
    if (in_array($status, ["PENDING_FINAL", "QTN_DRAFT", "QTN_CATEGORY_CORRECTION"], true)) return "orange";
    if (in_array($status, ["REJECTED", "CANCELLED", "QTN_DECLINED", "QTN_CLIENT_DECLINED"], true)) return "red";
    return "gray";
}

function jobsNormalizePaymentStatus($status) {
    $status = strtoupper(trim((string)$status));
    $map = [
        "FULL PAID" => "FULLY PAID",
        "FULLPAID" => "FULLY PAID",
        "PAID" => "FULLY PAID",
        "PARTIAL" => "PARTIAL PAYMENT",
        "PARTIAL PAID" => "PARTIAL PAYMENT",
        "NO CHARGE" => "NO CHARGE / WARRANTY",
        "WARRANTY" => "NO CHARGE / WARRANTY",
        "FREE" => "NO CHARGE / WARRANTY",
        "FOR VERIF" => "FOR VERIFICATION"
    ];
    return $map[$status] ?? $status;
}

function jobsPaymentStatusLabel($status) {
    $status = jobsNormalizePaymentStatus($status);
    $labels = [
        "PENDING PAYMENT" => "Pending Payment",
        "PARTIAL PAYMENT" => "Partial Payment",
        "FULLY PAID" => "Fully Paid",
        "NO CHARGE / WARRANTY" => "No Charge",
        "FOR COLLECTION" => "For Collection",
        "FOR VERIFICATION" => "For Verification",
        "PAYMENT NEEDS FIX" => "Payment Needs Fix",
        "UNPAID" => "Unpaid",
        "CANCELLED" => "Cancelled"
    ];
    return $labels[$status] ?? ($status !== "" ? ucwords(strtolower(str_replace("_", " ", $status))) : "-");
}


function jobsFormatBillingRemarksForDisplay($remarks) {
    $remarks = (string)$remarks;
    // Patch 153: keep old saved logs readable for users.
    // Older records used "New Paid", which looks like a new payment amount.
    // Display it as "Total Paid" because it is the running paid total after confirmation.
    $remarks = str_replace("Old Paid: PHP", "Previous Paid: PHP", $remarks);
    $remarks = str_replace("New Paid: PHP", "Total Paid: PHP", $remarks);
    return $remarks;
}

function jobsPaymentDropdownOptions($options = []) {
    // PATCH 241: keep one canonical Status of Payment list for Branch Job forms.
    // No Charge is a Branch-submitted request that still requires Billing confirmation.
    return ["PARTIAL PAYMENT", "FULLY PAID", "NO CHARGE / WARRANTY", "CANCELLED"];
}

function jobsPaymentStatusClass($status) {
    $status = jobsNormalizePaymentStatus($status);
    if (in_array($status, ["FULLY PAID", "NO CHARGE / WARRANTY"], true)) return "green";
    if (in_array($status, ["PARTIAL PAYMENT", "FOR COLLECTION", "FOR VERIFICATION"], true)) return "orange";
    if ($status === "PAYMENT NEEDS FIX") return "red";
    if (in_array($status, ["PENDING PAYMENT", "UNPAID"], true)) return "blue";
    if ($status === "CANCELLED") return "red";
    return "gray";
}

function jobsPaymentNeedsFollowup($status) {
    $status = jobsNormalizePaymentStatus($status);
    return in_array($status, ["", "PENDING PAYMENT", "PARTIAL PAYMENT", "FOR COLLECTION", "FOR VERIFICATION", "UNPAID"], true);
}

function jobsIsInitialPartialVerification($job) {
    return jobsPartialPaymentStage($job) === "FIRST_PAYMENT_VERIFICATION";
}

function jobsIsFullyPaidPayment($job) {
    if (!is_array($job) || jobsIsQuotationType($job["ticket_type"] ?? "")) return false;
    if (jobsIsNoChargeBackJob($job)) return false;
    return jobsNormalizePaymentStatus($job["payment_status"] ?? "") === "FULLY PAID";
}

function jobsIsFullyPaidVerificationPending($job) {
    if (!jobsIsFullyPaidPayment($job) || !empty($job["billing_date"] ?? null)) return false;
    $billingStatus = jobsNormalizePaymentStatus($job["billing_status"] ?? "");
    return in_array($billingStatus, ["FOR VERIFICATION", "FOR BILLING", "FOR CHECKING", "NEEDS BILLING CHECK"], true);
}

function jobsFindingFieldLabels() {
    return ["customer_name" => "Customer Name", "contact_no" => "Contact", "lwf_no" => "LWF #", "alliance_no" => "Alliance #", "invoice_no" => "Invoice #", "price" => "Final Amount"];
}

// V2.958 Branch Findings: rows grouped by month (YYYY-MM) so each panel's period picker can sum Monthly/Quarterly/Yearly.
function jobsFindingsData($conn) {
    $labels = jobsFindingFieldLabels();
    $addLabel = function ($rows) use ($labels) {
        foreach ($rows as &$row) $row["label"] = $labels[$row["field"]] ?? $row["field"];
        return $rows;
    };
    $byField = $addLabel(jobsRowsPrepared($conn, "SELECT field, DATE_FORMAT(corrected_at, '%Y-%m') AS month, COUNT(*) AS total FROM job_branch_findings GROUP BY field, month ORDER BY month, field"));
    $recent = $addLabel(jobsRowsPrepared($conn, "SELECT id, job_id, job_no, ticket_type, branch, field, old_value, new_value, billing_reason, corrected_by_email, corrected_at FROM job_branch_findings ORDER BY corrected_at DESC, id DESC LIMIT ?", "i", 200));
    return [
        "by_branch" => jobsRowsPrepared($conn, "SELECT branch, DATE_FORMAT(corrected_at, '%Y-%m') AS month, COUNT(*) AS total FROM job_branch_findings GROUP BY branch, month ORDER BY month, branch"),
        "by_field" => $byField,
        "by_month" => jobsRowsPrepared($conn, "SELECT DATE_FORMAT(corrected_at, '%Y-%m') AS month, COUNT(*) AS total FROM job_branch_findings GROUP BY month ORDER BY month"),
        "recent" => $recent,
        "labels" => $labels,
    ];
}

// V2.958 Branch Findings page.
// shortcut: server-rendered bars + GET period picker; charges_overview.js needs an amount/peso payload with per-period series, so counts would need a new adapter. Upgrade to cov_panel when that adapter exists.
function jobsFindingsPeriod($month, $view) {
    $ts = strtotime($month . "-01");
    if (!$ts) return ["-", "-"];
    if ($view === "yearly") return [date("Y", $ts), date("Y", $ts)];
    if ($view === "quarterly") { $q = "Q" . intval(ceil(date("n", $ts) / 3)); return [date("Y", $ts) . "-" . $q, $q . " " . date("Y", $ts)]; }
    return [date("Y-m", $ts), date("F Y", $ts)];
}

function renderJobsFindingsPanel($p, $title, $sub, $rows, $groupKey) {
    $view = in_array($_GET[$p . "_v"] ?? "", ["monthly", "quarterly", "yearly"], true) ? $_GET[$p . "_v"] : "monthly";
    $scope = in_array($_GET[$p . "_s"] ?? "", ["none", "pick"], true) ? $_GET[$p . "_s"] : "all";
    $picked = array_filter((array)($_GET[$p . "_p"] ?? []), "is_string");
    $periods = [];
    foreach ($rows as &$row) { [$row["pkey"], $row["plabel"]] = jobsFindingsPeriod($row["month"], $view); $periods[$row["pkey"]] = $row["plabel"]; }
    unset($row);
    ksort($periods);
    $totals = [];
    foreach ($rows as $row) {
        [$key, $label] = [$row["pkey"], $row["plabel"]];
        if ($scope === "none" || ($scope === "pick" && !in_array($key, $picked, true))) continue;
        $name = $groupKey === "period" ? $label : ($groupKey === "branch" ? jobsBranchLabel($row["branch"]) : $row["label"]);
        $sort = $groupKey === "period" ? $key : $name;
        $totals[$sort] = ["label" => $name, "total" => ($totals[$sort]["total"] ?? 0) + intval($row["total"])];
    }
    if ($groupKey === "period") ksort($totals); else uasort($totals, fn($a, $b) => $b["total"] <=> $a["total"]);
    $max = max(array_merge([1], array_column($totals, "total")));
    $base = array_merge($_GET, ["mode" => "findings"]);
    $url = fn($over) => "jobs_ticketing.php?" . http_build_query(array_merge($base, $over));
    $own = [$p . "_v" => null, $p . "_s" => null, $p . "_p" => null];
    ?>
    <section class="jf-panel<?php echo $groupKey === "period" ? " jf-wide" : ""; ?>" aria-labelledby="<?php echo h($p); ?>-title">
        <div class="jf-panel-head"><div><h2 id="<?php echo h($p); ?>-title"><?php echo h($title); ?></h2><p><?php echo h($sub); ?></p></div>
            <div class="jf-views" role="group" aria-label="Period view for <?php echo h($title); ?>">
                <?php foreach (["monthly" => "Monthly", "quarterly" => "Quarterly", "yearly" => "Yearly"] as $v => $vl): ?>
                    <a href="<?php echo h($url(array_merge($own, [$p . "_v" => $v]))); ?>" class="<?php echo $v === $view ? "active" : ""; ?>" aria-current="<?php echo $v === $view ? "true" : "false"; ?>"><?php echo h($vl); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <form method="GET" class="jf-picker">
            <?php foreach ($base as $k => $val) { if (array_key_exists($k, $own)) continue; foreach ((array)$val as $one) if (is_string($one)) echo '<input type="hidden" name="' . h($k) . (is_array($val) ? "[]" : "") . '" value="' . h($one) . '">'; } ?>
            <input type="hidden" name="<?php echo h($p); ?>_v" value="<?php echo h($view); ?>"><input type="hidden" name="<?php echo h($p); ?>_s" value="pick">
            <span class="jf-picker-label">Period</span>
            <a href="<?php echo h($url(array_merge($own, [$p . "_v" => $view]))); ?>" class="<?php echo $scope === "all" ? "active" : ""; ?>">All</a>
            <?php foreach ($periods as $key => $label): ?>
                <label><input type="checkbox" name="<?php echo h($p); ?>_p[]" value="<?php echo h($key); ?>" <?php echo $scope === "all" || ($scope === "pick" && in_array($key, $picked, true)) ? "checked" : ""; ?>> <?php echo h($label); ?></label>
            <?php endforeach; ?>
            <a href="<?php echo h($url(array_merge($own, [$p . "_v" => $view, $p . "_s" => "none"]))); ?>">Clear</a>
            <button type="submit" class="btn btn-primary">Apply</button>
        </form>
        <?php if (!$totals): ?>
            <p class="jf-empty" role="status">No findings yet for this period.</p>
        <?php else: ?>
            <div class="jf-bars" role="list">
                <?php foreach ($totals as $t): ?>
                    <div class="jf-col" role="listitem" aria-label="<?php echo h($t["label"] . ": " . $t["total"]); ?>">
                        <span class="jf-val"><?php echo intval($t["total"]); ?></span>
                        <span class="jf-bar" style="height:<?php echo max(4, round($t["total"] / $max * 100)); ?>%"></span>
                        <span class="jf-name" title="<?php echo h($t["label"]); ?>"><?php echo h($t["label"]); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}

function renderJobsFindings($data) {
    ?>
    <style>
    .jf-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin:0 0 14px}.jf-head h2{margin:4px 0 0;font-size:22px;color:#154692}.jf-back{font-size:12px;font-weight:800;color:#1e64c5;text-decoration:none}
    .jf-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:14px}.jf-wide{grid-column:1/-1}
    .jf-panel{background:#fff;border:1px solid #dce6f5;border-radius:16px;padding:16px;min-width:0}.jf-panel-head{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:flex-start}.jf-panel h2{margin:0;font-size:17px;color:#14478f}.jf-panel-head p{margin:4px 0 0;font-size:11px;color:#6d7a90}
    .jf-views{display:inline-flex;gap:3px;padding:2px;border:1px solid #dbe5f2;border-radius:9px;background:#f5f8fc}.jf-views a{padding:6px 10px;border-radius:7px;font-size:11px;font-weight:850;color:#4a6485;text-decoration:none}.jf-views a.active{background:#1767d5;color:#fff}
    .jf-picker{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin:12px 0;font-size:11px;color:#355579}.jf-picker-label{font-weight:900;text-transform:uppercase;font-size:10px}.jf-picker a{font-weight:850;color:#1e64c5}.jf-picker a.active{text-decoration:none;color:#14478f}.jf-picker label{display:inline-flex;gap:4px;align-items:center}.jf-picker .btn{padding:6px 10px;font-size:11px}
    .jf-picker a:focus-visible,.jf-views a:focus-visible,.jf-back:focus-visible{outline:2px solid #6e9de0;outline-offset:2px}
    .jf-bars{height:220px;display:flex;align-items:flex-end;gap:10px;padding:22px 4px 0;overflow-x:auto}.jf-col{flex:1 0 54px;height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;min-width:54px}
    .jf-val{font-size:12px;font-weight:900;color:#173e7b;margin-bottom:8px;text-shadow:0 0 3px #fff,0 0 3px #fff,0 0 3px #fff}
    .jf-bar{position:relative;width:58%;min-height:4px;background:linear-gradient(90deg,#3b78dc,#5b8fe4 55%,#2a5fbf);border-radius:2px 2px 0 0}.jf-bar:before{content:"";position:absolute;left:0;right:-8px;top:-6px;height:6px;background:#8bb2ef;transform:skewX(-50deg);transform-origin:bottom left}.jf-bar:after{content:"";position:absolute;top:-6px;right:-8px;width:8px;bottom:0;background:#1f4f9f;transform:skewY(-37deg);transform-origin:top left}
    .jf-name{margin-top:7px;font-size:10px;font-weight:850;color:#4f6283;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .jf-empty{text-align:center;color:#78869b;font-weight:800;padding:28px 8px;margin:0}
    .jf-table{width:100%;border-collapse:collapse;table-layout:fixed}.jf-table th,.jf-table td{padding:9px 8px;border-bottom:1px solid #edf1f7;font-size:11px;text-align:left;vertical-align:top;overflow-wrap:anywhere}.jf-table th{background:#f3f7fd;color:#31558d;text-transform:uppercase;font-size:10px}.jf-old{color:#a52834;text-decoration:line-through}.jf-new{color:#146e3f;font-weight:800}
    @media(max-width:900px){.jf-grid{grid-template-columns:1fr}.jf-table thead{display:none}.jf-table,.jf-table tbody,.jf-table tr,.jf-table td{display:block;width:100%}.jf-table tr{border:1px solid #e2e9f4;border-radius:12px;padding:8px;margin-bottom:9px}.jf-table td{border:0;padding:4px 6px}.jf-table td:before{content:attr(data-label);display:block;font-size:9px;text-transform:uppercase;color:#8190a4;font-weight:900}}
    @media(prefers-reduced-motion:reduce){.jf-panel *{transition:none}}
    </style>
    <div class="jf-head">
        <div><a class="jf-back" href="jobs_ticketing.php?mode=billing">&larr; Back to Jobs Billing</a><h2>Branch Findings</h2></div>
    </div>
    <div class="jf-grid">
        <?php renderJobsFindingsPanel("fb", "Findings by Branch", "Corrections sent back by Billing, per branch.", $data["by_branch"], "branch"); ?>
        <?php renderJobsFindingsPanel("ff", "Most Mistyped Fields", "Which details branches got wrong most often.", $data["by_field"], "field"); ?>
        <?php renderJobsFindingsPanel("ft", "Trend", "Findings over time.", $data["by_month"], "period"); ?>
    </div>
    <section class="jf-panel" aria-labelledby="jf-recent-title">
        <div class="jf-panel-head"><div><h2 id="jf-recent-title">Recent Findings</h2><p>Latest 200 corrections.</p></div></div>
        <?php if (!$data["recent"]): ?>
            <p class="jf-empty" role="status">No findings yet for this period.</p>
        <?php else: ?>
            <table class="jf-table">
                <thead><tr><th>Job #</th><th>Branch</th><th>Field</th><th>Old &rarr; New</th><th>Billing reason</th><th>By</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($data["recent"] as $r): ?>
                    <tr>
                        <td data-label="Job #"><a href="jobs_ticketing.php?mode=billing&amp;job_id=<?php echo intval($r["job_id"]); ?>"><?php echo h($r["job_no"] ?: "-"); ?></a></td>
                        <td data-label="Branch"><?php echo h(jobsBranchLabel($r["branch"] ?? "") ?: "-"); ?></td>
                        <td data-label="Field"><?php echo h($r["label"]); ?></td>
                        <td data-label="Old &rarr; New"><span class="jf-old"><?php echo h(($r["old_value"] ?? "") !== "" ? $r["old_value"] : "(blank)"); ?></span> &rarr; <span class="jf-new"><?php echo h(($r["new_value"] ?? "") !== "" ? $r["new_value"] : "(blank)"); ?></span></td>
                        <td data-label="Billing reason"><?php echo h(trim((string)($r["billing_reason"] ?? "")) ?: "-"); ?></td>
                        <td data-label="By"><?php echo h($r["corrected_by_email"] ?? "-"); ?></td>
                        <td data-label="Date"><?php echo h(!empty($r["corrected_at"]) ? date("M j, Y g:i A", strtotime($r["corrected_at"])) : "-"); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
    <?php
}

function jobsIsFullPaymentFixRequired($job) {
    if (!jobsIsFullyPaidPayment($job) || !empty($job["billing_date"] ?? null)) return false;
    if (strtoupper(trim((string)($job["status"] ?? ""))) === "CANCELLED") return false;
    return jobsNormalizePaymentStatus($job["billing_status"] ?? "") === "PAYMENT NEEDS FIX";
}

function jobsGoldsmithWorkCompleted($job) {
    if (!is_array($job)) return false;
    return !empty($job["goldsmith_completion_date"] ?? null)
        || strtoupper(trim((string)($job["jobs_status_goldsmith"] ?? ""))) === "COMPLETED";
}

function jobsPartialPaymentStage($job) {
    return is_array($job) ? strtoupper(trim((string)($job["partial_payment_stage"] ?? ""))) : "";
}

function jobsIsRegularPartialPaymentFlow($job) {
    // PATCH 207: every payable ticket follows one Partial Payment workflow.
    // Raw quotation records stay estimate-only; after conversion, the created JOB
    // follows the same flow as a normal Job and a BackJob.
    if (!is_array($job)) return false;
    if (jobsIsQuotationType($job["ticket_type"] ?? "")) return false;
    return jobsPartialPaymentStage($job) !== "";
}

function jobsPaymentRequiredLabel($status) {
    return jobsNormalizePaymentStatus($status) === "NO CHARGE / WARRANTY" ? "No Charge" : "Yes";
}

function jobsNoChargeReasonOptions() {
    return [
        "COMPLIMENTARY_SERVICE" => "Complimentary Service",
        "WARRANTY_AFTER_SALES" => "Warranty / After-Sales",
        "MANAGEMENT_APPROVED" => "Management Approved",
        "OTHER" => "Other"
    ];
}

function jobsNoChargeReasonLabel($value) {
    $options = jobsNoChargeReasonOptions();
    $value = strtoupper(trim((string)$value));
    return $options[$value] ?? ($value !== "" ? ucwords(strtolower(str_replace("_", " ", $value))) : "-");
}

function jobsIsNoChargePayment($job) {
    if (!is_array($job) || jobsIsQuotationType($job["ticket_type"] ?? "") || jobsIsNoChargeBackJob($job)) return false;
    return jobsNormalizePaymentStatus($job["payment_status"] ?? "") === "NO CHARGE / WARRANTY";
}

function jobsIsNoChargeVerificationPending($job) {
    if (!jobsIsNoChargePayment($job) || !empty($job["billing_date"] ?? null)) return false;
    $billingStatus = jobsNormalizePaymentStatus($job["billing_status"] ?? "");
    return in_array($billingStatus, ["FOR VERIFICATION", "FOR BILLING", "FOR CHECKING", "NEEDS BILLING CHECK"], true);
}

function jobsIsNoChargeFixRequired($job) {
    if (!jobsIsNoChargePayment($job) || !empty($job["billing_date"] ?? null)) return false;
    if (strtoupper(trim((string)($job["status"] ?? ""))) === "CANCELLED") return false;
    return jobsNormalizePaymentStatus($job["billing_status"] ?? "") === "PAYMENT NEEDS FIX";
}

function jobsNormalizeBackJobChargeType($value) {
    $value = strtoupper(trim((string)$value));
    if (in_array($value, ["WITH_CHARGE", "WITH CHARGE", "CHARGE", "BILLABLE", "YES"], true)) return "WITH_CHARGE";
    if (in_array($value, ["WITHOUT_CHARGE", "WITHOUT CHARGE", "NO_CHARGE", "NO CHARGE", "WARRANTY", "NO"], true)) return "WITHOUT_CHARGE";
    return "";
}

function jobsBackJobChargeLabel($value) {
    return jobsNormalizeBackJobChargeType($value) === "WITHOUT_CHARGE" ? "Without Charge" : "With Charge";
}

function jobsBackJobNoChargeReasonOptions() {
    return [
        "WARRANTY_BACKJOB" => "Warranty / BackJob",
        "WORK_CORRECTION" => "Work Correction",
        "COMPANY_RESPONSIBILITY" => "Company Responsibility",
        "MANAGEMENT_APPROVED" => "Management Approved",
        "OTHER" => "Other"
    ];
}

function jobsBackJobNoChargeReasonLabel($value) {
    $options = jobsBackJobNoChargeReasonOptions();
    $value = strtoupper(trim((string)$value));
    return $options[$value] ?? ($value !== "" ? ucwords(strtolower(str_replace("_", " ", $value))) : "-");
}

function jobsIsNoChargeBackJob($job) {
    if (!is_array($job) || !jobsIsBackJobType($job["ticket_type"] ?? "")) return false;
    $chargeType = jobsNormalizeBackJobChargeType($job["backjob_charge_type"] ?? "");
    $paymentStatus = jobsNormalizePaymentStatus($job["payment_status"] ?? "");
    return $chargeType === "WITHOUT_CHARGE" || $paymentStatus === "NO CHARGE / WARRANTY";
}

function jobsCalculateBalance($finalAmount, $paidAmount) {
    $finalAmount = max(0, floatval($finalAmount));
    $paidAmount = max(0, floatval($paidAmount));
    return max(0, round($finalAmount - $paidAmount, 2));
}

function jobsAutoPaymentStatus($selectedStatus, $paymentRequired, $finalAmount, $paidAmount, $allowedStatuses) {
    $paymentRequired = strtoupper(trim((string)$paymentRequired));
    $selectedStatus = jobsNormalizePaymentStatus($selectedStatus);
    if ($paymentRequired === "NO" || $paymentRequired === "NO_CHARGE" || $paymentRequired === "WARRANTY") {
        return "NO CHARGE / WARRANTY";
    }
    if ($selectedStatus !== "" && in_array($selectedStatus, $allowedStatuses, true)) {
        return $selectedStatus;
    }

    $finalAmount = max(0, floatval($finalAmount));
    $paidAmount = max(0, floatval($paidAmount));
    $balance = jobsCalculateBalance($finalAmount, $paidAmount);
    if ($finalAmount <= 0 && $paidAmount <= 0) return "FOR VERIFICATION";
    if ($balance <= 0 && $finalAmount > 0) return "FULLY PAID";
    if ($paidAmount > 0 && $balance > 0) return "PARTIAL PAYMENT";
    return "PENDING PAYMENT";
}

function jobsPaymentUpdateStatusLabel($status) {
    $status = strtoupper(trim((string)$status));
    $labels = [
        "PENDING" => "For Billing Confirmation",
        "APPROVED" => "Confirmed by Billing",
        "REJECTED" => "Returned to Branch"
    ];
    return $labels[$status] ?? ($status !== "" ? ucwords(strtolower(str_replace("_", " ", $status))) : "-");
}

function jobsPaymentUpdateStatusClass($status) {
    $status = strtoupper(trim((string)$status));
    if ($status === "APPROVED") return "green";
    if ($status === "REJECTED") return "red";
    return "orange";
}

function jobsPaymentMethodOptions() {
    return ["Cash", "Card", "Bank Transfer", "GCash", "Check", "Other"];
}

function jobsPartialPaymentMethodOptions() {
    return ["Cash", "Card", "Bank Transfer", "GCash", "Maya", "Check", "Other"];
}

function jobsPaymentMethodNeedsTransactionRef($method) {
    return in_array(trim((string)$method), ["Card", "Bank Transfer", "GCash", "Maya"], true);
}

function jobsPaymentUpdateRows($conn, $jobId) {
    return jobsRowsPrepared($conn, "SELECT * FROM job_payment_updates WHERE job_id = ? ORDER BY reported_at DESC, id DESC", "i", intval($jobId));
}

function jobsPendingPaymentUpdates($conn, $jobId) {
    return jobsRowsPrepared($conn, "SELECT * FROM job_payment_updates WHERE job_id = ? AND status = 'PENDING' ORDER BY reported_at ASC, id ASC", "i", intval($jobId));
}

function jobsPendingPaymentUpdateCount($conn, $jobId) {
    return jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_payment_updates WHERE job_id = ? AND status = 'PENDING'", "i", intval($jobId));
}

function jobsPaymentUpdatesQueue($conn, $isBackJob) {
    $typeWhere = jobsTypeWhere($isBackJob, "j", false);
    return jobsRows($conn, "SELECT p.*, j.customer_name, j.contact_no, j.price, j.initial_payment, j.balance, j.payment_status, j.billing_status, j.status AS job_status, j.source_quotation_no
        FROM job_payment_updates p
        JOIN job_tickets j ON j.id = p.job_id
        WHERE p.status = 'PENDING' AND $typeWhere
        ORDER BY p.reported_at ASC, p.id ASC");
}

function jobsPendingSecondPaymentCount($conn, $isBackJob = false) {
    if (!jobsTableExists($conn, "job_payment_updates")) return 0;
    $typeWhere = jobsTypeWhere($isBackJob, "j", false);
    return jobsCount($conn, "SELECT COUNT(DISTINCT p.job_id) AS total
        FROM job_payment_updates p
        JOIN job_tickets j ON j.id = p.job_id
        WHERE p.status = 'PENDING' AND $typeWhere");
}

function jobsBranchPaymentActionCount($conn, $branch, $isBackJob = false) {
    $branch = strtoupper(trim((string)$branch));
    if ($branch === "") return 0;
    $typeWhere = jobsTypeWhere($isBackJob, "j", false);
    $convertedQuotationWhere = jobsConvertedQuotationSql("j");
    $pendingExclusion = "";
    if (jobsTableExists($conn, "job_payment_updates")) {
        $pendingExclusion = " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pu WHERE pu.job_id = j.id AND pu.status = 'PENDING')";
    }

    return jobsCountPrepared($conn, "SELECT COUNT(*) AS total
        FROM job_tickets j
        WHERE j.request_branch = ?
          AND $typeWhere
          AND (($convertedQuotationWhere AND COALESCE(j.status,'') IN ('RELEASED_TO_BRANCH','FOR_BRANCH_RECEIVE','BRANCH_RECEIVED')) OR COALESCE(j.partial_payment_stage,'') = 'WAITING_FINAL_PAYMENT')
          AND COALESCE(j.balance,0) > 0
          AND COALESCE(j.payment_status,'') IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL')
          $pendingExclusion", "s", $branch);
}

function jobsBranchFullPaymentFixCount($conn, $branch, $isBackJob = false) {
    $branch = strtoupper(trim((string)$branch));
    if ($branch === "") return 0;
    $typeWhere = jobsTypeWhere($isBackJob, "j", false);
    return jobsCountPrepared($conn, "SELECT COUNT(*) AS total
        FROM job_tickets j
        WHERE j.request_branch = ?
          AND $typeWhere
          AND UPPER(COALESCE(j.payment_status,'')) IN ('FULLY PAID','PAID')
          AND UPPER(COALESCE(j.billing_status,'')) = 'PAYMENT NEEDS FIX'
          AND UPPER(COALESCE(j.status,'')) <> 'CANCELLED'
          AND j.billing_date IS NULL", "s", $branch);
}

// PATCH V2 319: return the exact Branch record Billing sent back for Fully Paid correction.
// The old banner linked only to My Jobs, so clicking it could reload the same page
// without selecting/opening the record that actually needs correction.
function jobsBranchFirstFullPaymentFix($conn, $branch, $isBackJob = false) {
    $branch = strtoupper(trim((string)$branch));
    if ($branch === "") return null;
    $typeWhere = jobsTypeWhere($isBackJob, "j", false);
    $rows = jobsRowsPrepared($conn, "SELECT j.*
        FROM job_tickets j
        WHERE j.request_branch = ?
          AND $typeWhere
          AND UPPER(COALESCE(j.payment_status,'')) IN ('FULLY PAID','PAID')
          AND UPPER(COALESCE(j.billing_status,'')) = 'PAYMENT NEEDS FIX'
          AND UPPER(COALESCE(j.status,'')) <> 'CANCELLED'
          AND j.billing_date IS NULL
        ORDER BY j.updated_at DESC, j.id DESC
        LIMIT 1", "s", $branch);
    return $rows[0] ?? null;
}

function jobsFullPaymentCorrectionUrl($job, $isBackJob = false) {
    if (!is_array($job) || intval($job["id"] ?? 0) <= 0) return jobsModeUrl("my_jobs", $isBackJob);
    return jobsModeUrl("my_jobs", $isBackJob, "job_id=" . intval($job["id"]) . "&focus=payment_correction") . "#full-payment-fix";
}

function jobsBranchNoChargeFixCount($conn, $branch, $isBackJob = false) {
    $branch = strtoupper(trim((string)$branch));
    if ($branch === "") return 0;
    $typeWhere = jobsTypeWhere($isBackJob, "j", false);
    return jobsCountPrepared($conn, "SELECT COUNT(*) AS total
        FROM job_tickets j
        WHERE j.request_branch = ?
          AND $typeWhere
          AND UPPER(COALESCE(j.payment_status,'')) IN ('NO CHARGE / WARRANTY','NO CHARGE','WARRANTY')
          AND UPPER(COALESCE(j.billing_status,'')) = 'PAYMENT NEEDS FIX'
          AND UPPER(COALESCE(j.status,'')) <> 'CANCELLED'
          AND j.billing_date IS NULL", "s", $branch);
}

function jobsBranchReceiveActionCount($conn, $branch, $isBackJob = false) {
    $branch = strtoupper(trim((string)$branch));
    if ($branch === "") return 0;
    $typeWhere = jobsTypeWhere($isBackJob, "j", false);
    $pendingExclusion = "";
    if (jobsTableExists($conn, "job_payment_updates")) {
        $pendingExclusion = " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pu WHERE pu.job_id = j.id AND pu.status = 'PENDING')";
    }

    return jobsCountPrepared($conn, "SELECT COUNT(*) AS total
        FROM job_tickets j
        WHERE j.request_branch = ?
          AND $typeWhere
          AND COALESCE(j.status,'') IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')
          AND j.billing_date IS NOT NULL
          AND (
                COALESCE(j.balance,0) <= 0
                OR UPPER(COALESCE(j.payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY')
              )
          $pendingExclusion", "s", $branch);
}

function jobsCanonicalServiceName($service) {
    $service = trim((string)$service);
    if (strcasecmp($service, "Clasp Attachment / Replacement") === 0) return "Lock Attachment";
    return $service;
}

function jobsCanonicalServiceText($text) {
    return str_ireplace("Clasp Attachment / Replacement", "Lock Attachment", (string)$text);
}

function jobsParseServiceLines($rawServices, $allowedServices) {
    $clean = [];
    $invalid = [];

    if (!is_array($rawServices)) {
        $rawServices = [];
    }

    foreach ($rawServices as $service) {
        $service = jobsCanonicalServiceName($service);
        if ($service === "") {
            continue;
        }
        if (!in_array($service, $allowedServices, true)) {
            $invalid[] = $service;
            continue;
        }
        $clean[] = $service;
    }

    return [$clean, $invalid];
}

function jobsParseItemServiceRows($rawCategories, $rawServices, $allowedCategories, $allowedServices, $fallbackCategory = "") {
    $rows = [];
    $invalidCategories = [];
    $invalidServices = [];

    if (!is_array($rawCategories)) $rawCategories = [];
    if (!is_array($rawServices)) $rawServices = [];

    $fallbackCategory = strtoupper(trim((string)$fallbackCategory));
    $total = max(count($rawCategories), count($rawServices));

    for ($i = 0; $i < $total; $i++) {
        $category = strtoupper(trim((string)($rawCategories[$i] ?? "")));
        $rawItemServices = $rawServices[$i] ?? [];

        // Backward compatibility: old forms submitted one flat service string per item.
        if (!is_array($rawItemServices)) {
            $rawItemServices = [$rawItemServices];
        }

        $cleanServices = [];
        foreach ($rawItemServices as $rawService) {
            $service = jobsCanonicalServiceName($rawService);
            if ($service === "") continue;
            if (!in_array($service, $allowedServices, true)) {
                $invalidServices[] = "Item " . ($i + 1) . ": " . $service;
                continue;
            }
            if (!in_array($service, $cleanServices, true)) {
                $cleanServices[] = $service;
            }
        }

        if ($category === "" && empty($cleanServices)) {
            continue;
        }

        if ($category === "" && $fallbackCategory !== "") {
            $category = $fallbackCategory;
        }

        if ($category === "" || !in_array($category, $allowedCategories, true)) {
            $invalidCategories[] = $category === "" ? "Item " . ($i + 1) : $category;
            continue;
        }

        if (empty($cleanServices)) {
            $invalidServices[] = "Item " . ($i + 1);
            continue;
        }

        $rows[] = [
            "item_no" => $i + 1,
            "category" => $category,
            "services" => $cleanServices,
        ];
    }

    return [$rows, $invalidCategories, $invalidServices];
}

function jobsFlattenItemServices($rows) {
    $services = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $rowServices = $row["services"] ?? ($row["service"] ?? []);
        if (!is_array($rowServices)) $rowServices = [$rowServices];
        foreach ($rowServices as $service) {
            $service = jobsCanonicalServiceName($service);
            if ($service !== "") $services[] = $service;
        }
    }
    return $services;
}

function jobsItemCategorySummary($rows, $fallbackCategory = "") {
    $counts = [];
    $order = [];

    foreach ($rows as $row) {
        $category = strtoupper(trim((string)(is_array($row) ? ($row["category"] ?? "") : $row)));
        if ($category === "") continue;
        if (!isset($counts[$category])) {
            $counts[$category] = 0;
            $order[] = $category;
        }
        $counts[$category]++;
    }

    if (empty($order)) return strtoupper(trim((string)$fallbackCategory));
    if (count($order) === 1) return $order[0];

    $parts = [];
    foreach ($order as $category) {
        $parts[] = $category . " (" . $counts[$category] . ")";
    }
    return implode(", ", $parts);
}

function jobsServiceSummary($services) {
    $counts = [];
    $order = [];

    foreach ($services as $service) {
        if (is_array($service)) {
            $service = $service["service"] ?? "";
        }
        $service = jobsCanonicalServiceName($service);
        if ($service === "") continue;
        if (!isset($counts[$service])) {
            $counts[$service] = 0;
            $order[] = $service;
        }
        $counts[$service]++;
    }

    $parts = [];
    foreach ($order as $service) {
        $parts[] = $service . " (" . $counts[$service] . ")";
    }

    return implode(", ", $parts);
}

function jobsServiceBreakdown($items) {
    $lines = [];
    foreach (array_values($items) as $index => $item) {
        if (is_array($item)) {
            $itemNo = intval($item["item_no"] ?? 0) ?: ($index + 1);
            $category = strtoupper(trim((string)($item["category"] ?? "")));
            $services = $item["services"] ?? ($item["service"] ?? []);
            if (!is_array($services)) $services = [$services];
            $services = array_values(array_filter(array_map(function ($service) {
                return jobsCanonicalServiceName($service);
            }, $services), function ($service) {
                return $service !== "";
            }));
            $lines[] = "Item " . $itemNo . " - " . ($category ?: "-") . " - " . (!empty($services) ? implode(" | ", $services) : "-");
        } else {
            $lines[] = "Item " . ($index + 1) . " - " . jobsCanonicalServiceName($item);
        }
    }
    return implode("\n", $lines);
}

function jobsStoredItemRows($breakdown, $fallbackCategory = "") {
    $rows = [];
    $lines = preg_split('/\r\n|\r|\n/', trim((string)$breakdown));
    foreach ($lines as $line) {
        $line = trim((string)$line);
        if ($line === "") continue;
        if (preg_match('/^Item\s+(\d+)\s*-\s*(.*?)\s*-\s*(.*)$/i', $line, $m)) {
            $rows[] = [
                "item_no" => intval($m[1]),
                "category" => strtoupper(trim((string)$m[2])),
                "services_text" => trim((string)$m[3])
            ];
        }
    }
    if (!$rows) {
        $rows[] = [
            "item_no" => 1,
            "category" => strtoupper(trim((string)$fallbackCategory)),
            "services_text" => ""
        ];
    }
    return $rows;
}

function jobsReplaceStoredItemCategories($breakdown, $categories, $fallbackCategory = "") {
    $rows = jobsStoredItemRows($breakdown, $fallbackCategory);
    $lines = [];
    foreach ($rows as $index => $row) {
        $category = strtoupper(trim((string)($categories[$index] ?? $row["category"] ?? "")));
        $servicesText = trim((string)($row["services_text"] ?? ""));
        if ($servicesText !== "") {
            $lines[] = "Item " . intval($row["item_no"] ?: ($index + 1)) . " - " . $category . " - " . $servicesText;
        }
    }
    return $lines ? implode("\n", $lines) : (string)$breakdown;
}

function createJobsTables($conn) {
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS job_tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_no VARCHAR(70) NOT NULL UNIQUE,
            request_branch VARCHAR(30) NOT NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            staff_name VARCHAR(160) NULL,
            concern_type VARCHAR(160) NULL,
            source VARCHAR(160) NULL,
            customer_name VARCHAR(160) NULL,
            contact_no VARCHAR(80) NULL,
            rr_no VARCHAR(100) NULL,
            alliance_no VARCHAR(100) NULL,
            ticket_type VARCHAR(30) NOT NULL DEFAULT 'JOB',
            lwf_from_no VARCHAR(100) NULL,
            lwf_to_no VARCHAR(100) NULL,
            item_category VARCHAR(160) NULL,
            item_quantity VARCHAR(60) NULL,
            items_description TEXT NULL,
            job_services_breakdown TEXT NULL,
            jobs_description TEXT NULL,
            code_services VARCHAR(160) NULL,
            option_resize VARCHAR(160) NULL,
            size_from VARCHAR(80) NULL,
            size_to VARCHAR(80) NULL,
            goldsmith VARCHAR(160) NULL,
            gold_use VARCHAR(160) NULL,
            due_date DATE NULL,
            price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            payment_status VARCHAR(80) NULL,
            initial_payment DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            invoice_no VARCHAR(100) NULL,
            backjob_charge_type VARCHAR(30) NULL,
            backjob_no_charge_reason VARCHAR(80) NULL,
            backjob_no_charge_note TEXT NULL,
            no_charge_reason VARCHAR(80) NULL,
            no_charge_note TEXT NULL,
            billing_status VARCHAR(80) NULL,
            billing_remarks TEXT NULL,
            partial_payment_stage VARCHAR(60) NULL,
            audit_status VARCHAR(80) NULL,
            audit_date DATETIME NULL,
            audit_remarks TEXT NULL,
            audited_by VARCHAR(160) NULL,
            sm_remarks TEXT NULL,
            sm_date_received DATETIME NULL,
            sm_received_by VARCHAR(160) NULL,
            goldsmith_completion_date DATE NULL,
            process_goldsmith TEXT NULL,
            release_raw_material TEXT NULL,
            jobs_status_goldsmith VARCHAR(160) NULL,
            sm_date_release DATETIME NULL,
            branch_release_remarks TEXT NULL,
            customer_date_release DATE NULL,
            billing_date DATETIME NULL,
            billing_checked_by VARCHAR(160) NULL,
            final_status_white_copy VARCHAR(80) NULL,
            final_remarks TEXT NULL,
            final_date DATETIME NULL,
            final_updated_by VARCHAR(160) NULL,
            source_quotation_id INT NULL,
            source_quotation_no VARCHAR(70) NULL,
            converted_job_id INT NULL,
            converted_job_no VARCHAR(70) NULL,
            converted_at DATETIME NULL,
            quotation_approved_by VARCHAR(160) NULL,
            quotation_approved_at DATETIME NULL,
            quotation_remarks TEXT NULL,
            quotation_cancel_reason VARCHAR(80) NULL,
            quotation_cancel_note TEXT NULL,
            quotation_cancelled_by VARCHAR(160) NULL,
            quotation_cancelled_at DATETIME NULL,
            quotation_previous_status VARCHAR(50) NULL,
            branch_receive_by VARCHAR(160) NULL,
            branch_receive_at DATETIME NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'PENDING',
            created_by INT NULL,
            created_by_email VARCHAR(160) NULL,
            updated_by INT NULL,
            updated_by_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_request_branch (request_branch),
            INDEX idx_status (status),
            INDEX idx_item_category (item_category),
            INDEX idx_ticket_type (ticket_type),
            INDEX idx_due_date (due_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS job_ticket_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NULL,
            job_no VARCHAR(70) NULL,
            action VARCHAR(120) NOT NULL,
            old_status VARCHAR(50) NULL,
            new_status VARCHAR(50) NULL,
            details TEXT NULL,
            user_id INT NULL,
            user_email VARCHAR(160) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_job_id (job_id),
            INDEX idx_job_no (job_no),
            INDEX idx_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS job_branch_findings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            job_no VARCHAR(80) NULL,
            ticket_type VARCHAR(30) NULL,
            branch VARCHAR(80) NULL,
            field VARCHAR(40) NULL,
            old_value VARCHAR(255) NULL,
            new_value VARCHAR(255) NULL,
            billing_reason TEXT NULL,
            corrected_by INT NULL,
            corrected_by_email VARCHAR(160) NULL,
            corrected_at DATETIME NOT NULL,
            KEY idx_branch_date (branch, corrected_at),
            KEY idx_field (field),
            KEY idx_job (job_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS job_payment_updates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            job_no VARCHAR(70) NOT NULL,
            ticket_type VARCHAR(30) NOT NULL DEFAULT 'JOB',
            request_branch VARCHAR(30) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            payment_date DATE NULL,
            payment_method VARCHAR(80) NULL,
            reference_no VARCHAR(120) NULL,
            transaction_ref VARCHAR(160) NULL,
            proof_path VARCHAR(255) NULL,
            proof_name VARCHAR(255) NULL,
            remarks TEXT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
            reported_by VARCHAR(160) NULL,
            reported_by_email VARCHAR(160) NULL,
            reported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reviewed_by VARCHAR(160) NULL,
            reviewed_by_email VARCHAR(160) NULL,
            reviewed_at DATETIME NULL,
            review_remarks TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_job_id (job_id),
            INDEX idx_job_no (job_no),
            INDEX idx_status (status),
            INDEX idx_request_branch (request_branch),
            INDEX idx_reported_at (reported_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // PATCH 251: reversible Billing approvals. The snapshot preserves the exact
    // pre-approval workflow state so an accidental approval can be safely reopened
    // only while no downstream user has acted on it.
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS job_billing_approval_actions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            job_id INT NOT NULL,
            job_no VARCHAR(70) NOT NULL,
            payment_update_id INT NULL,
            approval_type VARCHAR(60) NOT NULL,
            job_before_json LONGTEXT NOT NULL,
            job_after_json LONGTEXT NOT NULL,
            payment_update_before_json LONGTEXT NULL,
            payment_update_after_json LONGTEXT NULL,
            approval_log_id INT NULL,
            approved_by VARCHAR(160) NULL,
            approved_by_email VARCHAR(160) NULL,
            approved_at DATETIME NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
            undone_by VARCHAR(160) NULL,
            undone_by_email VARCHAR(160) NULL,
            undone_at DATETIME NULL,
            undo_reason VARCHAR(120) NULL,
            undo_remarks TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_billing_approval_job (job_id),
            INDEX idx_billing_approval_payment (payment_update_id),
            INDEX idx_billing_approval_status (status),
            INDEX idx_billing_approval_time (approved_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function jobsTableExists($conn, $table) {
    $table = mysqli_real_escape_string($conn, $table);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
    return $result && mysqli_num_rows($result) > 0;
}

function jobsColumnExists($conn, $table, $column) {
    $table = mysqli_real_escape_string($conn, $table);
    $column = mysqli_real_escape_string($conn, $column);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $result && mysqli_num_rows($result) > 0;
}

function ensureJobsColumns($conn) {
    $columns = [
        "sm_date_received" => "DATETIME NULL",
        "sm_received_by" => "VARCHAR(160) NULL",
        "goldsmith_completion_date" => "DATE NULL",
        "process_goldsmith" => "TEXT NULL",
        "release_raw_material" => "TEXT NULL",
        "jobs_status_goldsmith" => "VARCHAR(160) NULL",
        "job_services_breakdown" => "TEXT NULL",
        "ticket_type" => "VARCHAR(30) NOT NULL DEFAULT 'JOB'",
        "lwf_from_no" => "VARCHAR(100) NULL",
        "lwf_to_no" => "VARCHAR(100) NULL",
        "sm_date_release" => "DATETIME NULL",
        "branch_release_remarks" => "TEXT NULL",
        "customer_date_release" => "DATE NULL",
        "billing_date" => "DATETIME NULL",
        "billing_checked_by" => "VARCHAR(160) NULL",
        "partial_payment_stage" => "VARCHAR(60) NULL",
        "final_status_white_copy" => "VARCHAR(80) NULL",
        "final_remarks" => "TEXT NULL",
        "final_date" => "DATETIME NULL",
        "final_updated_by" => "VARCHAR(160) NULL",
        "source_quotation_id" => "INT NULL",
        "source_quotation_no" => "VARCHAR(70) NULL",
        "converted_job_id" => "INT NULL",
        "converted_job_no" => "VARCHAR(70) NULL",
        "converted_at" => "DATETIME NULL",
        "quotation_approved_by" => "VARCHAR(160) NULL",
        "quotation_approved_at" => "DATETIME NULL",
        "quotation_remarks" => "TEXT NULL",
        "quotation_cancel_reason" => "VARCHAR(80) NULL",
        "quotation_cancel_note" => "TEXT NULL",
        "quotation_cancelled_by" => "VARCHAR(160) NULL",
        "quotation_cancelled_at" => "DATETIME NULL",
        "quotation_previous_status" => "VARCHAR(50) NULL",
        "backjob_charge_type" => "VARCHAR(30) NULL",
        "backjob_no_charge_reason" => "VARCHAR(80) NULL",
        "backjob_no_charge_note" => "TEXT NULL",
        "no_charge_reason" => "VARCHAR(80) NULL",
        "no_charge_note" => "TEXT NULL"
    ];

    foreach ($columns as $column => $definition) {
        if (!jobsColumnExists($conn, "job_tickets", $column)) {
            mysqli_query($conn, "ALTER TABLE job_tickets ADD COLUMN `$column` $definition");
        }
    }

    mysqli_query($conn, "UPDATE job_tickets SET ticket_type = 'JOB' WHERE ticket_type IS NULL OR ticket_type = ''");

    // PATCH 215: classify existing BackJobs without changing their payment/status flow.
    @mysqli_query($conn, "UPDATE job_tickets
        SET backjob_charge_type = CASE
            WHEN UPPER(COALESCE(payment_status,'')) IN ('NO CHARGE / WARRANTY','NO CHARGE','WARRANTY') THEN 'WITHOUT_CHARGE'
            ELSE 'WITH_CHARGE'
        END
        WHERE UPPER(COALESCE(ticket_type,'')) = 'BACKJOB'
          AND COALESCE(backjob_charge_type,'') = ''");
}

function ensureJobsPaymentUpdateColumns($conn) {
    if (!jobsColumnExists($conn, "job_payment_updates", "transaction_ref")) {
        mysqli_query($conn, "ALTER TABLE job_payment_updates ADD COLUMN transaction_ref VARCHAR(160) NULL AFTER reference_no");
    }
}


// PATCH 251: Billing approval safety helpers.
function jobsBillingApprovalJobFields() {
    return [
        "status", "price", "payment_status", "initial_payment", "balance", "invoice_no",
        "billing_status", "billing_date", "billing_checked_by", "billing_remarks",
        "partial_payment_stage", "audit_status", "updated_by", "updated_by_email",
        "goldsmith_completion_date", "process_goldsmith", "jobs_status_goldsmith",
        "sm_date_release", "branch_release_remarks", "branch_receive_by", "branch_receive_at",
        "customer_date_release"
    ];
}

function jobsBillingApprovalPaymentFields() {
    return ["status", "reviewed_by", "reviewed_by_email", "reviewed_at", "review_remarks"];
}

function jobsBillingCaptureFields($row, $fields) {
    $snapshot = [];
    foreach ($fields as $field) {
        $snapshot[$field] = array_key_exists($field, (array)$row) ? $row[$field] : null;
    }
    return $snapshot;
}

function jobsBillingCaptureJobState($job) {
    return jobsBillingCaptureFields((array)$job, jobsBillingApprovalJobFields());
}

function jobsBillingCapturePaymentState($paymentRow) {
    return jobsBillingCaptureFields((array)$paymentRow, jobsBillingApprovalPaymentFields());
}

function jobsBillingNormalizeSnapshot($snapshot) {
    if (!is_array($snapshot)) return [];
    $numericFields = ["price", "initial_payment", "balance"];
    $normalized = [];
    foreach ($snapshot as $field => $value) {
        if (in_array($field, $numericFields, true)) {
            $normalized[$field] = number_format(floatval($value), 2, ".", "");
        } elseif ($value === null) {
            $normalized[$field] = null;
        } else {
            $normalized[$field] = (string)$value;
        }
    }
    return $normalized;
}

function jobsBillingSnapshotsMatch($current, $expected) {
    return jobsBillingNormalizeSnapshot($current) === jobsBillingNormalizeSnapshot($expected);
}

function jobsBillingApprovalReasonOptions() {
    return [
        "ACCIDENTAL_APPROVAL" => "Accidental approval",
        "WRONG_RECEIPT" => "Wrong receipt checked",
        "WRONG_AMOUNT" => "Wrong amount",
        "NEEDS_VERIFICATION" => "Need additional verification",
        "OTHER" => "Other"
    ];
}

function jobsBillingApprovalTypeLabel($type) {
    $map = [
        "FULL_PAYMENT" => "Fully Paid approval",
        "NO_CHARGE" => "No Charge confirmation",
        "FIRST_PARTIAL" => "First Partial Payment verification",
        "SECOND_PAYMENT" => "Second Payment approval",
        "BACKJOB_PAYMENT" => "BackJob Billing approval",
        "CONVERTED_QUOTATION" => "Converted Quotation Billing approval",
        "BILLING_PAYMENT" => "Billing payment approval"
    ];
    $key = strtoupper(trim((string)$type));
    return $map[$key] ?? ucwords(strtolower(str_replace("_", " ", $key)));
}

function jobsBillingCreateApprovalRecord($conn, $jobBefore, $jobAfter, $approvalType, $approvalLogId, $approvedBy, $approvedByEmail, $paymentUpdateId = 0, $paymentBefore = null, $paymentAfter = null) {
    if (!jobsTableExists($conn, "job_billing_approval_actions")) return 0;
    $jobId = intval($jobAfter["id"] ?? $jobBefore["id"] ?? 0);
    $jobNo = (string)($jobAfter["job_no"] ?? $jobBefore["job_no"] ?? "");
    if ($jobId <= 0 || $jobNo === "") return 0;

    $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    $jobBeforeJson = json_encode(jobsBillingCaptureJobState($jobBefore), $jsonFlags);
    $jobAfterJson = json_encode(jobsBillingCaptureJobState($jobAfter), $jsonFlags);
    $paymentBeforeJson = is_array($paymentBefore) ? json_encode(jobsBillingCapturePaymentState($paymentBefore), $jsonFlags) : null;
    $paymentAfterJson = is_array($paymentAfter) ? json_encode(jobsBillingCapturePaymentState($paymentAfter), $jsonFlags) : null;
    if ($jobBeforeJson === false || $jobAfterJson === false || (is_array($paymentBefore) && $paymentBeforeJson === false) || (is_array($paymentAfter) && $paymentAfterJson === false)) return 0;
    $approvedAt = date("Y-m-d H:i:s");
    $paymentUpdateId = intval($paymentUpdateId);
    $approvalLogId = intval($approvalLogId);

    $stmt = mysqli_prepare($conn, "INSERT INTO job_billing_approval_actions
        (job_id, job_no, payment_update_id, approval_type, job_before_json, job_after_json,
         payment_update_before_json, payment_update_after_json, approval_log_id,
         approved_by, approved_by_email, approved_at, status)
        VALUES (?, ?, NULLIF(?,0), ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?, ?, 'ACTIVE')");
    if (!$stmt) return 0;
    mysqli_stmt_bind_param($stmt, "isisssssisss", $jobId, $jobNo, $paymentUpdateId, $approvalType, $jobBeforeJson, $jobAfterJson, $paymentBeforeJson, $paymentAfterJson, $approvalLogId, $approvedBy, $approvedByEmail, $approvedAt);
    if (!mysqli_stmt_execute($stmt)) return 0;
    return intval(mysqli_insert_id($conn));
}

function jobsBillingApprovalById($conn, $approvalId, $forUpdate = false) {
    if (!jobsTableExists($conn, "job_billing_approval_actions")) return null;
    $suffix = $forUpdate ? " FOR UPDATE" : "";
    $rows = jobsRowsPrepared($conn, "SELECT * FROM job_billing_approval_actions WHERE id = ? LIMIT 1" . $suffix, "i", intval($approvalId));
    return $rows[0] ?? null;
}

function jobsBillingLatestApproval($conn, $jobId) {
    if (!jobsTableExists($conn, "job_billing_approval_actions")) return null;
    $rows = jobsRowsPrepared($conn, "SELECT * FROM job_billing_approval_actions WHERE job_id = ? ORDER BY id DESC LIMIT 1", "i", intval($jobId));
    return $rows[0] ?? null;
}

function jobsBillingApprovalIsQuickUndo($approval) {
    if (!is_array($approval) || empty($approval["approved_at"])) return false;
    $approvedAt = strtotime((string)$approval["approved_at"]);
    if (!$approvedAt) return false;
    return (time() - $approvedAt) <= 300;
}

function jobsBillingApprovalDownstreamReason($conn, $approval, $currentJob = null) {
    if (!is_array($approval)) return "Approval record not found.";
    if (strtoupper((string)($approval["status"] ?? "")) !== "ACTIVE") return "This approval was already reopened.";

    $jobId = intval($approval["job_id"] ?? 0);
    $latest = jobsBillingLatestApproval($conn, $jobId);
    if (!$latest || intval($latest["id"] ?? 0) !== intval($approval["id"] ?? 0)) {
        return "A newer Billing decision already exists for this Job.";
    }

    if (!$currentJob) $currentJob = getJobTicket($conn, $jobId);
    if (!$currentJob) return "Job record not found.";
    $currentStatus = strtoupper(trim((string)($currentJob["status"] ?? "")));
    if ($currentStatus === "COMPLETED" || !empty($currentJob["branch_receive_at"] ?? null)) {
        return "Branch already completed the client release.";
    }

    $approvalLogId = intval($approval["approval_log_id"] ?? 0);
    if ($approvalLogId > 0) {
        $laterLog = jobsRowsPrepared($conn, "SELECT action FROM job_ticket_logs WHERE job_id = ? AND id > ? ORDER BY id ASC LIMIT 1", "ii", $jobId, $approvalLogId);
        if (!empty($laterLog)) {
            return "Another workflow step was already completed after this Billing approval.";
        }
    }

    $expectedJob = json_decode((string)($approval["job_after_json"] ?? ""), true);
    if (!is_array($expectedJob) || !jobsBillingSnapshotsMatch(jobsBillingCaptureJobState($currentJob), $expectedJob)) {
        return "The Job changed after this Billing approval.";
    }

    $paymentUpdateId = intval($approval["payment_update_id"] ?? 0);
    if ($paymentUpdateId > 0) {
        $paymentRows = jobsRowsPrepared($conn, "SELECT * FROM job_payment_updates WHERE id = ? LIMIT 1", "i", $paymentUpdateId);
        $currentPayment = $paymentRows[0] ?? null;
        $expectedPayment = json_decode((string)($approval["payment_update_after_json"] ?? ""), true);
        if (!$currentPayment || !is_array($expectedPayment) || !jobsBillingSnapshotsMatch(jobsBillingCapturePaymentState($currentPayment), $expectedPayment)) {
            return "The payment record changed after this Billing approval.";
        }
    }
    return "";
}

function jobsBillingApprovalCanUndo($conn, $approval, $currentJob = null) {
    return jobsBillingApprovalDownstreamReason($conn, $approval, $currentJob) === "";
}

function jobsBillingSqlValue($conn, $field, $value) {
    $numericFields = ["price", "initial_payment", "balance"];
    $integerFields = ["updated_by"];
    if ($value === null) return "NULL";
    if (in_array($field, $numericFields, true)) return number_format(floatval($value), 2, ".", "");
    if (in_array($field, $integerFields, true)) return intval($value) > 0 ? (string)intval($value) : "NULL";
    return "'" . mysqli_real_escape_string($conn, (string)$value) . "'";
}

function jobsBillingRestoreJobState($conn, $jobId, $snapshot) {
    if (!is_array($snapshot)) return false;
    $allowed = jobsBillingApprovalJobFields();
    $sets = [];
    foreach ($allowed as $field) {
        if (!array_key_exists($field, $snapshot)) continue;
        $sets[] = "`" . $field . "` = " . jobsBillingSqlValue($conn, $field, $snapshot[$field]);
    }
    if (empty($sets)) return false;
    return (bool)mysqli_query($conn, "UPDATE job_tickets SET " . implode(", ", $sets) . " WHERE id = " . intval($jobId) . " LIMIT 1");
}

function jobsBillingRestorePaymentState($conn, $paymentUpdateId, $snapshot) {
    if (intval($paymentUpdateId) <= 0 || !is_array($snapshot)) return true;
    $sets = [];
    foreach (jobsBillingApprovalPaymentFields() as $field) {
        if (!array_key_exists($field, $snapshot)) continue;
        $sets[] = "`" . $field . "` = " . jobsBillingSqlValue($conn, $field, $snapshot[$field]);
    }
    if (empty($sets)) return false;
    return (bool)mysqli_query($conn, "UPDATE job_payment_updates SET " . implode(", ", $sets) . " WHERE id = " . intval($paymentUpdateId) . " LIMIT 1");
}

// PATCH 214: keep the original Quotation trail visible on converted Jobs.
// This only repairs converted-Quotation links and does not touch payment/status flow.
function jobsBackfillQuotationTrace($conn) {
    @mysqli_query($conn, "UPDATE job_tickets converted
        JOIN job_tickets quotation
          ON UPPER(COALESCE(quotation.ticket_type,'')) = 'QUOTATION'
         AND quotation.converted_job_id = converted.id
        SET converted.source = 'QUOTATION',
            converted.source_quotation_id = quotation.id,
            converted.source_quotation_no = quotation.job_no
        WHERE UPPER(COALESCE(converted.ticket_type,'JOB')) = 'JOB'
          AND (COALESCE(converted.source_quotation_id,0) = 0
               OR COALESCE(converted.source_quotation_no,'') = '')");

    // Fallback for older records where only the converted JOB number was saved.
    @mysqli_query($conn, "UPDATE job_tickets converted
        JOIN job_tickets quotation
          ON UPPER(COALESCE(quotation.ticket_type,'')) = 'QUOTATION'
         AND quotation.converted_job_no = converted.job_no
        SET converted.source = 'QUOTATION',
            converted.source_quotation_id = quotation.id,
            converted.source_quotation_no = quotation.job_no
        WHERE UPPER(COALESCE(converted.ticket_type,'JOB')) = 'JOB'
          AND (COALESCE(converted.source_quotation_id,0) = 0
               OR COALESCE(converted.source_quotation_no,'') = '')");
}


// PATCH 208: normalize only BackJob and converted-Quotation Job payment records.
// Normal Job records remain under the already-tested PATCH 206 migration path.
function jobsMigrateExtendedPaymentFlow($conn) {
    // Active Partial Payment records that have not reached Billing yet must receive
    // first-payment verification while Goldsmith work may start.
    @mysqli_query($conn, "UPDATE job_tickets
        SET billing_status = 'FOR VERIFICATION',
            audit_status = 'NOT REQUIRED',
            partial_payment_stage = 'FIRST_PAYMENT_VERIFICATION'
        WHERE UPPER(COALESCE(ticket_type,'JOB')) <> 'QUOTATION'
          AND (UPPER(COALESCE(ticket_type,'JOB')) = 'BACKJOB'
               OR COALESCE(source_quotation_id,0) > 0
               OR COALESCE(source_quotation_no,'') <> '')
          AND UPPER(COALESCE(payment_status,'')) IN ('PARTIAL PAYMENT','PARTIAL')
          AND COALESCE(balance,0) > 0
          AND COALESCE(partial_payment_stage,'') = ''
          AND billing_date IS NULL
          AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')");

    // Legacy extended records may already have a verified first payment while the
    // selected Goldsmith is still processing. Initialize only those BackJob /
    // converted-Quotation records so Goldsmith completion returns them to Branch
    // for the second payment instead of creating an extra Billing pass.
    @mysqli_query($conn, "UPDATE job_tickets
        SET partial_payment_stage = 'SM_PROCESSING',
            billing_status = CASE
                WHEN COALESCE(billing_status,'') = '' THEN COALESCE(NULLIF(payment_status,''), 'PARTIAL PAYMENT')
                ELSE billing_status
            END,
            audit_status = 'NOT REQUIRED'
        WHERE UPPER(COALESCE(ticket_type,'JOB')) <> 'QUOTATION'
          AND (UPPER(COALESCE(ticket_type,'JOB')) = 'BACKJOB'
               OR COALESCE(source_quotation_id,0) > 0
               OR COALESCE(source_quotation_no,'') <> '')
          AND UPPER(COALESCE(payment_status,'')) IN ('PARTIAL PAYMENT','PARTIAL')
          AND COALESCE(balance,0) > 0
          AND COALESCE(partial_payment_stage,'') = ''
          AND billing_date IS NOT NULL
          AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')");

    // Older records may already have completed Goldsmith work and be waiting for
    // the client balance. Give them the same Branch second-payment screen.
    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'WAITING_FINAL_PAYMENT',
            partial_payment_stage = 'WAITING_FINAL_PAYMENT',
            billing_status = 'WAITING FOR BRANCH PAYMENT',
            audit_status = 'NOT REQUIRED'
        WHERE UPPER(COALESCE(ticket_type,'JOB')) <> 'QUOTATION'
          AND (UPPER(COALESCE(ticket_type,'JOB')) = 'BACKJOB'
               OR COALESCE(source_quotation_id,0) > 0
               OR COALESCE(source_quotation_no,'') <> '')
          AND UPPER(COALESCE(payment_status,'')) IN ('PARTIAL PAYMENT','PARTIAL','FOR COLLECTION','FOR VERIFICATION','UNPAID','PENDING PAYMENT')
          AND COALESCE(balance,0) > 0
          AND status IN ('WAITING_FINAL_PAYMENT','RELEASED_TO_BRANCH','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','BRANCH_RECEIVED')
          AND COALESCE(partial_payment_stage,'') = ''");

    // A pending receipt is authoritative for final-payment verification.
    @mysqli_query($conn, "UPDATE job_tickets j
        JOIN job_payment_updates p
          ON p.job_id = j.id
         AND p.status = 'PENDING'
        SET j.status = 'FOR_VERIFICATION',
            j.billing_status = 'FOR VERIFICATION',
            j.audit_status = 'NOT REQUIRED',
            j.partial_payment_stage = 'FINAL_PAYMENT_VERIFICATION'
        WHERE UPPER(COALESCE(j.ticket_type,'JOB')) <> 'QUOTATION'
          AND (UPPER(COALESCE(j.ticket_type,'JOB')) = 'BACKJOB'
               OR COALESCE(j.source_quotation_id,0) > 0
               OR COALESCE(j.source_quotation_no,'') <> '')
          AND COALESCE(j.balance,0) > 0");

    // Billing-cleared records must be immediately available for Branch release.
    @mysqli_query($conn, "UPDATE job_tickets
        SET partial_payment_stage = 'READY_FOR_BRANCH_RELEASE'
        WHERE UPPER(COALESCE(ticket_type,'JOB')) <> 'QUOTATION'
          AND (UPPER(COALESCE(ticket_type,'JOB')) = 'BACKJOB'
               OR COALESCE(source_quotation_id,0) > 0
               OR COALESCE(source_quotation_no,'') <> '')
          AND COALESCE(partial_payment_stage,'') <> ''
          AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')
          AND billing_date IS NOT NULL
          AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY'))");

    @mysqli_query($conn, "UPDATE job_tickets
        SET partial_payment_stage = 'COMPLETED'
        WHERE UPPER(COALESCE(ticket_type,'JOB')) <> 'QUOTATION'
          AND (UPPER(COALESCE(ticket_type,'JOB')) = 'BACKJOB'
               OR COALESCE(source_quotation_id,0) > 0
               OR COALESCE(source_quotation_no,'') <> '')
          AND COALESCE(partial_payment_stage,'') <> ''
          AND status = 'COMPLETED'");
}


// PATCH 218: Fully Paid Jobs are checked by Billing immediately while Goldsmith work runs in parallel.
// This migration is idempotent and excludes raw Quotations and no-charge BackJobs.
function jobsMigrateImmediateFullyPaidBilling($conn) {
    @mysqli_query($conn, "UPDATE job_tickets
        SET billing_status = 'FOR VERIFICATION',
            audit_status = 'NOT REQUIRED'
        WHERE UPPER(COALESCE(ticket_type,'JOB')) <> 'QUOTATION'
          AND UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID')
          AND NOT (UPPER(COALESCE(ticket_type,'JOB')) = 'BACKJOB'
                   AND UPPER(COALESCE(backjob_charge_type,'')) = 'WITHOUT_CHARGE')
          AND billing_date IS NULL
          AND COALESCE(billing_status,'') NOT IN ('PAYMENT NEEDS FIX')
          AND status IN ('PENDING','SM_RECEIVED','JOBS_RECEIVED','FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS')");
}

function jobsConvertedQuotationCustomerReleaseReady($job) {
    if (!jobsIsConvertedQuotationJob($job)) return false;
    $status = strtoupper(trim((string)($job["status"] ?? "")));
    $billingDone = !empty($job["billing_date"]);
    $balanceCleared = floatval($job["balance"] ?? 0) <= 0 || !jobsPaymentNeedsFollowup($job["payment_status"] ?? "");
    return in_array($status, ["FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE"], true) && $billingDone && $balanceCleared;
}


function jobsMigrateAuditlessFlow($conn) {
    // Preserve all legacy Audit fields and timestamps as read-only history. Only
    // the active workflow status is migrated. This migration is idempotent.
    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'FOR_BRANCH_RELEASE',
            partial_payment_stage = CASE
                WHEN COALESCE(partial_payment_stage,'') IN ('AUDIT_VERIFICATION','FINAL_WHITE_COPY','READY_FOR_BRANCH_RECEIVE','READY_FOR_SM_RELEASE')
                THEN 'READY_FOR_BRANCH_RELEASE'
                ELSE partial_payment_stage
            END
        WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION'
          AND status IN ('BRANCH_RECEIVED','FOR_VERIFICATION','FOR_FINAL_SM_CHECK','FOR_AUDIT','AUDIT_DONE')
          AND billing_date IS NOT NULL
          AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY'))");

    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'FOR_BILLING'
        WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION'
          AND status IN ('BRANCH_RECEIVED','FOR_VERIFICATION','FOR_FINAL_SM_CHECK','FOR_AUDIT','AUDIT_DONE')
          AND billing_date IS NULL");

    // PATCH 206: Do not move a submitted second payment back to WAITING_FINAL_PAYMENT.
    // A PENDING job_payment_updates row means Billing already has an action to review.
    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'WAITING_FINAL_PAYMENT',
            partial_payment_stage = CASE
                WHEN COALESCE(partial_payment_stage,'') <> '' THEN 'WAITING_FINAL_PAYMENT'
                ELSE partial_payment_stage
            END
        WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION'
          AND status IN ('BRANCH_RECEIVED','FOR_VERIFICATION','FOR_FINAL_SM_CHECK','FOR_AUDIT','AUDIT_DONE')
          AND billing_date IS NOT NULL
          AND COALESCE(balance,0) > 0
          AND UPPER(COALESCE(payment_status,'')) NOT IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY')
          AND NOT EXISTS (
              SELECT 1
              FROM job_payment_updates pending_payment
              WHERE pending_payment.job_id = job_tickets.id
                AND pending_payment.status = 'PENDING'
          )");

    // PATCH 206: Repair records already affected by the old migration. The pending
    // second-payment row is authoritative, so restore the Billing review state.
    @mysqli_query($conn, "UPDATE job_tickets j
        JOIN job_payment_updates pending_payment
          ON pending_payment.job_id = j.id
         AND pending_payment.status = 'PENDING'
        SET j.status = 'FOR_VERIFICATION',
            j.billing_status = 'FOR VERIFICATION',
            j.audit_status = 'NOT REQUIRED',
            j.partial_payment_stage = 'FINAL_PAYMENT_VERIFICATION'
        WHERE COALESCE(j.ticket_type,'JOB') NOT IN ('BACKJOB','QUOTATION')
          AND COALESCE(j.source_quotation_id,0) = 0
          AND COALESCE(j.source_quotation_no,'') = ''
          AND j.billing_date IS NOT NULL
          AND COALESCE(j.balance,0) > 0
          AND UPPER(COALESCE(j.payment_status,'')) IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL')");

    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'QTN_APPROVED'
        WHERE COALESCE(ticket_type,'JOB') = 'QUOTATION'
          AND status IN ('FOR_VERIFICATION','FOR_FINAL_SM_CHECK','FOR_AUDIT','AUDIT_DONE')");

    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'FOR_BRANCH_RELEASE',
            partial_payment_stage = 'READY_FOR_BRANCH_RELEASE'
        WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION'
          AND status IN ('FOR_BRANCH_RECEIVE','RELEASED_TO_BRANCH')
          AND billing_date IS NOT NULL
          AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID','NO CHARGE / WARRANTY','NO CHARGE','WARRANTY'))");

    // PATCH 203: Auto-heal regular Partial Payment records whose final payment
    // was approved by Billing but whose workflow stage stayed stale. The release
    // status, Billing timestamp, and cleared balance are the authoritative checks.
    @mysqli_query($conn, "UPDATE job_tickets
        SET partial_payment_stage = 'READY_FOR_BRANCH_RELEASE'
        WHERE UPPER(COALESCE(ticket_type,'JOB')) = 'JOB'
          AND COALESCE(source_quotation_id,0) = 0
          AND COALESCE(source_quotation_no,'') = ''
          AND COALESCE(partial_payment_stage,'') <> ''
          AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')
          AND billing_date IS NOT NULL
          AND (COALESCE(balance,0) <= 0 OR UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID'))");
}

function jobsMigrateDirectGoldsmithFlow($conn) {
    // Normalize legacy Goldsmith values to the approved routing matrix.
    @mysqli_query($conn, "UPDATE job_tickets SET goldsmith = 'OFJI' WHERE UPPER(TRIM(COALESCE(goldsmith,''))) IN ('OGAL','STOCK CONTROL','STOCK_CONTROL','STOCK MANAGEMENT','STOCK MANAGEMENT / STOCK CONTROL','SW PROD','SW')");
    @mysqli_query($conn, "UPDATE job_tickets SET goldsmith = 'OBIC' WHERE UPPER(TRIM(COALESCE(goldsmith,''))) IN ('OUTSOURCE','OUTSOURCE OBIC','OUTSOURCE SUPPLIER')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = 'OFJI' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OGAL','STOCK CONTROL','STOCK_CONTROL','STOCK MANAGEMENT','STOCK MANAGEMENT / STOCK CONTROL','SW PROD','SW')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = 'OBIC' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OUTSOURCE','OUTSOURCE OBIC','OUTSOURCE SUPPLIER')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = 'SWASIA' WHERE UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('SW ASIA','SW-ASIA','SW ASIAN','SWASIA')");
    @mysqli_query($conn, "UPDATE job_tickets SET goldsmith = 'SWASIA' WHERE UPPER(TRIM(COALESCE(goldsmith,''))) IN ('SW ASIA','SW-ASIA','SW ASIAN','SWASIA')");
    @mysqli_query($conn, "UPDATE job_tickets SET process_goldsmith = UPPER(TRIM(goldsmith)) WHERE COALESCE(process_goldsmith,'') = '' AND UPPER(TRIM(COALESCE(goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')");
    @mysqli_query($conn, "UPDATE job_tickets SET goldsmith = UPPER(TRIM(process_goldsmith)) WHERE COALESCE(goldsmith,'') = '' AND UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')");

    // New direct flow removes the Stock Control review stage. Legacy active rows
    // with a selected Goldsmith are routed straight to that processor.
    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'FOR_GOLDSMITH'
        WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION'
          AND status IN ('PENDING','SM_RECEIVED','JOBS_RECEIVED','QTN_SENT_TO_SM')
          AND UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')");
}

function jobsMigrateQuotationApprovalFlow($conn) {
    // Raw quotations are estimates only. Stock Control approves or returns them;
    // the Branch selects the actual Goldsmith only when converting to a Job.
    @mysqli_query($conn, "UPDATE job_tickets
        SET status = 'QTN_SENT_TO_SM',
            goldsmith = '',
            process_goldsmith = '',
            sm_date_received = COALESCE(sm_date_received, NOW()),
            sm_received_by = COALESCE(NULLIF(sm_received_by,''), 'Stock Control approval queue')
        WHERE COALESCE(ticket_type,'JOB') = 'QUOTATION'
          AND COALESCE(converted_job_id,0) = 0
          AND COALESCE(converted_job_no,'') = ''
          AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED','FOR_BILLING')");
}

function jobsLog($conn, $jobId, $jobNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO job_ticket_logs (job_id, job_no, action, old_status, new_status, details, user_id, user_email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) return 0;
    mysqli_stmt_bind_param($stmt, "isssssis", $jobId, $jobNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
    if (!mysqli_stmt_execute($stmt)) return 0;
    return intval(mysqli_insert_id($conn));
}

createJobsTables($conn);
ensureJobsColumns($conn);
ensureJobsPaymentUpdateColumns($conn);
jobsBackfillQuotationTrace($conn);
jobsMigrateExtendedPaymentFlow($conn);
jobsMigrateImmediateFullyPaidBilling($conn);
// Legacy repair is intentionally not executed; Patch 197 migration owns active routing.
jobsMigrateAuditlessFlow($conn);
jobsMigrateDirectGoldsmithFlow($conn);
jobsMigrateQuotationApprovalFlow($conn);

$BRANCHES = ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG", "OFJI", "SWASIA"];
$JOB_CATEGORIES = ["FOR REPAIR", "ENGRAVE", "MTO", "QUOTATION", "BACKJOB", "GOLDSMITH", "REQUEST", "OTHERS"];
$JOB_SOURCES = ["CUSTOMER ITEM", "OCAMPO'S ITEM", "SW ITEMS", "QUOTATION"];
$OCAMPOS_ITEM_CATEGORIES = ["RING", "EARRING", "PENDANT", "NECKLACE", "BRACELET", "LOCK", "WATCH", "STONE"];
$GOLDSMITH_OPTIONS = ordesk_goldsmith_workspaces();
$PROCESS_GOLDSMITH_OPTIONS = ordesk_goldsmith_workspaces();
$PAYMENT_STATUS_OPTIONS = ["PARTIAL PAYMENT", "FULLY PAID", "NO CHARGE / WARRANTY", "CANCELLED"];
$JOB_SERVICE_OPTIONS = ["Resize to Bigger", "Resize to Smaller", "Soldering", "Plating", "Stone replacement", "Stone Setting", "Restring", "Lock Attachment", "Cut", "Buffing", "Cleaning", "MTO", "Engrave", "MTO-A", "Appraisal", "Diamond Test", "Pearl Attachment"];
$JOB_STATUSES = ["PENDING", "FOR_GOLDSMITH", "SM_RECEIVED", "IN_GOLDSMITH_PROCESS", "RELEASED_TO_BRANCH", "FOR_BILLING", "FOR_BRANCH_RELEASE", "BRANCH_RECEIVED", "FOR_VERIFICATION", "COMPLETED", "PENDING_FINAL", "CANCELLED", "REJECTED", "JOBS_RECEIVED", "IN_PROGRESS", "FOR_BRANCH_RECEIVE", "WAITING_FINAL_PAYMENT", "READY_FOR_SM_RELEASE", "QTN_DRAFT", "QTN_SENT_TO_SM", "QTN_CATEGORY_CORRECTION", "QTN_APPROVED", "QTN_CLIENT_APPROVED", "QTN_CLIENT_DECLINED", "QTN_DECLINED", "QTN_CONVERTED"];

$ticket_type = jobsTicketTypeFromRequest();
$is_backjob_view = jobsIsBackJobType($ticket_type);
$is_quotation_view = jobsIsQuotationType($ticket_type);
$jobs_module_label = jobsWorkspaceLabel($is_backjob_view, $is_quotation_view);
$jobs_record_label = $is_quotation_view ? "Quotation" : ($is_backjob_view ? "BackJob" : "Job Ticket");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "create_job" && ($is_branch || $is_sm || $is_admin)) {
        $ticket_type = jobsTicketTypeFromRequest();
        $is_backjob_view = jobsIsBackJobType($ticket_type);
        $is_quotation_request = jobsIsQuotationType($ticket_type);
        $request_branch = $is_branch ? $branch : strtoupper(trim($_POST["request_branch"] ?? ""));
        $staff_name = trim($_POST["staff_name"] ?? "");
        $concern_type = "";
        $source = strtoupper(trim($_POST["source"] ?? ""));
        if ($source === "QUOTATION") $is_quotation_request = true;
        if ($is_quotation_request) {
            $source = "QUOTATION";
            $ticket_type = "QUOTATION";
            $is_backjob_view = false;
        }
        $customer_name = trim($_POST["customer_name"] ?? "");
        $contact_no = trim($_POST["contact_no"] ?? "");
        // Numeric-only fields: strip non-digits on the server too.
        $rr_no = preg_replace('/\D+/', '', trim($_POST["rr_no"] ?? ""));
        $alliance_no = ($is_backjob_view || $is_quotation_request) ? "" : preg_replace('/\D+/', '', trim($_POST["alliance_no"] ?? ""));
        $lwf_from_no = preg_replace('/\D+/', '', trim($_POST["lwf_from_no"] ?? ""));
        $lwf_to_no = preg_replace('/\D+/', '', trim($_POST["lwf_to_no"] ?? ""));
        $item_category = strtoupper(trim($_POST["item_category"] ?? ""));
        $item_quantity = preg_replace('/\D+/', '', trim($_POST["item_quantity"] ?? ""));
        $item_quantity_number = intval($item_quantity);
        [$job_item_service_rows, $invalid_item_categories, $invalid_job_services] = jobsParseItemServiceRows($_POST["job_service_categories"] ?? [], $_POST["job_services"] ?? [], $OCAMPOS_ITEM_CATEGORIES, $JOB_SERVICE_OPTIONS, $item_category);
        $job_service_lines = jobsFlattenItemServices($job_item_service_rows);
        $item_category = jobsItemCategorySummary($job_item_service_rows, $item_category);
        $items_description = jobsServiceSummary($job_service_lines);
        $job_services_breakdown = jobsServiceBreakdown($job_item_service_rows);
        $jobs_description = trim($_POST["jobs_description"] ?? "");
        $code_services = $is_quotation_request ? "" : trim($_POST["code_services"] ?? "");
        // Patch 94: Option for Resize field removed from the user form. Keep blank for DB compatibility.
        $option_resize = "";
        $size_from = trim($_POST["size_from"] ?? "");
        $size_to = trim($_POST["size_to"] ?? "");
        $goldsmith = $is_quotation_request ? "" : jobsNormalizeGoldsmith($_POST["goldsmith"] ?? "");
        $process_goldsmith = $goldsmith;
        $gold_use = trim($_POST["gold_use"] ?? "");
        $due_date = trim($_POST["due_date"] ?? "");
        $price = max(0, floatval($_POST["price"] ?? 0));
        $payment_status = $is_quotation_request ? "" : jobsNormalizePaymentStatus($_POST["payment_status"] ?? "");
        $initial_payment = $is_quotation_request ? 0 : max(0, floatval($_POST["initial_payment"] ?? 0));
        $submitted_initial_payment = $initial_payment;
        $balance = $is_quotation_request ? 0 : floatval($_POST["balance"] ?? 0);
        $invoice_no = $is_quotation_request ? "" : trim($_POST["invoice_no"] ?? "");
        $backjob_charge_type = $is_backjob_view ? jobsNormalizeBackJobChargeType($_POST["backjob_charge_type"] ?? "") : "";
        $backjob_no_charge_reason = $is_backjob_view ? strtoupper(trim((string)($_POST["backjob_no_charge_reason"] ?? ""))) : "";
        $backjob_no_charge_note = $is_backjob_view ? trim((string)($_POST["backjob_no_charge_note"] ?? "")) : "";
        $no_charge_reason = (!$is_quotation_request && !$is_backjob_view) ? strtoupper(trim((string)($_POST["no_charge_reason"] ?? ""))) : "";
        $no_charge_note = (!$is_quotation_request && !$is_backjob_view) ? trim((string)($_POST["no_charge_note"] ?? "")) : "";

        // PATCH 215: BackJob users choose only With Charge / Without Charge.
        // Payment status and balance are derived automatically to reduce typing and mistakes.
        if ($is_backjob_view && !$is_quotation_request) {
            if ($backjob_charge_type === "WITHOUT_CHARGE") {
                $payment_status = "NO CHARGE / WARRANTY";
                $initial_payment = 0;
                $balance = 0;
                $invoice_no = "";
            } elseif ($backjob_charge_type === "WITH_CHARGE") {
                $balance = jobsCalculateBalance($price, $initial_payment);
                if ($price > 0 && $initial_payment >= $price) {
                    $balance = 0;
                    $payment_status = "FULLY PAID";
                } elseif ($initial_payment > 0) {
                    $payment_status = "PARTIAL PAYMENT";
                } else {
                    $initial_payment = 0;
                    $balance = $price;
                    $payment_status = "PENDING PAYMENT";
                }
            }
        }

        // PATCH 218: Fully Paid is zero-balance by definition. Normalize on the server
        // so the flow stays correct even if JavaScript is unavailable or a request is edited.
        if (!$is_quotation_request && !$is_backjob_view && $payment_status === "FULLY PAID") {
            if ($price <= 0) {
                jobsFlash("error", "Final Amount is required for Fully Paid.");
                jobsRedirect("submit", false, "", false);
            }
            $initial_payment = $price;
            $balance = 0;
        } elseif (!$is_quotation_request && !$is_backjob_view && $payment_status === "NO CHARGE / WARRANTY") {
            // No client collection. Keep Final Amount only as an optional reference value.
            $initial_payment = 0;
            $balance = 0;
            $invoice_no = "";
        }

        $quotation_submit_action = strtolower(trim((string)($_POST["quotation_submit_action"] ?? "send")));
        $is_initial_partial_flow = !$is_quotation_request && $payment_status === "PARTIAL PAYMENT";
        $is_backjob_unpaid_flow = $is_backjob_view && $backjob_charge_type === "WITH_CHARGE" && $payment_status === "PENDING PAYMENT" && $balance > 0;
        $is_backjob_no_charge_flow = $is_backjob_view && $backjob_charge_type === "WITHOUT_CHARGE";
        $is_immediate_full_payment_flow = !$is_quotation_request && $payment_status === "FULLY PAID" && !$is_backjob_no_charge_flow;
        $is_immediate_no_charge_flow = !$is_quotation_request && !$is_backjob_view && $payment_status === "NO CHARGE / WARRANTY";

        if (!in_array($request_branch, $BRANCHES, true)) {
            jobsFlash("error", "Please select a valid branch.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($customer_name === "" && $items_description === "" && $jobs_description === "") {
            jobsFlash("error", "Please enter at least customer name, job service, or job description.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($source !== "" && !in_array($source, $JOB_SOURCES, true)) {
            jobsFlash("error", "Please select a valid source.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        // PATCH 176: enforce required fields server-side per Jobs workspace.
        if ($rr_no === "") {
            jobsFlash("error", $is_backjob_view ? "LWF # (OLD) is required." : "LWF # is required.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($jobs_description === "") {
            jobsFlash("error", "Job Description is required.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($is_backjob_view) {
            if ($lwf_from_no === "") {
                jobsFlash("error", "LWF From # is required for BackJobs.");
                jobsRedirect("submit", true, "", false);
            }
            if ($lwf_to_no === "") {
                jobsFlash("error", "LWF To # is required for BackJobs.");
                jobsRedirect("submit", true, "", false);
            }
            if ($price <= 0) {
                jobsFlash("error", "Estimated / Final Amount is required for BackJobs.");
                jobsRedirect("submit", true, "", false);
            }
            if (!in_array($backjob_charge_type, ["WITH_CHARGE", "WITHOUT_CHARGE"], true)) {
                jobsFlash("error", "Please select With Charge or Without Charge.");
                jobsRedirect("submit", true, "", false);
            }
            if ($backjob_charge_type === "WITH_CHARGE") {
                if ($submitted_initial_payment > $price) {
                    jobsFlash("error", "Paid Amount cannot be higher than the Estimated / Final Amount.");
                    jobsRedirect("submit", true, "", false);
                }
                if ($invoice_no === "") {
                    jobsFlash("error", "Invoice # is required for a BackJob with charge.");
                    jobsRedirect("submit", true, "", false);
                }
            } else {
                $validNoChargeReasons = array_keys(jobsBackJobNoChargeReasonOptions());
                if (!in_array($backjob_no_charge_reason, $validNoChargeReasons, true)) {
                    jobsFlash("error", "Please select a No Charge reason.");
                    jobsRedirect("submit", true, "", false);
                }
                if ($backjob_no_charge_reason === "OTHER" && $backjob_no_charge_note === "") {
                    jobsFlash("error", "Please enter a short note for Other.");
                    jobsRedirect("submit", true, "", false);
                }
            }
        } elseif (!$is_quotation_request) {
            if ($alliance_no === "") {
                jobsFlash("error", "Alliance Number is required for Job Ticket.");
                jobsRedirect("submit", false, "", false);
            }
            if ($payment_status !== "NO CHARGE / WARRANTY" && $invoice_no === "") {
                jobsFlash("error", "Invoice # is required for Job Ticket.");
                jobsRedirect("submit", false, "", false);
            }
            if ($payment_status === "NO CHARGE / WARRANTY") {
                $validNoChargeReasons = array_keys(jobsNoChargeReasonOptions());
                if (!in_array($no_charge_reason, $validNoChargeReasons, true)) {
                    jobsFlash("error", "Please select a No Charge reason.");
                    jobsRedirect("submit", false, "", false);
                }
                if ($no_charge_reason === "OTHER" && $no_charge_note === "") {
                    jobsFlash("error", "Please enter a short note for Other.");
                    jobsRedirect("submit", false, "", false);
                }
            }
        }

        if (!empty($invalid_item_categories)) {
            jobsFlash("error", "Please select a valid Item Category for every Job Service row.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if (!$is_quotation_request && ($goldsmith === "" || !in_array($goldsmith, $GOLDSMITH_OPTIONS, true))) {
            jobsFlash("error", "Please select the Goldsmith workspace: OFAR, OMOA, OBIC (Outsource), OFJI (Stock Control), or SW Asia.");
            jobsRedirect("submit", $is_backjob_view, "", false);
        }

        if (!$is_quotation_request && !$is_backjob_view && $payment_status !== "" && !in_array($payment_status, $PAYMENT_STATUS_OPTIONS, true)) {
            jobsFlash("error", "Please select a valid Status of Payment.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($is_initial_partial_flow) {
            if ($price <= 0) {
                jobsFlash("error", "Final Amount is required for Partial Payment.");
                jobsRedirect("submit", $is_backjob_view);
            }
            if ($initial_payment <= 0 || $initial_payment >= $price) {
                jobsFlash("error", "Partial Payment must be greater than 0 and lower than the Final Amount.");
                jobsRedirect("submit", $is_backjob_view);
            }
            $balance = jobsCalculateBalance($price, $initial_payment);
        }

        if ($item_quantity_number > 50) {
            jobsFlash("error", "Items Quantity can only generate up to 50 Job Service rows at a time.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if (!empty($invalid_job_services)) {
            jobsFlash("error", "Please select at least one valid Job Service for every item.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($item_quantity_number > 0 && count($job_item_service_rows) !== $item_quantity_number) {
            jobsFlash("error", "Please select one Item Category and at least one Job Service for every item quantity.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($rr_no !== "" && !preg_match('/^\d+$/', $rr_no)) {
            jobsFlash("error", "LWF # must contain numbers only.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if (!$is_backjob_view && !$is_quotation_request && $alliance_no !== "" && !preg_match('/^\d+$/', $alliance_no)) {
            jobsFlash("error", "Alliance Number must contain numbers only.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($is_backjob_view && $lwf_from_no !== "" && !preg_match('/^\d+$/', $lwf_from_no)) {
            jobsFlash("error", "LWF From # must contain numbers only.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        if ($is_backjob_view && $lwf_to_no !== "" && !preg_match('/^\d+$/', $lwf_to_no)) {
            jobsFlash("error", "LWF To # must contain numbers only.");
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }

        $has_attachment_upload = isset($_FILES["attachment"])
            && intval($_FILES["attachment"]["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && trim((string)($_FILES["attachment"]["name"] ?? "")) !== "";
        // PATCH 216: every BackJob requires one supporting attachment, regardless of charge type.
        // This is enforced server-side so the requirement cannot be bypassed with a direct request.
        if (!$is_quotation_request && !$has_attachment_upload) {
            jobsFlash("error", $is_backjob_view
                ? "Please attach the BackJob supporting file."
                : "Please attach the Job supporting file before submitting.");
            jobsRedirect("submit", $is_backjob_view, "", false);
        }

        try {
            [$attachment_path, $attachment_name] = jobsUpload("attachment");
        } catch (Exception $e) {
            jobsFlash("error", $e->getMessage());
            jobsRedirect("submit", $is_backjob_view, "", $is_quotation_request);
        }
        $job_prefix = $is_quotation_request ? "QTN" : ($is_backjob_view ? "BJOB" : "JOB");
        $job_no = $job_prefix . "-" . date("YmdHis") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        if ($is_quotation_request && $quotation_submit_action === "draft") {
            $status = "QTN_DRAFT";
            $auto_route_at = null;
            $auto_route_by = "Quotation draft";
        } elseif ($is_quotation_request) {
            $status = "QTN_SENT_TO_SM";
            $auto_route_at = date("Y-m-d H:i:s");
            $auto_route_by = "Sent to Stock Control for approval";
        } else {
            $status = "FOR_GOLDSMITH";
            $auto_route_at = date("Y-m-d H:i:s");
            $auto_route_by = "Direct-routed to selected Goldsmith: " . jobsGoldsmithProcessorLabel($process_goldsmith);
        }
        $due_date_db = $due_date !== "" ? $due_date : null;

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO job_tickets
            (job_no, request_branch, attachment_path, attachment_name, staff_name, concern_type, source, customer_name, contact_no, rr_no, alliance_no, ticket_type, lwf_from_no, lwf_to_no, item_category, item_quantity, items_description, jobs_description, code_services, option_resize, size_from, size_to, goldsmith, process_goldsmith, gold_use, due_date, price, payment_status, initial_payment, balance, invoice_no, status, sm_date_received, sm_received_by, created_by, created_by_email, updated_by, updated_by_email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "ssssssssssssssssssssssssssdsddssssisis",
            $job_no,
            $request_branch,
            $attachment_path,
            $attachment_name,
            $staff_name,
            $concern_type,
            $source,
            $customer_name,
            $contact_no,
            $rr_no,
            $alliance_no,
            $ticket_type,
            $lwf_from_no,
            $lwf_to_no,
            $item_category,
            $item_quantity,
            $items_description,
            $jobs_description,
            $code_services,
            $option_resize,
            $size_from,
            $size_to,
            $goldsmith,
            $process_goldsmith,
            $gold_use,
            $due_date_db,
            $price,
            $payment_status,
            $initial_payment,
            $balance,
            $invoice_no,
            $status,
            $auto_route_at,
            $auto_route_by,
            $user_id,
            $email,
            $user_id,
            $email
        );

        if (mysqli_stmt_execute($stmt)) {
            $job_id = mysqli_insert_id($conn);

            if ($is_backjob_view) {
                $backjobMetaStmt = mysqli_prepare($conn, "UPDATE job_tickets
                    SET backjob_charge_type = ?, backjob_no_charge_reason = NULLIF(?, ''), backjob_no_charge_note = NULLIF(?, '')
                    WHERE id = ?");
                if ($backjobMetaStmt) {
                    mysqli_stmt_bind_param($backjobMetaStmt, "sssi", $backjob_charge_type, $backjob_no_charge_reason, $backjob_no_charge_note, $job_id);
                    mysqli_stmt_execute($backjobMetaStmt);
                    mysqli_stmt_close($backjobMetaStmt);
                }
            } elseif ($is_immediate_no_charge_flow) {
                $noChargeMetaStmt = mysqli_prepare($conn, "UPDATE job_tickets
                    SET no_charge_reason = NULLIF(?, ''), no_charge_note = NULLIF(?, '')
                    WHERE id = ?");
                if ($noChargeMetaStmt) {
                    mysqli_stmt_bind_param($noChargeMetaStmt, "ssi", $no_charge_reason, $no_charge_note, $job_id);
                    mysqli_stmt_execute($noChargeMetaStmt);
                    mysqli_stmt_close($noChargeMetaStmt);
                }
            }

            if ($job_services_breakdown !== "") {
                $breakdownStmt = mysqli_prepare($conn, "UPDATE job_tickets SET job_services_breakdown = ? WHERE id = ?");
                mysqli_stmt_bind_param($breakdownStmt, "si", $job_services_breakdown, $job_id);
                mysqli_stmt_execute($breakdownStmt);
            }

            if ($is_initial_partial_flow) {
                $verificationStmt = mysqli_prepare($conn, "UPDATE job_tickets SET billing_status = 'FOR VERIFICATION', audit_status = 'NOT REQUIRED', partial_payment_stage = 'FIRST_PAYMENT_VERIFICATION' WHERE id = ?");
                mysqli_stmt_bind_param($verificationStmt, "i", $job_id);
                mysqli_stmt_execute($verificationStmt);
                mysqli_stmt_close($verificationStmt);
            } elseif ($is_immediate_full_payment_flow || $is_immediate_no_charge_flow) {
                $verificationStmt = mysqli_prepare($conn, "UPDATE job_tickets SET billing_status = 'FOR VERIFICATION', audit_status = 'NOT REQUIRED' WHERE id = ?");
                if ($verificationStmt) {
                    mysqli_stmt_bind_param($verificationStmt, "i", $job_id);
                    mysqli_stmt_execute($verificationStmt);
                    mysqli_stmt_close($verificationStmt);
                }
            } elseif ($is_backjob_unpaid_flow) {
                // No payment yet: Goldsmith may work, then the ticket returns to Branch for collection.
                $unpaidStmt = mysqli_prepare($conn, "UPDATE job_tickets SET billing_status = 'WAITING FOR BRANCH PAYMENT', audit_status = 'NOT REQUIRED', partial_payment_stage = 'SM_PROCESSING' WHERE id = ?");
                if ($unpaidStmt) {
                    mysqli_stmt_bind_param($unpaidStmt, "i", $job_id);
                    mysqli_stmt_execute($unpaidStmt);
                    mysqli_stmt_close($unpaidStmt);
                }
            } elseif ($is_backjob_no_charge_flow) {
                // Without Charge skips Billing payment verification.
                $noChargeStmt = mysqli_prepare($conn, "UPDATE job_tickets SET billing_status = 'NO CHARGE / WARRANTY', audit_status = 'NOT REQUIRED', partial_payment_stage = NULL WHERE id = ?");
                if ($noChargeStmt) {
                    mysqli_stmt_bind_param($noChargeStmt, "i", $job_id);
                    mysqli_stmt_execute($noChargeStmt);
                    mysqli_stmt_close($noChargeStmt);
                }
            }

            $createAction = $is_quotation_request ? "CREATE_QUOTATION" : ($is_backjob_view ? "CREATE_BACKJOB" : "CREATE_JOB");
            if ($is_quotation_request) {
                $createDetails = ($status === "QTN_DRAFT" ? "Quotation saved as draft." : "Quotation sent to Stock Control for approval.") . " Job Services: " . ($items_description ?: "-");
                $createLabel = "Quotation";
            } else {
                if ($is_backjob_no_charge_flow) {
                    $createDetails = "BackJob submitted Without Charge (" . jobsBackJobNoChargeReasonLabel($backjob_no_charge_reason) . "). Routed directly to " . jobsGoldsmithProcessorLabel($process_goldsmith) . "; Billing payment verification is not required. Job Services: " . ($items_description ?: "-");
                } elseif ($is_backjob_unpaid_flow) {
                    $createDetails = "BackJob submitted With Charge and no payment yet. Routed directly to " . jobsGoldsmithProcessorLabel($process_goldsmith) . "; the Branch will collect payment after Goldsmith completion. Balance: PHP " . number_format($balance, 2) . ". Job Services: " . ($items_description ?: "-");
                } else {
                    $createDetails = $is_initial_partial_flow
                        ? ($is_backjob_view ? "BackJob" : "Branch Job Ticket") . " submitted with Partial Payment. Routed to the selected Goldsmith; first payment is queued for Billing verification. Balance: PHP " . number_format($balance, 2) . ". Job Services: " . ($items_description ?: "-")
                        : ($is_immediate_full_payment_flow
                            ? ($is_backjob_view ? "BackJob" : "Branch Job Ticket") . " submitted Fully Paid. Billing verification and Goldsmith processing started in parallel. Job Services: " . ($items_description ?: "-")
                            : ($is_immediate_no_charge_flow
                                ? "Branch Job Ticket submitted No Charge (" . jobsNoChargeReasonLabel($no_charge_reason) . "). Billing confirmation and Goldsmith processing started in parallel. Reference value: PHP " . number_format($price, 2) . ". Job Services: " . ($items_description ?: "-")
                                : ($is_backjob_view ? "BackJob" : "Branch job ticket") . " routed directly to " . jobsGoldsmithProcessorLabel($process_goldsmith) . ". Job Services: " . ($items_description ?: "-")));
                }
                $createLabel = $is_backjob_view ? "BackJob" : "Job ticket";
            }
            jobsLog($conn, $job_id, $job_no, $createAction, "", $status, $createDetails, $user_id, $email);
            if ($is_quotation_request) {
                jobsFlash("success", $status === "QTN_DRAFT"
                    ? "Quotation saved as draft: " . $job_no
                    : "Quotation sent to Stock Control for approval: " . $job_no);
            } else {
                if ($is_backjob_no_charge_flow) {
                    jobsFlash("success", "BackJob created Without Charge and routed to " . jobsGoldsmithProcessorLabel($process_goldsmith) . ". Billing payment verification is skipped: " . $job_no);
                } elseif ($is_backjob_unpaid_flow) {
                    jobsFlash("success", "BackJob created and routed to " . jobsGoldsmithProcessorLabel($process_goldsmith) . ". Payment will be collected after Goldsmith completion: " . $job_no);
                } else {
                    jobsFlash("success", $is_initial_partial_flow
                        ? $createLabel . " created and routed to " . jobsGoldsmithProcessorLabel($process_goldsmith) . "; first payment is queued for Billing verification: " . $job_no
                        : ($is_immediate_full_payment_flow
                            ? $createLabel . " created. Billing verification and Goldsmith processing started together: " . $job_no
                            : ($is_immediate_no_charge_flow
                                ? $createLabel . " created as No Charge. Billing confirmation and Goldsmith processing started together: " . $job_no
                                : $createLabel . " created and routed to " . jobsGoldsmithProcessorLabel($process_goldsmith) . ": " . $job_no)));
                }
            }
        } else {
            jobsFlash("error", "Failed to create job ticket: " . mysqli_error($conn));
        }

        if ($is_quotation_request) {
            $redirectMode = $is_branch ? "my_jobs" : ($status === "QTN_DRAFT" ? "dashboard" : "pending");
        } else {
            $redirectMode = $is_branch ? "my_jobs" : "in_progress";
        }
        jobsRedirect($redirectMode, $is_backjob_view, "", $is_quotation_request);
    }


    if ($action === "send_quotation_to_sm" && ($is_branch || $is_sm || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $job = getJobTicket($conn, $job_id);
        if (!$job || !jobsIsQuotationType($job["ticket_type"] ?? "")) {
            jobsFlash("error", "Quotation not found.");
            jobsRedirect("my_jobs", false, "", true);
        }
        if ($is_branch && strtoupper($job["request_branch"] ?? "") !== $branch) {
            jobsFlash("error", "You can only send your branch quotation.");
            jobsRedirect("my_jobs", false, "", true);
        }
        if (strtoupper($job["status"] ?? "") !== "QTN_DRAFT") {
            jobsFlash("error", "Only draft quotations can be sent to Stock Control.");
            jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
        }

        $now = date("Y-m-d H:i:s");
        $sentBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $stmt = mysqli_prepare($conn, "UPDATE job_tickets SET status = 'QTN_SENT_TO_SM', goldsmith = '', process_goldsmith = '', sm_date_received = ?, sm_received_by = ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ssisi", $now, $sentBy, $user_id, $email, $job_id);
        if (mysqli_stmt_execute($stmt)) {
            jobsLog($conn, $job_id, $job["job_no"], "SEND_QUOTATION_FOR_APPROVAL", $job["status"], "QTN_SENT_TO_SM", "Quotation sent to Stock Control for approval.", $user_id, $email);
            jobsFlash("success", "Quotation sent to Stock Control for approval: " . $job["job_no"]);
        } else {
            jobsFlash("error", "Failed to send quotation for approval.");
        }
        jobsRedirect($is_branch ? "my_jobs" : "pending", false, "job_id=" . $job_id, true);
    }

    if ($action === "quotation_decision" && ($is_sm || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $decision = strtoupper(trim((string)($_POST["decision"] ?? "")));
        $remarks = trim((string)($_POST["quotation_remarks"] ?? ""));
        $job = getJobTicket($conn, $job_id);
        if (!$job || !jobsIsQuotationType($job["ticket_type"] ?? "")) {
            jobsFlash("error", "Quotation not found.");
            jobsRedirect("dashboard", false, "", true);
        }
        if (strtoupper($job["status"] ?? "") !== "QTN_SENT_TO_SM") {
            jobsFlash("error", "Only quotations waiting for Stock Control approval can be approved or returned.");
            jobsRedirect("dashboard", false, "job_id=" . $job_id, true);
        }
        if ($decision === "CATEGORY_CORRECTION") $decision = "CORRECTION";
        if (!in_array($decision, ["APPROVED", "CORRECTION", "DECLINED"], true)) {
            jobsFlash("error", "Please select a valid quotation decision.");
            jobsRedirect("pending", false, "job_id=" . $job_id, true);
        }
        if (in_array($decision, ["CORRECTION", "DECLINED"], true) && $remarks === "") {
            jobsFlash("error", "Please add a reason when returning a quotation.");
            jobsRedirect("pending", false, "job_id=" . $job_id, true);
        }

        $newStatus = $decision === "APPROVED" ? "QTN_APPROVED" : ($decision === "CORRECTION" ? "QTN_CATEGORY_CORRECTION" : "QTN_DECLINED");
        $now = date("Y-m-d H:i:s");
        $approvedBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $stmt = mysqli_prepare($conn, "UPDATE job_tickets SET status = ?, quotation_approved_by = ?, quotation_approved_at = ?, quotation_remarks = ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ssssisi", $newStatus, $approvedBy, $now, $remarks, $user_id, $email, $job_id);
        if (mysqli_stmt_execute($stmt)) {
            jobsLog($conn, $job_id, $job["job_no"], "QUOTATION_" . $decision, $job["status"], $newStatus, $remarks ?: ("Quotation " . strtolower($decision) . " by Stock Control."), $user_id, $email);
            if ($decision === "APPROVED") {
                jobsFlash("success", "Quotation approved. It is now back to the originating Branch and ready to convert to Job.");
            } elseif ($decision === "CORRECTION") {
                jobsFlash("success", "Quotation returned to Branch for correction: " . $job["job_no"]);
            } else {
                jobsFlash("success", "Quotation returned to Branch: " . $job["job_no"]);
            }
        } else {
            jobsFlash("error", "Failed to update quotation decision.");
        }
        jobsRedirect($decision === "DECLINED" ? "completed" : "pending", false, "", true);
    }

    if (in_array($action, ["quotation_correction_update", "quotation_category_correction"], true) && ($is_branch || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $job = getJobTicket($conn, $job_id);
        if (!$job || !jobsIsQuotationType($job["ticket_type"] ?? "")) {
            jobsFlash("error", "Quotation not found.");
            jobsRedirect("my_jobs", false, "", true);
        }
        if ($is_branch && strtoupper((string)($job["request_branch"] ?? "")) !== $branch) {
            jobsFlash("error", "You can only correct your branch quotation.");
            jobsRedirect("my_jobs", false, "", true);
        }
        if (strtoupper((string)($job["status"] ?? "")) !== "QTN_CATEGORY_CORRECTION") {
            jobsFlash("error", "This quotation is not waiting for correction.");
            jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
        }

        $staff_name = trim((string)($_POST["staff_name"] ?? ""));
        $customer_name = trim((string)($_POST["customer_name"] ?? ""));
        $contact_no = trim((string)($_POST["contact_no"] ?? ""));
        $rr_no = preg_replace('/\D+/', '', trim((string)($_POST["rr_no"] ?? "")));
        $item_quantity = preg_replace('/\D+/', '', trim((string)($_POST["item_quantity"] ?? "")));
        $item_quantity_number = intval($item_quantity);
        $jobs_description = trim((string)($_POST["jobs_description"] ?? ""));
        $size_from = trim((string)($_POST["size_from"] ?? ""));
        $size_to = trim((string)($_POST["size_to"] ?? ""));
        $gold_use = trim((string)($_POST["gold_use"] ?? ""));
        $due_date = trim((string)($_POST["due_date"] ?? ""));
        $price = max(0, floatval($_POST["price"] ?? 0));

        if ($rr_no === "") {
            jobsFlash("error", "LWF # is required.");
            jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
        }
        if ($item_quantity_number < 1 || $item_quantity_number > 50) {
            jobsFlash("error", "Items Quantity must be between 1 and 50.");
            jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
        }
        if ($jobs_description === "") {
            jobsFlash("error", "Job Description is required.");
            jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
        }

        [$job_item_service_rows, $invalid_item_categories, $invalid_job_services] = jobsParseItemServiceRows(
            $_POST["job_service_categories"] ?? [],
            $_POST["job_services"] ?? [],
            $OCAMPOS_ITEM_CATEGORIES,
            $JOB_SERVICE_OPTIONS,
            ""
        );
        if (!empty($invalid_item_categories) || !empty($invalid_job_services) || count($job_item_service_rows) !== $item_quantity_number) {
            jobsFlash("error", "Please select one valid Item Category and at least one Job Service for every item.");
            jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
        }

        $job_service_lines = jobsFlattenItemServices($job_item_service_rows);
        $item_category = jobsItemCategorySummary($job_item_service_rows, "");
        $items_description = jobsServiceSummary($job_service_lines);
        $job_services_breakdown = jobsServiceBreakdown($job_item_service_rows);
        $attachment_path = (string)($job["attachment_path"] ?? "");
        $attachment_name = (string)($job["attachment_name"] ?? "");
        $has_attachment_upload = isset($_FILES["attachment"])
            && intval($_FILES["attachment"]["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && trim((string)($_FILES["attachment"]["name"] ?? "")) !== "";
        if ($has_attachment_upload) {
            try {
                [$attachment_path, $attachment_name] = jobsUpload("attachment");
            } catch (Exception $e) {
                jobsFlash("error", $e->getMessage());
                jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
            }
        }

        $due_date_db = $due_date !== "" ? $due_date : null;
        $now = date("Y-m-d H:i:s");
        $stmt = mysqli_prepare($conn, "UPDATE job_tickets SET staff_name=?, customer_name=?, contact_no=?, rr_no=?, item_category=?, item_quantity=?, items_description=?, job_services_breakdown=?, jobs_description=?, size_from=?, size_to=?, gold_use=?, due_date=?, price=?, attachment_path=?, attachment_name=?, status='QTN_SENT_TO_SM', sm_date_received=?, updated_by=?, updated_by_email=? WHERE id=?");
        mysqli_stmt_bind_param($stmt, "sssssssssssssdsssisi", $staff_name, $customer_name, $contact_no, $rr_no, $item_category, $item_quantity, $items_description, $job_services_breakdown, $jobs_description, $size_from, $size_to, $gold_use, $due_date_db, $price, $attachment_path, $attachment_name, $now, $user_id, $email, $job_id);
        if (mysqli_stmt_execute($stmt)) {
            $detail = "Quotation details corrected by Branch and resubmitted to Stock Control.";
            jobsLog($conn, $job_id, $job["job_no"], "CORRECT_QUOTATION_DETAILS", "QTN_CATEGORY_CORRECTION", "QTN_SENT_TO_SM", $detail, $user_id, $email);
            jobsFlash("success", "Quotation updated and resubmitted to Stock Control: " . $job["job_no"]);
        } else {
            jobsFlash("error", "Failed to save the quotation corrections.");
        }
        jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
    }

    if ($action === "quotation_client_decision" && ($is_branch || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        jobsFlash("error", "Client confirmation is no longer a separate step. Open the approved quotation and convert it directly to Job.");
        jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $job_id, true);
    }

    if ($action === "cancel_quotation" && ($is_branch || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $reason = strtoupper(trim((string)($_POST["cancel_reason"] ?? "")));
        $note = trim((string)($_POST["cancel_note"] ?? ""));
        $allowedReasons = ["CLIENT_CANCELLED", "PRICE_NOT_ACCEPTED", "NO_RESPONSE", "DUPLICATE", "OTHER"];
        $allowedStatuses = ["QTN_DRAFT", "QTN_SENT_TO_SM", "QTN_CATEGORY_CORRECTION", "QTN_APPROVED", "QTN_CLIENT_APPROVED"];
        $quotation = getJobTicket($conn, $job_id);

        if (!$quotation || !jobsIsQuotationType($quotation["ticket_type"] ?? "")) {
            jobsFlash("error", "Quotation not found.");
            jobsRedirect($is_branch ? "my_jobs" : "dashboard", false, "", true);
        }
        if ($is_branch && strtoupper((string)($quotation["request_branch"] ?? "")) !== $branch) {
            jobsFlash("error", "You can only cancel your branch quotation.");
            jobsRedirect("my_jobs", false, "job_id=" . $job_id, true);
        }

        $currentStatus = strtoupper(trim((string)($quotation["status"] ?? "")));
        if ($currentStatus === "QTN_CONVERTED" || intval($quotation["converted_job_id"] ?? 0) > 0 || trim((string)($quotation["converted_job_no"] ?? "")) !== "") {
            $convertedNo = trim((string)($quotation["converted_job_no"] ?? ""));
            jobsFlash("error", "This quotation is already converted" . ($convertedNo !== "" ? " to " . $convertedNo : "") . ". Use the Job record for any cancellation request.");
            jobsRedirect($is_branch ? "completed" : "dashboard", false, "job_id=" . $job_id, true);
        }
        if (!in_array($currentStatus, $allowedStatuses, true)) {
            jobsFlash("error", "This quotation can no longer be cancelled.");
            jobsRedirect($is_branch ? "my_jobs" : "dashboard", false, "job_id=" . $job_id, true);
        }
        if (!in_array($reason, $allowedReasons, true)) {
            jobsFlash("error", "Please select a cancellation reason.");
            jobsRedirect($is_branch ? "my_jobs" : "dashboard", false, "job_id=" . $job_id, true);
        }
        $now = date("Y-m-d H:i:s");
        $cancelledBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        // PATCH 296: make cancellation atomic so a quotation cannot be cancelled if it
        // was converted to a Job by another request between the screen check and submit.
        $stmt = mysqli_prepare($conn, "UPDATE job_tickets SET status = 'CANCELLED', quotation_cancel_reason = ?, quotation_cancel_note = ?, quotation_cancelled_by = ?, quotation_cancelled_at = ?, quotation_previous_status = ?, updated_by = ?, updated_by_email = ? WHERE id = ? AND status IN ('QTN_DRAFT','QTN_SENT_TO_SM','QTN_CATEGORY_CORRECTION','QTN_APPROVED','QTN_CLIENT_APPROVED') AND (converted_job_id IS NULL OR converted_job_id = 0) AND COALESCE(converted_job_no, '') = ''");
        mysqli_stmt_bind_param($stmt, "sssssisi", $reason, $note, $cancelledBy, $now, $currentStatus, $user_id, $email, $job_id);
        if (mysqli_stmt_execute($stmt)) {
            if (mysqli_stmt_affected_rows($stmt) > 0) {
                $details = "Reason: " . jobsQuotationCancelReasonLabel($reason) . ($note !== "" ? ". Note: " . $note : "");
                jobsLog($conn, $job_id, $quotation["job_no"], "CANCEL_QUOTATION", $currentStatus, "CANCELLED", $details, $user_id, $email);
                jobsFlash("success", "Quotation cancelled successfully.");
            } else {
                jobsFlash("error", "This quotation changed before the cancellation was completed. Please refresh and check its current status.");
            }
        } else {
            jobsFlash("error", "Failed to cancel quotation.");
        }
        jobsRedirect("completed", false, "job_id=" . $job_id, true);
    }

    if ($action === "restore_quotation" && $is_admin) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $quotation = getJobTicket($conn, $job_id);
        if (!$quotation || !jobsIsQuotationType($quotation["ticket_type"] ?? "") || strtoupper((string)($quotation["status"] ?? "")) !== "CANCELLED") {
            jobsFlash("error", "Cancelled quotation not found.");
            jobsRedirect("completed", false, "", true);
        }
        if (intval($quotation["converted_job_id"] ?? 0) > 0 || trim((string)($quotation["converted_job_no"] ?? "")) !== "") {
            jobsFlash("error", "Converted quotations cannot be restored.");
            jobsRedirect("completed", false, "job_id=" . $job_id, true);
        }

        $restoreStatus = strtoupper(trim((string)($quotation["quotation_previous_status"] ?? "")));
        if (!in_array($restoreStatus, ["QTN_DRAFT", "QTN_SENT_TO_SM", "QTN_CATEGORY_CORRECTION", "QTN_APPROVED", "QTN_CLIENT_APPROVED"], true)) {
            $restoreStatus = "QTN_DRAFT";
        }
        $stmt = mysqli_prepare($conn, "UPDATE job_tickets SET status = ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "sisi", $restoreStatus, $user_id, $email, $job_id);
        if (mysqli_stmt_execute($stmt)) {
            jobsLog($conn, $job_id, $quotation["job_no"], "RESTORE_QUOTATION", "CANCELLED", $restoreStatus, "Cancelled quotation restored by Admin.", $user_id, $email);
            jobsFlash("success", "Quotation restored: " . $quotation["job_no"]);
        } else {
            jobsFlash("error", "Failed to restore quotation.");
        }
        jobsRedirect("dashboard", false, "job_id=" . $job_id, true);
    }

    if ($action === "convert_quotation" && $is_sm && !$is_admin) {
        jobsFlash("error", "Stock Control can approve or return quotations only. The originating Branch converts approved quotations to Job.");
        jobsRedirect("pending", false, "", true);
    }

    if ($action === "convert_quotation" && ($is_branch || $is_admin)) {
        $quotation_id = intval($_POST["job_id"] ?? 0);
        $quotation = getJobTicket($conn, $quotation_id);
        if (!$quotation || !jobsIsQuotationType($quotation["ticket_type"] ?? "")) {
            jobsFlash("error", "Quotation not found.");
            jobsRedirect("my_jobs", false, "", true);
        }
        if ($is_branch && strtoupper($quotation["request_branch"] ?? "") !== $branch) {
            jobsFlash("error", "You can only convert your branch quotation.");
            jobsRedirect("my_jobs", false, "", true);
        }
        if (!in_array(strtoupper($quotation["status"] ?? ""), ["QTN_APPROVED", "QTN_CLIENT_APPROVED"], true)) {
            jobsFlash("error", "Only Stock Control-approved quotations can be converted to Job.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }

        $alliance_no = preg_replace('/\D+/', '', trim((string)($_POST["alliance_no"] ?? "")));
        $code_services = trim((string)($_POST["code_services"] ?? ""));
        $price = max(0, floatval($_POST["price"] ?? ($quotation["price"] ?? 0)));
        $payment_status = jobsNormalizePaymentStatus($_POST["payment_status"] ?? "");
        $initial_payment = max(0, floatval($_POST["paid_amount"] ?? $_POST["initial_payment"] ?? 0));
        if ($payment_status === "FULLY PAID") {
            $initial_payment = $price;
            $balance = 0;
        } elseif ($payment_status === "NO CHARGE / WARRANTY") {
            $initial_payment = 0;
            $balance = 0;
        } else {
            $balance = jobsCalculateBalance($price, $initial_payment);
        }
        $invoice_no = trim((string)($_POST["invoice_no"] ?? ""));
        $no_charge_reason = strtoupper(trim((string)($_POST["no_charge_reason"] ?? "")));
        $no_charge_note = trim((string)($_POST["no_charge_note"] ?? ""));
        $selected_goldsmith = jobsNormalizeGoldsmith($_POST["goldsmith"] ?? "");
        $conversion_due_date = trim((string)($_POST["due_date"] ?? ""));
        $is_converted_partial_flow = $payment_status === "PARTIAL PAYMENT";
        $is_converted_full_payment_flow = $payment_status === "FULLY PAID";
        $is_converted_no_charge_flow = $payment_status === "NO CHARGE / WARRANTY";
        if ($is_converted_no_charge_flow) $invoice_no = "";

        if ($price <= 0) {
            jobsFlash("error", "Final Job Amount is required before creating the Job.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        if (!in_array($payment_status, ["PARTIAL PAYMENT", "FULLY PAID", "NO CHARGE / WARRANTY"], true)) {
            jobsFlash("error", "Please select Partial Payment, Fully Paid, or No Charge.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }

        if ($is_converted_partial_flow) {
            if ($initial_payment <= 0 || $initial_payment >= $price) {
                jobsFlash("error", "Partial Payment must be greater than 0 and lower than the Final Job Amount.");
                jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
            }
            $balance = jobsCalculateBalance($price, $initial_payment);
        }

        if ($code_services === "") {
            jobsFlash("error", "Please enter the Code of Services before creating the Job.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        if (strlen($code_services) > 160) {
            jobsFlash("error", "Code of Services must be 160 characters or fewer.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        if ($selected_goldsmith === "" || !in_array($selected_goldsmith, $GOLDSMITH_OPTIONS, true)) {
            jobsFlash("error", "Please select the Goldsmith workspace for the new Job.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        if ($alliance_no === "") {
            jobsFlash("error", "Alliance Number is required when converting an approved quotation to Job.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        if (!$is_converted_no_charge_flow && $invoice_no === "") {
            jobsFlash("error", "Invoice # is required when converting an approved quotation to Job.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        if ($is_converted_no_charge_flow) {
            $validNoChargeReasons = array_keys(jobsNoChargeReasonOptions());
            if (!in_array($no_charge_reason, $validNoChargeReasons, true)) {
                jobsFlash("error", "Please select a No Charge reason.");
                jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
            }
            if ($no_charge_reason === "OTHER" && $no_charge_note === "") {
                jobsFlash("error", "Please enter a short note for Other.");
                jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
            }
        }
        if ($alliance_no !== "" && !preg_match('/^\d+$/', $alliance_no)) {
            jobsFlash("error", "Alliance Number must contain numbers only.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        try {
            [$conversion_attachment_path, $conversion_attachment_name] = jobsUpload("conversion_attachment");
        } catch (Exception $e) {
            jobsFlash("error", $e->getMessage());
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
        if (($is_converted_partial_flow || $is_converted_full_payment_flow) && $conversion_attachment_path === "") {
            jobsFlash("error", $is_converted_full_payment_flow
                ? "Please attach the Fully Paid receipt before converting the quotation to Job."
                : "Please attach the first-payment receipt before converting the quotation to Job.");
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }

        $new_job_no = "JOB-" . date("YmdHis") . "-" . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $new_ticket_type = "JOB";
        $status = "FOR_GOLDSMITH";
        $now = date("Y-m-d H:i:s");
        $convertedBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $source = "QUOTATION";
        $source_quotation_id = intval($quotation["id"]);
        $source_quotation_no = (string)($quotation["job_no"] ?? "");
        $due_date_db = $conversion_due_date !== "" ? $conversion_due_date : (!empty($quotation["due_date"]) ? $quotation["due_date"] : null);
        $q_request_branch = (string)($quotation["request_branch"] ?? "");
        $q_attachment_path = $conversion_attachment_path !== "" ? $conversion_attachment_path : (string)($quotation["attachment_path"] ?? "");
        $q_attachment_name = $conversion_attachment_name !== "" ? $conversion_attachment_name : (string)($quotation["attachment_name"] ?? "");
        $q_staff_name = (string)($quotation["staff_name"] ?? "");
        $q_concern_type = (string)($quotation["concern_type"] ?? "");
        $q_customer_name = (string)($quotation["customer_name"] ?? "");
        $q_contact_no = (string)($quotation["contact_no"] ?? "");
        $q_rr_no = (string)($quotation["rr_no"] ?? "");
        $q_lwf_from_no = (string)($quotation["lwf_from_no"] ?? "");
        $q_lwf_to_no = (string)($quotation["lwf_to_no"] ?? "");
        $q_item_category = (string)($quotation["item_category"] ?? "");
        $q_item_quantity = (string)($quotation["item_quantity"] ?? "");
        $q_items_description = (string)($quotation["items_description"] ?? "");
        $q_job_services_breakdown = (string)($quotation["job_services_breakdown"] ?? "");
        $q_jobs_description = (string)($quotation["jobs_description"] ?? "");
        $q_code_services = $code_services;
        $q_option_resize = (string)($quotation["option_resize"] ?? "");
        $q_size_from = (string)($quotation["size_from"] ?? "");
        $q_size_to = (string)($quotation["size_to"] ?? "");
        $q_goldsmith = $selected_goldsmith;
        $q_process_goldsmith = $selected_goldsmith;
        $q_gold_use = (string)($quotation["gold_use"] ?? "");

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO job_tickets
            (job_no, request_branch, attachment_path, attachment_name, staff_name, concern_type, source, customer_name, contact_no, rr_no, alliance_no, ticket_type, lwf_from_no, lwf_to_no, item_category, item_quantity, items_description, job_services_breakdown, jobs_description, code_services, option_resize, size_from, size_to, goldsmith, process_goldsmith, gold_use, due_date, price, payment_status, initial_payment, balance, invoice_no, status, sm_date_received, sm_received_by, source_quotation_id, source_quotation_no, created_by, created_by_email, updated_by, updated_by_email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "sssssssssssssssssssssssssssdsddssssisisis",
            $new_job_no,
            $q_request_branch,
            $q_attachment_path,
            $q_attachment_name,
            $q_staff_name,
            $q_concern_type,
            $source,
            $q_customer_name,
            $q_contact_no,
            $q_rr_no,
            $alliance_no,
            $new_ticket_type,
            $q_lwf_from_no,
            $q_lwf_to_no,
            $q_item_category,
            $q_item_quantity,
            $q_items_description,
            $q_job_services_breakdown,
            $q_jobs_description,
            $q_code_services,
            $q_option_resize,
            $q_size_from,
            $q_size_to,
            $q_goldsmith,
            $q_process_goldsmith,
            $q_gold_use,
            $due_date_db,
            $price,
            $payment_status,
            $initial_payment,
            $balance,
            $invoice_no,
            $status,
            $now,
            $convertedBy,
            $source_quotation_id,
            $source_quotation_no,
            $user_id,
            $email,
            $user_id,
            $email
        );

        if (mysqli_stmt_execute($stmt)) {
            $new_job_id = mysqli_insert_id($conn);

            if ($is_converted_no_charge_flow) {
                $noChargeMetaStmt = mysqli_prepare($conn, "UPDATE job_tickets SET no_charge_reason = NULLIF(?, ''), no_charge_note = NULLIF(?, '') WHERE id = ?");
                if ($noChargeMetaStmt) {
                    mysqli_stmt_bind_param($noChargeMetaStmt, "ssi", $no_charge_reason, $no_charge_note, $new_job_id);
                    mysqli_stmt_execute($noChargeMetaStmt);
                    mysqli_stmt_close($noChargeMetaStmt);
                }
            }

            if ($is_converted_partial_flow) {
                $verificationStmt = mysqli_prepare($conn, "UPDATE job_tickets SET billing_status = 'FOR VERIFICATION', audit_status = 'NOT REQUIRED', partial_payment_stage = 'FIRST_PAYMENT_VERIFICATION' WHERE id = ?");
                mysqli_stmt_bind_param($verificationStmt, "i", $new_job_id);
                mysqli_stmt_execute($verificationStmt);
            } elseif ($is_converted_full_payment_flow || $is_converted_no_charge_flow) {
                $verificationStmt = mysqli_prepare($conn, "UPDATE job_tickets SET billing_status = 'FOR VERIFICATION', audit_status = 'NOT REQUIRED' WHERE id = ?");
                if ($verificationStmt) {
                    mysqli_stmt_bind_param($verificationStmt, "i", $new_job_id);
                    mysqli_stmt_execute($verificationStmt);
                    mysqli_stmt_close($verificationStmt);
                }
            }

            $updateStmt = mysqli_prepare($conn, "UPDATE job_tickets SET status = 'QTN_CONVERTED', converted_job_id = ?, converted_job_no = ?, converted_at = ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
            mysqli_stmt_bind_param($updateStmt, "issisi", $new_job_id, $new_job_no, $now, $user_id, $email, $quotation_id);
            mysqli_stmt_execute($updateStmt);

            jobsLog($conn, $quotation_id, $quotation["job_no"], "CONVERT_QUOTATION_TO_JOB", $quotation["status"], "QTN_CONVERTED", "Converted to Job " . $new_job_no, $user_id, $email);
            $convertedDetails = "Created from Quotation " . $quotation["job_no"]
                . ($is_converted_partial_flow
                    ? ". First Partial Payment queued for Billing verification while Goldsmith processing may continue."
                    : ($is_converted_full_payment_flow
                        ? ". Fully Paid verification and Goldsmith processing started in parallel."
                        : ($is_converted_no_charge_flow ? ". No Charge confirmation and Goldsmith processing started in parallel. Reason: " . jobsNoChargeReasonLabel($no_charge_reason) . "." : ".")));
            jobsLog($conn, $new_job_id, $new_job_no, "CREATE_JOB_FROM_QUOTATION", "", $status, $convertedDetails, $user_id, $email);
            jobsFlash("success", $is_converted_partial_flow
                ? "Quotation converted to Job. First Partial Payment is now queued for Billing verification: " . $new_job_no
                : ($is_converted_full_payment_flow
                    ? "Quotation converted to Job. Billing verification and Goldsmith processing started together: " . $new_job_no
                    : ($is_converted_no_charge_flow
                        ? "Quotation converted to No Charge Job. Billing confirmation and Goldsmith processing started together: " . $new_job_no
                        : "Quotation converted to Job: " . $new_job_no)));
            jobsRedirect($is_branch ? "my_jobs" : "dashboard", false, "job_id=" . $new_job_id, false);
        } else {
            jobsFlash("error", "Failed to convert quotation to Job: " . mysqli_error($conn));
            jobsRedirect($is_branch ? "for_receive" : "in_progress", false, "job_id=" . $quotation_id, true);
        }
    }

    if ($action === "sm_update" && ($is_sm || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $next_status = strtoupper(trim($_POST["next_status"] ?? ""));
        $goldsmith_completion_date = trim($_POST["goldsmith_completion_date"] ?? "");
        $process_goldsmith = jobsNormalizeGoldsmith($_POST["process_goldsmith"] ?? "");
        $release_raw_material = trim($_POST["release_raw_material"] ?? "");
        $jobs_status_goldsmith = trim($_POST["jobs_status_goldsmith"] ?? "");
        $sm_remarks = trim($_POST["sm_remarks"] ?? "");

        if (!in_array($next_status, $JOB_STATUSES, true)) {
            jobsFlash("error", "Invalid job status.");
            header("Location: jobs_ticketing.php");
            exit;
        }

        if ($process_goldsmith !== "" && !in_array($process_goldsmith, $PROCESS_GOLDSMITH_OPTIONS, true)) {
            jobsFlash("error", "Please select a valid Process Goldsmith option.");
            header("Location: jobs_ticketing.php?view=" . $job_id);
            exit;
        }

        $job = getJobTicket($conn, $job_id);
        if (!$job) {
            jobsFlash("error", "Job ticket not found.");
            header("Location: jobs_ticketing.php");
            exit;
        }

        $old_status = $job["status"];
        $smIsBackJob = jobsIsBackJobType($job["ticket_type"] ?? "JOB");
        $smRecordLabel = $smIsBackJob ? "BackJob" : "Job";
        $now = date("Y-m-d H:i:s");
        $userLabel = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $goldsmith_completion_date_db = $goldsmith_completion_date !== "" ? $goldsmith_completion_date : null;
        $partialPaymentStage = jobsPartialPaymentStage($job);

        if ($next_status === "RELEASED_TO_BRANCH" && jobsIsRegularPartialPaymentFlow($job) && !in_array($partialPaymentStage, ["SM_PROCESSING", "READY_FOR_SM_RELEASE"], true)) {
            jobsFlash("error", "This Partial Payment " . $smRecordLabel . " is not yet allowed to leave the selected Goldsmith stage.");
            header("Location: " . jobsModeUrl("in_progress", $smIsBackJob, "job_id=" . $job_id));
            exit;
        }

        if ($next_status === "RELEASED_TO_BRANCH" && $partialPaymentStage === "SM_PROCESSING" && floatval($job["balance"] ?? 0) > 0) {
            $waitingStatus = "WAITING_FINAL_PAYMENT";
            $waitingRemarks = $sm_remarks !== "" ? $sm_remarks : "Goldsmith processing complete. Waiting for Branch to collect and report the final payment.";
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE job_tickets
                 SET status = ?, partial_payment_stage = 'WAITING_FINAL_PAYMENT',
                     goldsmith_completion_date = COALESCE(?, goldsmith_completion_date),
                     process_goldsmith = COALESCE(NULLIF(?, ''), process_goldsmith),
                     release_raw_material = COALESCE(NULLIF(?, ''), release_raw_material),
                     jobs_status_goldsmith = COALESCE(NULLIF(?, ''), jobs_status_goldsmith),
                     billing_status = 'WAITING FOR BRANCH PAYMENT', audit_status = 'NOT REQUIRED',
                     branch_release_remarks = ?, sm_remarks = CONCAT(COALESCE(sm_remarks,''), '\n', ?),
                     updated_by = ?, updated_by_email = ? WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "sssssssisi", $waitingStatus, $goldsmith_completion_date_db, $process_goldsmith, $release_raw_material, $jobs_status_goldsmith, $waitingRemarks, $sm_remarks, $user_id, $email, $job_id);

            if (mysqli_stmt_execute($stmt)) {
                jobsLog($conn, $job_id, $job["job_no"], "SM_READY_FOR_FINAL_PAYMENT", $old_status, $waitingStatus, $waitingRemarks, $user_id, $email);
                jobsFlash("success", "Goldsmith processing completed. " . $smRecordLabel . " returned to Branch for the remaining payment.");
            } else {
                jobsFlash("error", "Failed to send " . $smRecordLabel . " to Branch final payment: " . mysqli_error($conn));
            }

            header("Location: " . jobsModeUrl("in_progress", $smIsBackJob, "job_id=" . $job_id));
            exit;
        }

        // PATCH 197: SM finishes processing, then Billing is the last internal step.
        // If Billing is already complete and the balance is clear, route directly to Branch.
        if ($next_status === "RELEASED_TO_BRANCH") {
            $remainingBalance = max(0, floatval($job["balance"] ?? 0));
            $isConvertedQuotationJob = jobsIsConvertedQuotationJob($job);
            $isRegularPartialFinalRelease = in_array($partialPaymentStage, ["READY_FOR_SM_RELEASE", "READY_FOR_BRANCH_RELEASE"], true)
                || ($partialPaymentStage === "SM_PROCESSING" && $remainingBalance <= 0 && !empty($job["billing_date"]));
            $needsFinalPayment = $remainingBalance > 0 && jobsPaymentNeedsFollowup($job["payment_status"] ?? "");
            $billingAlreadySettled = !empty($job["billing_date"]) && !$needsFinalPayment;
            $db_status = $billingAlreadySettled ? "FOR_BRANCH_RELEASE" : "FOR_BILLING";
            $billingStatusOnRelease = $billingAlreadySettled
                ? (($job["billing_status"] ?? "") ?: ($job["payment_status"] ?? "FULLY PAID"))
                : ($needsFinalPayment ? "WAITING FOR BRANCH PAYMENT" : "FOR VERIFICATION");
            $auditStatusOnRelease = "NOT REQUIRED";
            $branch_release_remarks = $sm_remarks !== ""
                ? $sm_remarks
                : ($billingAlreadySettled ? "Goldsmith processing completed. Returned to Branch for client release." : ($needsFinalPayment ? "Goldsmith processing completed. Waiting for Branch final payment update." : "Goldsmith processing completed and forwarded to Billing."));

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE job_tickets
                 SET status = ?,
                     goldsmith_completion_date = COALESCE(?, goldsmith_completion_date),
                     process_goldsmith = COALESCE(NULLIF(?, ''), process_goldsmith),
                     release_raw_material = COALESCE(NULLIF(?, ''), release_raw_material),
                     jobs_status_goldsmith = COALESCE(NULLIF(?, ''), jobs_status_goldsmith),
                     sm_date_release = CASE WHEN sm_date_release IS NULL THEN ? ELSE sm_date_release END,
                     branch_release_remarks = COALESCE(NULLIF(?, ''), branch_release_remarks),
                     billing_status = ?,
                     audit_status = ?,
                     sm_remarks = CONCAT(COALESCE(sm_remarks,''), '\n', ?),
                     updated_by = ?, updated_by_email = ?
                 WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "ssssssssssisi", $db_status, $goldsmith_completion_date_db, $process_goldsmith, $release_raw_material, $jobs_status_goldsmith, $now, $branch_release_remarks, $billingStatusOnRelease, $auditStatusOnRelease, $sm_remarks, $user_id, $email, $job_id);

            if (mysqli_stmt_execute($stmt)) {
                if ($isRegularPartialFinalRelease) {
                    $stageStmt = mysqli_prepare($conn, "UPDATE job_tickets SET partial_payment_stage = 'READY_FOR_BRANCH_RELEASE' WHERE id = ?");
                    mysqli_stmt_bind_param($stageStmt, "i", $job_id);
                    mysqli_stmt_execute($stageStmt);
                }
                jobsLog($conn, $job_id, $job["job_no"], "SM_RELEASE_FOR_BRANCH_PAYMENT", $old_status, $db_status, $branch_release_remarks, $user_id, $email);
                jobsFlash("success", $billingAlreadySettled
                    ? "Goldsmith processing completed. " . $smRecordLabel . " is now ready for Branch client release."
                    : ($needsFinalPayment ? "Goldsmith processing completed. Branch must submit the remaining payment for Billing confirmation." : "Goldsmith processing completed. " . $smRecordLabel . " was forwarded to Billing."));
            } else {
                jobsFlash("error", "Failed to release job ticket: " . mysqli_error($conn));
            }

            header("Location: " . jobsModeUrl("for_branch_receive", $smIsBackJob, "job_id=" . $job_id));
            exit;
        }

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE job_tickets
             SET status = ?,
                 sm_date_received = CASE WHEN ? = 'SM_RECEIVED' AND sm_date_received IS NULL THEN ? ELSE sm_date_received END,
                 sm_received_by = CASE WHEN ? = 'SM_RECEIVED' AND (sm_received_by IS NULL OR sm_received_by = '') THEN ? ELSE sm_received_by END,
                 goldsmith_completion_date = COALESCE(?, goldsmith_completion_date),
                 process_goldsmith = COALESCE(NULLIF(?, ''), process_goldsmith),
                 release_raw_material = COALESCE(NULLIF(?, ''), release_raw_material),
                 jobs_status_goldsmith = COALESCE(NULLIF(?, ''), jobs_status_goldsmith),
                 sm_remarks = CONCAT(COALESCE(sm_remarks,''), '\n', ?),
                 updated_by = ?, updated_by_email = ?
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "ssssssssssisi", $next_status, $next_status, $now, $next_status, $userLabel, $goldsmith_completion_date_db, $process_goldsmith, $release_raw_material, $jobs_status_goldsmith, $sm_remarks, $user_id, $email, $job_id);

        if (mysqli_stmt_execute($stmt)) {
            jobsLog($conn, $job_id, $job["job_no"], "SM_UPDATE", $old_status, $next_status, $sm_remarks, $user_id, $email);
            jobsFlash("success", "Job ticket updated to " . jobsDisplayStatus($next_status) . ".");
        } else {
            jobsFlash("error", "Failed to update job ticket: " . mysqli_error($conn));
        }

        header("Location: " . jobsModeUrl($next_status === "FOR_BRANCH_RELEASE" ? "for_branch_receive" : "in_progress", $smIsBackJob, "job_id=" . $job_id));
        exit;
    }

    if ($action === "branch_payment_report" && ($is_branch || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $job = getJobTicket($conn, $job_id);
        if (!$job || jobsIsQuotationType($job["ticket_type"] ?? "")) {
            jobsFlash("error", "Job ticket not found for payment update.");
            header("Location: " . jobsModeUrl("my_jobs", false));
            exit;
        }

        $isJobBackJobForRedirect = jobsIsBackJobType($job["ticket_type"] ?? "JOB");
        $paymentRecordLabel = $isJobBackJobForRedirect ? "BackJob" : "Job";
        $isRegularPartialFinalPayment = jobsIsRegularPartialPaymentFlow($job) && jobsPartialPaymentStage($job) === "WAITING_FINAL_PAYMENT";
        if (!$isRegularPartialFinalPayment) {
            jobsFlash("error", "This " . $paymentRecordLabel . " is not currently waiting for a client payment.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if ($is_branch && strtoupper($job["request_branch"] ?? "") !== $branch) {
            jobsFlash("error", "You can only report payment for your branch record.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect));
            exit;
        }

        $amount = max(0, floatval($_POST["payment_amount"] ?? 0));
        // Partial-payment second receipt uses the actual encoding date automatically.
        $payment_date = $isRegularPartialFinalPayment ? date("Y-m-d") : trim((string)($_POST["payment_date"] ?? date("Y-m-d")));
        $payment_method = trim((string)($_POST["payment_method"] ?? ""));
        $reference_no = trim((string)($_POST["receipt_no"] ?? $_POST["reference_no"] ?? ""));
        $transaction_ref = trim((string)($_POST["transaction_ref"] ?? ""));
        $remarks = trim((string)($_POST["remarks"] ?? ""));
        $paymentMethods = $isRegularPartialFinalPayment ? jobsPartialPaymentMethodOptions() : jobsPaymentMethodOptions();

        if ($amount <= 0) {
            jobsFlash("error", "Please enter the payment amount received by branch.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if ($isRegularPartialFinalPayment && abs($amount - max(0, floatval($job["balance"] ?? 0))) > 0.01) {
            jobsFlash("error", "The payment must match the remaining balance for this " . $paymentRecordLabel . ".");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if ($payment_date === "" || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date)) {
            jobsFlash("error", "Please select a valid payment date.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if (!in_array($payment_method, $paymentMethods, true)) {
            jobsFlash("error", "Please select a valid payment method.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if ($reference_no === "") {
            jobsFlash("error", $isRegularPartialFinalPayment ? "Please enter the new receipt number." : "Please enter OR / invoice / reference number for Billing checking.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if ($isRegularPartialFinalPayment && jobsPaymentMethodNeedsTransactionRef($payment_method) && $transaction_ref === "") {
            jobsFlash("error", "Please enter the transaction reference for this payment method.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if ($isRegularPartialFinalPayment) {
            $duplicateReceipt = jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_payment_updates WHERE request_branch = ? AND UPPER(TRIM(reference_no)) = UPPER(TRIM(?)) AND status IN ('PENDING','APPROVED')", "ss", strtoupper((string)($job["request_branch"] ?? "")), $reference_no);
            if ($duplicateReceipt > 0) {
                jobsFlash("error", "This receipt number was already used. Please check the new receipt.");
                header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
                exit;
            }
        }
        if (jobsPendingPaymentUpdateCount($conn, $job_id) > 0) {
            jobsFlash("error", "There is already a payment update waiting for Billing confirmation for this record.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }

        try {
            [$proof_path, $proof_name] = jobsPaymentProofUpload("payment_proof");
        } catch (Exception $e) {
            jobsFlash("error", $e->getMessage());
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }
        if ($isRegularPartialFinalPayment && $proof_path === "") {
            jobsFlash("error", "Please attach the new receipt before sending to Billing.");
            header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
            exit;
        }

        $reportedBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $now = date("Y-m-d H:i:s");
        $ticketType = strtoupper((string)($job["ticket_type"] ?? "JOB"));
        $requestBranch = strtoupper((string)($job["request_branch"] ?? ""));
        $jobNo = (string)($job["job_no"] ?? "");

        mysqli_begin_transaction($conn);
        try {
            $stmt = mysqli_prepare($conn, "INSERT INTO job_payment_updates
                (job_id, job_no, ticket_type, request_branch, amount, payment_date, payment_method, reference_no, transaction_ref, proof_path, proof_name, remarks, status, reported_by, reported_by_email, reported_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "isssdssssssssss", $job_id, $jobNo, $ticketType, $requestBranch, $amount, $payment_date, $payment_method, $reference_no, $transaction_ref, $proof_path, $proof_name, $remarks, $reportedBy, $email, $now);
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_error($conn));
            }

            $branchSummary = "Branch payment update reported.\nAmount: PHP " . number_format($amount, 2)
                . "\nPayment Date: " . $payment_date
                . "\nMethod: " . $payment_method
                . "\nReceipt: " . $reference_no
                . ($transaction_ref !== "" ? "\nTransaction Ref: " . $transaction_ref : "")
                . ($proof_name !== "" ? "\nReceipt File: " . $proof_name : "")
                . ($remarks !== "" ? "\nRemarks: " . $remarks : "");

            $nextAfterPaymentReport = "FOR_VERIFICATION";
            $auditStatusAfterReport = "NOT REQUIRED";
            $partialStageAfterReport = $isRegularPartialFinalPayment ? "FINAL_PAYMENT_VERIFICATION" : jobsPartialPaymentStage($job);
            $stmt = mysqli_prepare($conn, "UPDATE job_tickets
                SET status = ?,
                    billing_status = 'FOR VERIFICATION',
                    audit_status = ?, partial_payment_stage = NULLIF(?, ''),
                    billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?),
                    updated_by = ?, updated_by_email = ?
                WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "ssssisi", $nextAfterPaymentReport, $auditStatusAfterReport, $partialStageAfterReport, $branchSummary, $user_id, $email, $job_id);
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(mysqli_error($conn));
            }

            jobsLog($conn, $job_id, $jobNo, "BRANCH_PAYMENT_UPDATE", $job["payment_status"] ?? "", "FOR VERIFICATION", $branchSummary, $user_id, $email);
            mysqli_commit($conn);
            jobsFlash("success", $isRegularPartialFinalPayment
                ? "Second payment sent to Billing."
                : "Final payment update sent to Billing for verification. Once approved, the Job returns to the originating Branch for client release.");
        } catch (Exception $e) {
            mysqli_rollback($conn);
            jobsFlash("error", "Failed to send payment update: " . $e->getMessage());
        }

        header("Location: " . jobsModeUrl("my_jobs", $isJobBackJobForRedirect, "job_id=" . $job_id));
        exit;
    }

    if ($action === "billing_payment_update_decision" && ($is_billing || $is_admin)) {
        $payment_update_id = intval($_POST["payment_update_id"] ?? 0);
        $decision = strtoupper(trim((string)($_POST["decision"] ?? "")));
        $review_remarks = trim((string)($_POST["review_remarks"] ?? ""));

        if (!in_array($decision, ["APPROVED", "REJECTED"], true)) {
            jobsFlash("error", "Please choose Approve or Decline.");
            header("Location: " . jobsModeUrl("payment_updates", $is_backjob_view));
            exit;
        }
        if ($decision === "REJECTED" && $review_remarks === "") {
            jobsFlash("error", "Please add a short reason before declining this payment.");
            header("Location: " . jobsModeUrl("payment_updates", $is_backjob_view));
            exit;
        }

        $rows = jobsRowsPrepared($conn, "SELECT p.*, j.price, j.initial_payment, j.balance, j.payment_status, j.status AS job_status, j.billing_status, j.ticket_type AS job_ticket_type, j.source_quotation_id, j.source_quotation_no, j.partial_payment_stage
            FROM job_payment_updates p
            JOIN job_tickets j ON j.id = p.job_id
            WHERE p.id = ? LIMIT 1", "i", $payment_update_id);
        $paymentUpdate = $rows[0] ?? null;
        if (!$paymentUpdate) {
            jobsFlash("error", "Payment update not found.");
            header("Location: " . jobsModeUrl("payment_updates", $is_backjob_view));
            exit;
        }
        if (strtoupper((string)$paymentUpdate["status"]) !== "PENDING") {
            jobsFlash("error", "This payment update was already reviewed.");
            header("Location: " . jobsModeUrl("payment_updates", jobsIsBackJobType($paymentUpdate["job_ticket_type"] ?? "JOB")));
            exit;
        }

        $job_id = intval($paymentUpdate["job_id"]);
        $jobNo = (string)$paymentUpdate["job_no"];
        $amount = max(0, floatval($paymentUpdate["amount"]));
        $finalAmount = max(0, floatval($paymentUpdate["price"]));
        $oldPaid = max(0, floatval($paymentUpdate["initial_payment"]));
        $reviewedBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $now = date("Y-m-d H:i:s");
        $isUpdateBackJob = jobsIsBackJobType($paymentUpdate["job_ticket_type"] ?? "JOB");
        $paymentDecisionRecordLabel = $isUpdateBackJob ? "BackJob" : "Job";
        $paymentUpdatePartialStage = strtoupper(trim((string)($paymentUpdate["partial_payment_stage"] ?? "")));
        $isRegularPartialFinalVerification = !jobsIsQuotationType($paymentUpdate["job_ticket_type"] ?? "")
            && $paymentUpdatePartialStage !== "";
        $jobBeforeApproval = getJobTicket($conn, $job_id);
        $paymentBeforeApproval = $paymentUpdate;
        $createdBillingApprovalId = 0;

        mysqli_begin_transaction($conn);
        try {
            if ($decision === "APPROVED") {
                $newPaid = round($oldPaid + $amount, 2);
                $newBalance = jobsCalculateBalance($finalAmount, $newPaid);
                $newPaymentStatus = jobsAutoPaymentStatus("", "YES", $finalAmount, $newPaid, $PAYMENT_STATUS_OPTIONS);
                $invoiceSql = trim((string)$paymentUpdate["reference_no"]) !== "" ? trim((string)$paymentUpdate["reference_no"]) : null;
                $billingSummary = "Billing confirmed branch payment.\nAmount: PHP " . number_format($amount, 2)
                    . "\nPrevious Paid: PHP " . number_format($oldPaid, 2)
                    . "\nTotal Paid: PHP " . number_format($newPaid, 2)
                    . "\nBalance: PHP " . number_format($newBalance, 2)
                    . "\nReceipt: " . (($paymentUpdate["reference_no"] ?? "") ?: "-")
                    . (!empty($paymentUpdate["transaction_ref"] ?? "") ? "\nTransaction Ref: " . $paymentUpdate["transaction_ref"] : "")
                    . ($review_remarks !== "" ? "\nBilling Remarks: " . $review_remarks : "");
                $newJobStatus = (string)($paymentUpdate["job_status"] ?? "");
                // PATCH 197: Billing confirmation is the last internal check. Once the
                // balance is clear, the originating Branch receives the client-release task.
                $newJobStatus = $newBalance <= 0 ? "FOR_BRANCH_RELEASE" : "WAITING_FINAL_PAYMENT";
                $newAuditStatus = "NOT REQUIRED";

                $stmt = mysqli_prepare($conn, "UPDATE job_tickets
                    SET status = ?, payment_status = ?, billing_status = ?, audit_status = ?, initial_payment = ?, balance = ?,
                        invoice_no = CASE WHEN (invoice_no IS NULL OR invoice_no = '') AND ? IS NOT NULL THEN ? ELSE invoice_no END,
                        billing_date = ?, billing_checked_by = ?,
                        billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?),
                        updated_by = ?, updated_by_email = ?
                    WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "ssssddsssssisi", $newJobStatus, $newPaymentStatus, $newPaymentStatus, $newAuditStatus, $newPaid, $newBalance, $invoiceSql, $invoiceSql, $now, $reviewedBy, $billingSummary, $user_id, $email, $job_id);
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(mysqli_error($conn));
                }

                if ($isRegularPartialFinalVerification) {
                    $nextPartialStage = $newBalance <= 0 ? "READY_FOR_BRANCH_RELEASE" : "WAITING_FINAL_PAYMENT";
                    $stageStmt = mysqli_prepare($conn, "UPDATE job_tickets SET partial_payment_stage = ? WHERE id = ?");
                    mysqli_stmt_bind_param($stageStmt, "si", $nextPartialStage, $job_id);
                    if (!mysqli_stmt_execute($stageStmt)) {
                        throw new Exception(mysqli_error($conn));
                    }
                }

                $stmt = mysqli_prepare($conn, "UPDATE job_payment_updates
                    SET status = 'APPROVED', reviewed_by = ?, reviewed_by_email = ?, reviewed_at = ?, review_remarks = ?
                    WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "ssssi", $reviewedBy, $email, $now, $review_remarks, $payment_update_id);
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(mysqli_error($conn));
                }

                $approvalLogId = jobsLog($conn, $job_id, $jobNo, "BILLING_CONFIRMED_BRANCH_PAYMENT", $paymentUpdate["payment_status"] ?? "", $newPaymentStatus, $billingSummary, $user_id, $email);
                $jobAfterApproval = getJobTicket($conn, $job_id);
                $paymentAfterRows = jobsRowsPrepared($conn, "SELECT * FROM job_payment_updates WHERE id = ? LIMIT 1", "i", $payment_update_id);
                $paymentAfterApproval = $paymentAfterRows[0] ?? null;
                $createdBillingApprovalId = jobsBillingCreateApprovalRecord(
                    $conn, $jobBeforeApproval, $jobAfterApproval, "SECOND_PAYMENT", $approvalLogId, $reviewedBy, $email,
                    $payment_update_id, $paymentBeforeApproval, $paymentAfterApproval
                );
                if ($createdBillingApprovalId <= 0) {
                    throw new Exception("Unable to create the Billing Undo safety record.");
                }
                jobsFlash("success", $newBalance <= 0
                    ? "Payment approved. Undo is available if this was accidental."
                    : "Branch payment approved. Remaining balance updated; Undo is available if needed.");
            } else {
                $rejectSummary = "Billing returned branch payment update.\nAmount: PHP " . number_format($amount, 2)
                    . "\nReceipt: " . (($paymentUpdate["reference_no"] ?? "") ?: "-")
                    . (!empty($paymentUpdate["transaction_ref"] ?? "") ? "\nTransaction Ref: " . $paymentUpdate["transaction_ref"] : "")
                    . "\nReason: " . $review_remarks;

                $stmt = mysqli_prepare($conn, "UPDATE job_payment_updates
                    SET status = 'REJECTED', reviewed_by = ?, reviewed_by_email = ?, reviewed_at = ?, review_remarks = ?
                    WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "ssssi", $reviewedBy, $email, $now, $review_remarks, $payment_update_id);
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(mysqli_error($conn));
                }

                if ($isRegularPartialFinalVerification) {
                    $returnStmt = mysqli_prepare($conn, "UPDATE job_tickets SET status = 'WAITING_FINAL_PAYMENT', partial_payment_stage = 'WAITING_FINAL_PAYMENT', billing_status = 'WAITING FOR BRANCH PAYMENT', audit_status = 'NOT REQUIRED' WHERE id = ?");
                    mysqli_stmt_bind_param($returnStmt, "i", $job_id);
                    if (!mysqli_stmt_execute($returnStmt)) {
                        throw new Exception(mysqli_error($conn));
                    }
                }

                $rejectedAuditStatus = "NOT REQUIRED";
                $stmt = mysqli_prepare($conn, "UPDATE job_tickets
                    SET billing_status = COALESCE(NULLIF(payment_status,''), billing_status),
                        audit_status = COALESCE(NULLIF(?, ''), audit_status),
                        billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?),
                        updated_by = ?, updated_by_email = ?
                    WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "ssisi", $rejectedAuditStatus, $rejectSummary, $user_id, $email, $job_id);
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(mysqli_error($conn));
                }

                jobsLog($conn, $job_id, $jobNo, "BILLING_RETURNED_BRANCH_PAYMENT", "FOR VERIFICATION", $paymentUpdate["payment_status"] ?? "", $rejectSummary, $user_id, $email);
                jobsFlash("success", "Payment declined and sent to Branch for correction.");
            }

            mysqli_commit($conn);
            if ($createdBillingApprovalId > 0) {
                $_SESSION["jobs_billing_last_approval_id"] = $createdBillingApprovalId;
            }
        } catch (Exception $e) {
            mysqli_rollback($conn);
            jobsFlash("error", "Failed to review payment update: " . $e->getMessage());
        }

        // PATCH 249: after a Billing decision, return to the unified queue so the next pending task opens automatically.
        header("Location: " . jobsModeUrl($is_billing && !$is_admin ? "billing" : "payment_updates", $isUpdateBackJob));
        exit;
    }

    if ($action === "branch_no_charge_correction" && ($is_branch || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $job = getJobTicket($conn, $job_id);
        $isBackJobCorrection = $job ? jobsIsBackJobType($job["ticket_type"] ?? "JOB") : false;
        if (!$job || jobsIsQuotationType($job["ticket_type"] ?? "") || !jobsIsNoChargeFixRequired($job)) {
            jobsFlash("error", "This No Charge record is not waiting for a correction.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }
        if ($is_branch && strtoupper((string)($job["request_branch"] ?? "")) !== $branch) {
            jobsFlash("error", "You can only correct No Charge details for your branch record.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection));
            exit;
        }

        $noChargeReason = strtoupper(trim((string)($_POST["no_charge_reason"] ?? "")));
        $noChargeNote = trim((string)($_POST["no_charge_note"] ?? ""));
        $validReasons = array_keys(jobsNoChargeReasonOptions());
        if (!in_array($noChargeReason, $validReasons, true)) {
            jobsFlash("error", "Please select a No Charge reason.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }
        if ($noChargeReason === "OTHER" && $noChargeNote === "") {
            jobsFlash("error", "Please enter a short note for Other.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }

        $resubmitNote = "Branch corrected No Charge details and resubmitted to Billing. Reason: " . jobsNoChargeReasonLabel($noChargeReason)
            . ($noChargeNote !== "" ? ". Note: " . $noChargeNote : "");
        $stmt = mysqli_prepare($conn, "UPDATE job_tickets
            SET no_charge_reason = ?, no_charge_note = NULLIF(?, ''), payment_status = 'NO CHARGE / WARRANTY',
                initial_payment = 0, balance = 0, invoice_no = '', billing_status = 'FOR VERIFICATION',
                billing_date = NULL, billing_checked_by = NULL,
                billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), updated_by = ?, updated_by_email = ?
            WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "sssisi", $noChargeReason, $noChargeNote, $resubmitNote, $user_id, $email, $job_id);
        if (mysqli_stmt_execute($stmt)) {
            jobsLog($conn, $job_id, (string)$job["job_no"], "RESUBMIT_NO_CHARGE", (string)($job["billing_status"] ?? ""), "FOR VERIFICATION", $resubmitNote, $user_id, $email);
            jobsFlash("success", "Corrected No Charge details sent back to Billing.");
        } else {
            jobsFlash("error", "Failed to resend the No Charge details: " . mysqli_error($conn));
        }
        header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
        exit;
    }

    // System Admin (also while acting as a branch user) corrects branch-entered LWF # / Invoice in place; logged to Recent Movements + Branch Findings.
    if ($action === "admin_branch_detail_edit" && ordesk_workspace_actor_is_system_admin()) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $job = getJobTicket($conn, $job_id);
        $isBjEdit = $job ? jobsIsBackJobType($job["ticket_type"] ?? "JOB") : false;
        $backUrl = jobsModeUrl("my_jobs", $isBjEdit, "job_id=" . $job_id);
        if (!$job) {
            jobsFlash("error", "Job record not found.");
            header("Location: " . jobsModeUrl("my_jobs", false));
            exit;
        }
        $squashEdit = function ($v) { return trim((string)preg_replace('/\s+/u', ' ', (string)$v)); };
        $newRr = mb_substr(preg_replace('/\D+/', '', (string)($_POST["rr_no"] ?? "")), 0, 100);
        $oldRr = $squashEdit($job["rr_no"] ?? "");
        $invoiceEditable = !jobsIsQuotationType($job["ticket_type"] ?? "")
            && jobsNormalizePaymentStatus($job["payment_status"] ?? "") !== "NO CHARGE / WARRANTY"
            && !($isBjEdit && jobsIsNoChargeBackJob($job));
        $oldInv = $squashEdit($job["invoice_no"] ?? "");
        $newInv = $invoiceEditable ? mb_substr($squashEdit($_POST["invoice_no"] ?? $oldInv), 0, 100) : $oldInv;
        $oldPrice = round(floatval($job["price"] ?? 0), 2);
        $rawPrice = $_POST["price"] ?? null;
        $priceValid = !$invoiceEditable || (is_numeric($rawPrice) && floatval($rawPrice) >= 0 && floatval($rawPrice) <= 99999999.99);
        $newPrice = $invoiceEditable && $priceValid ? round(floatval($rawPrice), 2) : $oldPrice;
        $editReason = mb_substr($squashEdit($_POST["edit_reason"] ?? ""), 0, 255);
        if ($newRr === "") {
            jobsFlash("error", "LWF # is required (numbers only).");
        } elseif ($invoiceEditable && $newInv === "") {
            jobsFlash("error", "Invoice # is required.");
        } elseif (!$priceValid) {
            jobsFlash("error", "Price must be a valid amount (0 or more).");
        } elseif ($editReason === "") {
            jobsFlash("error", "Please enter the reason for this correction.");
        } elseif ($newRr === $oldRr && $newInv === $oldInv && abs($newPrice - $oldPrice) < 0.005) {
            jobsFlash("error", "Nothing was changed.");
        } else {
            $actorId = ordesk_admin_actor_id() ?: intval($user_id);
            $actorEmail = ordesk_admin_actor_email() ?: (string)$email;
            // Price change keeps payment math consistent: Fully Paid -> paid = price; otherwise balance = price - paid.
            $fullyPaid = in_array(jobsNormalizePaymentStatus($job["payment_status"] ?? ""), ["FULLY PAID", "PAID"], true);
            $stmt = mysqli_prepare($conn, "UPDATE job_tickets SET rr_no = ?, invoice_no = ?, price = ?,
                initial_payment = IF(?, ?, initial_payment), balance = IF(?, 0, GREATEST(0, ? - COALESCE(initial_payment, 0))) WHERE id = ?");
            $fp = $fullyPaid ? 1 : 0;
            mysqli_stmt_bind_param($stmt, "ssdididi", $newRr, $newInv, $newPrice, $fp, $newPrice, $fp, $newPrice, $job_id);
            if (mysqli_stmt_execute($stmt)) {
                $parts = [];
                $edits = [];
                if ($newRr !== $oldRr) { $parts[] = "LWF #: " . ($oldRr !== "" ? $oldRr : "-") . " -> " . $newRr; $edits["lwf_no"] = [$oldRr, $newRr]; }
                if ($newInv !== $oldInv) { $parts[] = "Invoice #: " . ($oldInv !== "" ? $oldInv : "-") . " -> " . $newInv; $edits["invoice_no"] = [$oldInv, $newInv]; }
                if (abs($newPrice - $oldPrice) >= 0.005) { $parts[] = "Price: " . number_format($oldPrice, 2) . " -> " . number_format($newPrice, 2); $edits["price"] = [number_format($oldPrice, 2, ".", ""), number_format($newPrice, 2, ".", "")]; }
                $note = "Edited by System Admin (" . $actorEmail . ") because branch staff entered it wrongly. Reason: " . $editReason . ". " . implode("; ", $parts) . "."
                    . (!empty($job["billing_date"]) ? " Billing had already verified this job." : "");
                $st = (string)($job["status"] ?? "");
                jobsLog($conn, $job_id, (string)$job["job_no"], "ADMIN_EDIT_DETAILS", $st, $st, $note, $actorId, $actorEmail);
                $findType = strtoupper(trim((string)($job["ticket_type"] ?? "JOB")));
                $findBranch = strtoupper(trim((string)($job["request_branch"] ?? "")));
                $findJobNo = (string)$job["job_no"];
                $findAt = date("Y-m-d H:i:s");
                $findReason = mb_substr("System Admin correction: " . $editReason, 0, 255);
                $findStmt = mysqli_prepare($conn, "INSERT INTO job_branch_findings (job_id, job_no, ticket_type, branch, field, old_value, new_value, billing_reason, corrected_by, corrected_by_email, corrected_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($edits as $fKey => $pair) {
                    $fOld = mb_substr($pair[0], 0, 255);
                    $fNew = mb_substr($pair[1], 0, 255);
                    if ($findStmt) mysqli_stmt_bind_param($findStmt, "isssssssiss", $job_id, $findJobNo, $findType, $findBranch, $fKey, $fOld, $fNew, $findReason, $actorId, $actorEmail, $findAt);
                    if (!$findStmt || !mysqli_stmt_execute($findStmt)) error_log("job_branch_findings admin edit insert failed for job " . $job_id . " field " . $fKey);
                }
                jobsFlash("success", "Details corrected and logged. No re-ticket needed.");
            } else {
                jobsFlash("error", "Failed to save the correction: " . mysqli_stmt_error($stmt));
            }
        }
        header("Location: " . $backUrl);
        exit;
    }

    if ($action === "branch_full_payment_correction" && ($is_branch || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $job = getJobTicket($conn, $job_id);
        $isBackJobCorrection = $job ? jobsIsBackJobType($job["ticket_type"] ?? "JOB") : false;
        if (!$job || jobsIsQuotationType($job["ticket_type"] ?? "") || !jobsIsFullPaymentFixRequired($job)) {
            jobsFlash("error", "This Fully Paid record is not waiting for a payment correction.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }
        if ($is_branch && strtoupper((string)($job["request_branch"] ?? "")) !== $branch) {
            jobsFlash("error", "You can only correct payment details for your branch record.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection));
            exit;
        }

        $finalAmount = round(max(0, floatval($_POST["final_amount"] ?? ($job["price"] ?? 0))), 2);
        // V2.958 server whitelist: only these job fields can be corrected; other POST keys are ignored.
        $squash = function ($value) { return trim((string)preg_replace('/\s+/u', ' ', (string)$value)); };
        $fixValues = [];
        foreach (["customer_name" => 160, "contact_no" => 80, "lwf_from_no" => 100, "lwf_to_no" => 100, "alliance_no" => 100, "invoice_no" => 100] as $fixKey => $fixMax) {
            $fixValues[$fixKey] = mb_substr($squash($_POST[$fixKey] ?? ($job[$fixKey] ?? "")), 0, $fixMax);
        }
        $invoiceNo = $fixValues["invoice_no"];
        if ($fixValues["customer_name"] === "") {
            jobsFlash("error", "Customer Name is required.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }
        if ($finalAmount <= 0) {
            jobsFlash("error", "Please enter a valid Final Amount.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }
        if ($invoiceNo === "") {
            jobsFlash("error", "Invoice # is required.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }
        try {
            [$proofPath, $proofName] = jobsUpload("full_payment_proof");
        } catch (Exception $e) {
            jobsFlash("error", $e->getMessage());
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id));
            exit;
        }
        // Receipt is optional: the current proof stays unless a new file is attached.
        $hasNewProof = $proofPath !== "";
        $oldProofName = trim((string)($job["attachment_name"] ?? ""));
        if (!$hasNewProof) {
            $proofPath = (string)($job["attachment_path"] ?? "");
            $proofName = (string)($job["attachment_name"] ?? "");
        }

        // Diff old vs new (spaces collapsed); LWF from/to is one "lwf_no" finding; amount compared at 2 decimals.
        $normOld = function ($key) use ($job, $squash) { return $squash($job[$key] ?? ""); };
        $changes = [];
        foreach (["customer_name", "contact_no", "alliance_no", "invoice_no"] as $fixKey) {
            if ($normOld($fixKey) !== $fixValues[$fixKey]) $changes[$fixKey] = [$normOld($fixKey), $fixValues[$fixKey]];
        }
        $oldLwf = $normOld("lwf_from_no") . "-" . $normOld("lwf_to_no");
        $newLwf = $fixValues["lwf_from_no"] . "-" . $fixValues["lwf_to_no"];
        if ($oldLwf !== $newLwf) $changes["lwf_no"] = [$oldLwf, $newLwf];
        $oldPrice = round(floatval($job["price"] ?? 0), 2);
        if (abs($oldPrice - $finalAmount) >= 0.005) $changes["price"] = [number_format($oldPrice, 2, ".", ""), number_format($finalAmount, 2, ".", "")];
        if (!$changes && !$hasNewProof) {
            jobsFlash("error", "Nothing was changed. Update the wrong detail or attach a new receipt.");
            header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id . "&focus=payment_correction"));
            exit;
        }
        $findingLabels = jobsFindingFieldLabels();
        $changeParts = [];
        foreach ($changes as $fixKey => $pair) $changeParts[] = $findingLabels[$fixKey] . ": " . ($pair[0] !== "" ? $pair[0] : "-") . " -> " . ($pair[1] !== "" ? $pair[1] : "-");
        $changeSummary = implode("; ", $changeParts);

        $resubmitNote = "Branch corrected Fully Paid details and resubmitted to Billing."
            . ($changeSummary !== "" ? " Changes: " . $changeSummary . "." : "")
            . ($hasNewProof ? " Previous proof: " . ($oldProofName !== "" ? $oldProofName : "-") . ". New proof: " . $proofName . "." : " Receipt unchanged.");
        $stmt = mysqli_prepare($conn, "UPDATE job_tickets
            SET price = ?, initial_payment = ?, balance = 0, payment_status = 'FULLY PAID', invoice_no = ?,
                attachment_path = ?, attachment_name = ?,
                customer_name = ?, contact_no = ?, lwf_from_no = ?, lwf_to_no = ?, alliance_no = ?,
                billing_status = 'FOR VERIFICATION', billing_date = NULL,
                billing_checked_by = NULL, billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?),
                updated_by = ?, updated_by_email = ?
            WHERE id = ?
              AND UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID')
              AND UPPER(COALESCE(billing_status,'')) = 'PAYMENT NEEDS FIX'
              AND UPPER(COALESCE(status,'')) <> 'CANCELLED'
              AND billing_date IS NULL");
        mysqli_stmt_bind_param($stmt, "ddsssssssssisi", $finalAmount, $finalAmount, $invoiceNo, $proofPath, $proofName,
            $fixValues["customer_name"], $fixValues["contact_no"], $fixValues["lwf_from_no"], $fixValues["lwf_to_no"], $fixValues["alliance_no"],
            $resubmitNote, $user_id, $email, $job_id);
        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
            jobsLog($conn, $job_id, (string)$job["job_no"], "RESUBMIT_FULL_PAYMENT", (string)($job["billing_status"] ?? ""), "FOR VERIFICATION", $resubmitNote, $user_id, $email);
            // shortcut: no transaction around UPDATE + finding INSERTs (matches this handler), add one if findings ever go missing.
            if ($changes) {
                $billingReason = "";
                foreach (array_reverse(explode("\n", (string)($job["billing_remarks"] ?? ""))) as $remarkLine) {
                    $remarkLine = trim($remarkLine);
                    if (strpos($remarkLine, "Fully Paid payment declined by Billing.") === 0) {
                        $billingReason = trim((string)preg_replace('/^Fully Paid payment declined by Billing\.\s*(Reason:\s*)?/', "", $remarkLine));
                        break;
                    }
                }
                $findJobNo = (string)($job["job_no"] ?? "");
                $findType = strtoupper(trim((string)($job["ticket_type"] ?? "JOB")));
                $findBranch = strtoupper(trim((string)($job["request_branch"] ?? "")));
                $findAt = date("Y-m-d H:i:s");
                $findStmt = mysqli_prepare($conn, "INSERT INTO job_branch_findings (job_id, job_no, ticket_type, branch, field, old_value, new_value, billing_reason, corrected_by, corrected_by_email, corrected_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($changes as $fixKey => $pair) {
                    $findOld = mb_substr($pair[0], 0, 255);
                    $findNew = mb_substr($pair[1], 0, 255);
                    if ($findStmt) mysqli_stmt_bind_param($findStmt, "isssssssiss", $job_id, $findJobNo, $findType, $findBranch, $fixKey, $findOld, $findNew, $billingReason, $user_id, $email, $findAt);
                    if (!$findStmt || !mysqli_stmt_execute($findStmt)) {
                        error_log("job_branch_findings insert failed for job " . $job_id . " field " . $fixKey);
                    }
                }
                jobsLog($conn, $job_id, $findJobNo, "BRANCH_FINDING", (string)($job["billing_status"] ?? ""), "FOR VERIFICATION", "Branch finding (" . $findBranch . "): " . $changeSummary, $user_id, $email);
            }
            jobsFlash("success", "Correction submitted. Payment is back in For Billing Verification.");
        } elseif (!mysqli_stmt_errno($stmt)) {
            jobsFlash("error", "This payment correction was already submitted or its Billing status changed. Refresh the record to see the latest status.");
        } else {
            jobsFlash("error", "Failed to resend the payment details: " . mysqli_stmt_error($stmt));
        }
        header("Location: " . jobsModeUrl("my_jobs", $isBackJobCorrection, "job_id=" . $job_id . "&focus=payment_correction"));
        exit;
    }

    if ($action === "billing_no_charge_decision" && ($is_billing || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $decision = strtoupper(trim((string)($_POST["decision"] ?? "")));
        $reviewRemarks = trim((string)($_POST["review_remarks"] ?? ""));
        $job = getJobTicket($conn, $job_id);
        $isBackJobReview = $job ? jobsIsBackJobType($job["ticket_type"] ?? "JOB") : false;

        if (!$job || jobsIsQuotationType($job["ticket_type"] ?? "") || !jobsIsNoChargePayment($job) || !empty($job["billing_date"] ?? null)) {
            if ($job && !empty($job["billing_date"] ?? null)) {
                jobsFlash("success", jobsAlreadyBillingCheckedMessage($job));
            } else {
                jobsFlash("error", "This No Charge record is no longer waiting for Billing confirmation.");
            }
            header("Location: " . jobsModeUrl("billing", $isBackJobReview));
            exit;
        }
        if (!in_array($decision, ["APPROVED", "REJECTED"], true)) {
            jobsFlash("error", "Please choose Confirm No Charge or Decline.");
            header("Location: " . jobsModeUrl("billing", $isBackJobReview, "job_id=" . $job_id));
            exit;
        }
        if ($decision === "REJECTED" && $reviewRemarks === "") {
            jobsFlash("error", "Please add a short reason before declining the No Charge request.");
            header("Location: " . jobsModeUrl("billing", $isBackJobReview, "job_id=" . $job_id));
            exit;
        }
        $reason = strtoupper(trim((string)($job["no_charge_reason"] ?? "")));
        if (!array_key_exists($reason, jobsNoChargeReasonOptions())) {
            jobsFlash("error", "No Charge reason is missing. Decline the record so the Branch can correct it.");
            header("Location: " . jobsModeUrl("billing", $isBackJobReview, "job_id=" . $job_id));
            exit;
        }
        if ($reason === "OTHER" && trim((string)($job["no_charge_note"] ?? "")) === "") {
            jobsFlash("error", "No Charge note is missing for Other. Decline the record so the Branch can correct it.");
            header("Location: " . jobsModeUrl("billing", $isBackJobReview, "job_id=" . $job_id));
            exit;
        }

        $now = date("Y-m-d H:i:s");
        $checkedBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $oldStatus = strtoupper(trim((string)($job["status"] ?? "FOR_GOLDSMITH")));
        if ($decision === "APPROVED") {
            $goldsmithDone = jobsGoldsmithWorkCompleted($job);
            $nextStatus = $goldsmithDone ? "FOR_BRANCH_RELEASE" : $oldStatus;
            if (!$goldsmithDone && !in_array($nextStatus, ["FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS"], true)) {
                $nextStatus = "FOR_GOLDSMITH";
            }
            $summary = "No Charge confirmed by Billing. Reason: " . jobsNoChargeReasonLabel($reason)
                . ($reviewRemarks !== "" ? ". Remarks: " . $reviewRemarks : "");
            mysqli_begin_transaction($conn);
            try {
                $stmt = mysqli_prepare($conn, "UPDATE job_tickets
                    SET status = ?, payment_status = 'NO CHARGE / WARRANTY', initial_payment = 0, balance = 0,
                        invoice_no = '', billing_status = 'NO CHARGE / WARRANTY', billing_date = ?, billing_checked_by = ?,
                        billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), audit_status = 'NOT REQUIRED',
                        updated_by = ?, updated_by_email = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "ssssisi", $nextStatus, $now, $checkedBy, $summary, $user_id, $email, $job_id);
                if (!mysqli_stmt_execute($stmt)) throw new Exception(mysqli_error($conn));

                $approvalLogId = jobsLog($conn, $job_id, (string)$job["job_no"], "CONFIRM_NO_CHARGE", $oldStatus, $nextStatus, $summary, $user_id, $email);
                $jobAfterApproval = getJobTicket($conn, $job_id);
                $approvalId = jobsBillingCreateApprovalRecord($conn, $job, $jobAfterApproval, "NO_CHARGE", $approvalLogId, $checkedBy, $email);
                if ($approvalId <= 0) throw new Exception("Unable to create the Billing Undo safety record.");

                mysqli_commit($conn);
                $_SESSION["jobs_billing_last_approval_id"] = $approvalId;
                jobsFlash("success", "No Charge confirmed. Undo is available if this was accidental.");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                jobsFlash("error", "Failed to confirm No Charge: " . $e->getMessage());
            }
        } else {
            $summary = "No Charge declined by Billing. Reason: " . $reviewRemarks;
            $stmt = mysqli_prepare($conn, "UPDATE job_tickets
                SET billing_status = 'PAYMENT NEEDS FIX', billing_date = NULL, billing_checked_by = NULL,
                    billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), audit_status = 'NOT REQUIRED',
                    updated_by = ?, updated_by_email = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "sisi", $summary, $user_id, $email, $job_id);
            if (mysqli_stmt_execute($stmt)) {
                jobsLog($conn, $job_id, (string)$job["job_no"], "DECLINE_NO_CHARGE", $oldStatus, $oldStatus, $summary, $user_id, $email);
                jobsFlash("success", "No Charge declined. The originating Branch can correct the reason and resend it.");
            } else {
                jobsFlash("error", "Failed to decline No Charge: " . mysqli_error($conn));
            }
        }
        header("Location: " . jobsModeUrl("billing", $isBackJobReview));
        exit;
    }

    if ($action === "billing_full_payment_decision" && ($is_billing || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $decision = strtoupper(trim((string)($_POST["decision"] ?? "")));
        $reviewRemarks = trim((string)($_POST["review_remarks"] ?? ""));
        $job = getJobTicket($conn, $job_id);
        $isBackJobReview = $job ? jobsIsBackJobType($job["ticket_type"] ?? "JOB") : false;

        if (!$job || jobsIsQuotationType($job["ticket_type"] ?? "") || !jobsIsFullyPaidPayment($job) || !empty($job["billing_date"] ?? null) || strtoupper(trim((string)($job["status"] ?? ""))) === "CANCELLED") {
            if ($job && !empty($job["billing_date"] ?? null) && strtoupper(trim((string)($job["status"] ?? ""))) !== "CANCELLED") {
                jobsFlash("success", jobsAlreadyBillingCheckedMessage($job));
            } else {
                jobsFlash("error", "This Fully Paid record is no longer waiting for Billing verification.");
            }
            header("Location: " . jobsModeUrl("billing", $isBackJobReview));
            exit;
        }
        if (!in_array($decision, ["APPROVED", "REJECTED"], true)) {
            jobsFlash("error", "Please choose Approve Payment or Decline.");
            header("Location: " . jobsModeUrl("billing", $isBackJobReview, "job_id=" . $job_id));
            exit;
        }
        if ($decision === "REJECTED" && $reviewRemarks === "") {
            jobsFlash("error", "Please add a short reason before declining the payment.");
            header("Location: " . jobsModeUrl("billing", $isBackJobReview, "job_id=" . $job_id));
            exit;
        }

        $finalAmount = max(0, floatval($job["price"] ?? 0));
        $paidAmount = max(0, floatval($job["initial_payment"] ?? 0));
        $invoiceNo = trim((string)($job["invoice_no"] ?? ""));
        $proofPath = trim((string)($job["attachment_path"] ?? ""));
        if ($decision === "APPROVED" && ($finalAmount <= 0 || abs($paidAmount - $finalAmount) > 0.01 || floatval($job["balance"] ?? 0) > 0.01 || $invoiceNo === "" || $proofPath === "")) {
            jobsFlash("error", "Payment details are incomplete. Decline the record with a short reason so the Branch can correct it.");
            header("Location: " . jobsModeUrl("billing", $isBackJobReview, "job_id=" . $job_id));
            exit;
        }

        $now = date("Y-m-d H:i:s");
        $checkedBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $oldStatus = strtoupper(trim((string)($job["status"] ?? "FOR_GOLDSMITH")));
        if ($decision === "APPROVED") {
            $goldsmithDone = jobsGoldsmithWorkCompleted($job);
            $nextStatus = $goldsmithDone ? "FOR_BRANCH_RELEASE" : $oldStatus;
            if (!$goldsmithDone && !in_array($nextStatus, ["FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS"], true)) {
                $nextStatus = "FOR_GOLDSMITH";
            }
            $summary = "Fully Paid payment approved by Billing." . ($reviewRemarks !== "" ? " Remarks: " . $reviewRemarks : "");
            mysqli_begin_transaction($conn);
            try {
                $stmt = mysqli_prepare($conn, "UPDATE job_tickets
                    SET status = ?, billing_status = 'FULLY PAID', billing_date = ?, billing_checked_by = ?,
                        billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), audit_status = 'NOT REQUIRED',
                        updated_by = ?, updated_by_email = ?
                    WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "ssssisi", $nextStatus, $now, $checkedBy, $summary, $user_id, $email, $job_id);
                if (!mysqli_stmt_execute($stmt)) throw new Exception(mysqli_error($conn));

                $approvalLogId = jobsLog($conn, $job_id, (string)$job["job_no"], "APPROVE_FULL_PAYMENT", $oldStatus, $nextStatus, $summary, $user_id, $email);
                $jobAfterApproval = getJobTicket($conn, $job_id);
                $approvalId = jobsBillingCreateApprovalRecord($conn, $job, $jobAfterApproval, "FULL_PAYMENT", $approvalLogId, $checkedBy, $email);
                if ($approvalId <= 0) throw new Exception("Unable to create the Billing Undo safety record.");

                mysqli_commit($conn);
                $_SESSION["jobs_billing_last_approval_id"] = $approvalId;
                jobsFlash("success", "Payment approved. Undo is available if this was accidental.");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                jobsFlash("error", "Failed to approve payment: " . $e->getMessage());
            }
        } else {
            $summary = "Fully Paid payment declined by Billing. Reason: " . $reviewRemarks;
            $stmt = mysqli_prepare($conn, "UPDATE job_tickets
                SET billing_status = 'PAYMENT NEEDS FIX', billing_date = NULL, billing_checked_by = NULL,
                    billing_remarks = CONCAT(COALESCE(billing_remarks,''), '\n', ?), audit_status = 'NOT REQUIRED',
                    updated_by = ?, updated_by_email = ?
                WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "sisi", $summary, $user_id, $email, $job_id);
            if (mysqli_stmt_execute($stmt)) {
                jobsLog($conn, $job_id, (string)$job["job_no"], "RETURN_FULL_PAYMENT", $oldStatus, $oldStatus, $summary, $user_id, $email);
                jobsFlash("success", "Payment declined. The originating Branch can correct and resend it.");
            } else {
                jobsFlash("error", "Failed to return payment: " . mysqli_error($conn));
            }
        }
        header("Location: " . jobsModeUrl("billing", $isBackJobReview));
        exit;
    }

    if ($action === "billing_update" && ($is_billing || $is_admin)) {
        $job_id = intval($_POST["job_id"] ?? 0);
        $billing_remarks = trim($_POST["billing_remarks"] ?? "");

        $job = getJobTicket($conn, $job_id);
        if (!$job) {
            jobsFlash("error", "Job ticket not found.");
            header("Location: jobs_ticketing.php?mode=billing");
            exit;
        }
        if (jobsIsQuotationType($job["ticket_type"] ?? "")) {
            jobsFlash("error", "Raw quotations do not require Billing. Stock Control approval comes first, then the Branch converts the quotation to Job.");
            header("Location: " . jobsModeUrl("pending", false, "job_id=" . $job_id, true));
            exit;
        }
        $billingIsBackJob = jobsIsBackJobType($job["ticket_type"] ?? "JOB");
        if (jobsIsFullyPaidVerificationPending($job)) {
            jobsFlash("error", "Use Approve Payment or Decline for this Fully Paid check.");
            header("Location: " . jobsModeUrl("billing", $billingIsBackJob, "job_id=" . $job_id));
            exit;
        }
        if (jobsIsNoChargeVerificationPending($job)) {
            jobsFlash("error", "Use Confirm No Charge or Decline for this No Charge check.");
            header("Location: " . jobsModeUrl("billing", $billingIsBackJob, "job_id=" . $job_id));
            exit;
        }
        $billingIsExtendedPaymentRecord = $billingIsBackJob || jobsIsConvertedQuotationJob($job);
        $billingRecordLabel = $billingIsBackJob ? "BackJob" : "Job";
        if (jobsIsRegularPartialPaymentFlow($job) && jobsPartialPaymentStage($job) !== "FIRST_PAYMENT_VERIFICATION") {
            jobsFlash("error", "The first Partial Payment for this " . $billingRecordLabel . " was already reviewed or is not in the Billing verification stage.");
            header("Location: " . jobsModeUrl("billing", $billingIsBackJob, "job_id=" . $job_id));
            exit;
        }

        $payment_required = strtoupper(trim((string)($_POST["payment_required"] ?? "YES")));
        $final_amount = max(0, floatval($_POST["final_amount"] ?? $_POST["price"] ?? ($job["price"] ?? 0)));
        $paid_amount = max(0, floatval($_POST["paid_amount"] ?? $_POST["initial_payment"] ?? 0));
        $payment_status = jobsAutoPaymentStatus($_POST["payment_status"] ?? "", $payment_required, $final_amount, $paid_amount, $PAYMENT_STATUS_OPTIONS);
        if ($payment_status === "NO CHARGE / WARRANTY" && !jobsIsNoChargePayment($job)) {
            jobsFlash("error", "No Charge must be submitted by the originating Branch with a reason before Billing can confirm it.");
            header("Location: " . jobsModeUrl("billing", $billingIsBackJob, "job_id=" . $job_id));
            exit;
        }

        if ($payment_status === "FULLY PAID") {
            $paid_amount = $final_amount;
            $balance = 0;
        } elseif ($payment_status === "NO CHARGE / WARRANTY") {
            $paid_amount = 0;
            $balance = 0;
        } else {
            $balance = jobsCalculateBalance($final_amount, $paid_amount);
        }

        $invoice_no = trim($_POST["invoice_no"] ?? "");
        if (!in_array($payment_status, array_merge($PAYMENT_STATUS_OPTIONS, ["NO CHARGE / WARRANTY"]), true)) {
            jobsFlash("error", "Please select a valid billing/payment status.");
            header("Location: " . jobsModeUrl("billing", $billingIsBackJob, "job_id=" . $job_id));
            exit;
        }

        $jobBeforeApproval = $job;
        $old_status = $job["status"];
        $billing_date = date("Y-m-d H:i:s");
        $checked_by = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $is_initial_partial_verification = jobsIsInitialPartialVerification($job);
        $isBillingQuotation = jobsIsQuotationType($job["ticket_type"] ?? "");
        $goldsmithAlreadyCompleted = !empty($job["goldsmith_completion_date"])
            || strtoupper(trim((string)($job["jobs_status_goldsmith"] ?? ""))) === "COMPLETED";
        if ($isBillingQuotation) {
            $payment_status = "NO CHARGE / WARRANTY";
            $paid_amount = 0;
            $balance = 0;
            $next_status = "QTN_APPROVED";
        } elseif ($is_initial_partial_verification) {
            if ($payment_status === "CANCELLED") {
                $next_status = "CANCELLED";
            } elseif ($goldsmithAlreadyCompleted && $balance > 0) {
                // Legacy BackJob / converted-Quotation records may have completed
                // Goldsmith work before PATCH 207 initialized first-payment checking.
                $next_status = "WAITING_FINAL_PAYMENT";
            } else {
                $next_status = $old_status;
            }
        } elseif ($payment_status === "CANCELLED") {
            $next_status = "CANCELLED";
        } elseif ($balance <= 0 || $payment_status === "NO CHARGE / WARRANTY") {
            $next_status = "FOR_BRANCH_RELEASE";
        } else {
            $next_status = "WAITING_FINAL_PAYMENT";
        }

        $billing_summary = "Payment Required: " . jobsPaymentRequiredLabel($payment_status)
            . "
Final Amount: PHP " . number_format($final_amount, 2)
            . "
Paid Amount: PHP " . number_format($paid_amount, 2)
            . "
Balance: PHP " . number_format($balance, 2)
            . "
Status: " . jobsPaymentStatusLabel($payment_status)
            . ($invoice_no !== "" ? "
Invoice: " . $invoice_no : "")
            . ($billing_remarks !== "" ? "
Remarks: " . $billing_remarks : "");

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE job_tickets
             SET status = ?, price = ?, payment_status = ?, initial_payment = ?, balance = ?, invoice_no = ?, billing_status = ?,
                 billing_date = ?, billing_checked_by = ?, audit_status = 'NOT REQUIRED',
                 billing_remarks = CONCAT(COALESCE(billing_remarks,''), '
', ?), updated_by = ?, updated_by_email = ?
             WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "sdsddsssssisi", $next_status, $final_amount, $payment_status, $paid_amount, $balance, $invoice_no, $payment_status, $billing_date, $checked_by, $billing_summary, $user_id, $email, $job_id);

        if (mysqli_stmt_execute($stmt)) {
            if ($isBillingQuotation) {
                jobsFlash("success", "Quotation amount confirmed by Billing. It is now back to the originating Branch for client confirmation.");
            } elseif ($is_initial_partial_verification) {
                if ($next_status === "CANCELLED") {
                    $nextPartialStage = "CANCELLED";
                } elseif ($next_status === "WAITING_FINAL_PAYMENT") {
                    $nextPartialStage = "WAITING_FINAL_PAYMENT";
                } else {
                    $nextPartialStage = "SM_PROCESSING";
                }
                $stageStmt = mysqli_prepare($conn, "UPDATE job_tickets SET partial_payment_stage = ?, billing_status = CASE WHEN ? = 'WAITING_FINAL_PAYMENT' THEN 'WAITING FOR BRANCH PAYMENT' ELSE billing_status END, audit_status = 'NOT REQUIRED' WHERE id = ?");
                mysqli_stmt_bind_param($stageStmt, "ssi", $nextPartialStage, $nextPartialStage, $job_id);
                mysqli_stmt_execute($stageStmt);
            } elseif ($billingIsExtendedPaymentRecord && !$isBillingQuotation && $next_status === "WAITING_FINAL_PAYMENT" && $balance > 0) {
                // Upgrade only legacy Partial Payment BackJobs / converted-Quotation
                // Jobs that reached Billing before their stage column was initialized.
                $stageStmt = mysqli_prepare($conn, "UPDATE job_tickets SET partial_payment_stage = 'WAITING_FINAL_PAYMENT', billing_status = 'WAITING FOR BRANCH PAYMENT', audit_status = 'NOT REQUIRED' WHERE id = ?");
                mysqli_stmt_bind_param($stageStmt, "i", $job_id);
                mysqli_stmt_execute($stageStmt);
            }
            $approvalLogId = jobsLog($conn, $job_id, $job["job_no"], "BILLING_PAYMENT_CHECK", $old_status, $next_status, $billing_summary, $user_id, $email);
            if ($payment_status !== "CANCELLED") {
                $jobAfterApproval = getJobTicket($conn, $job_id);
                if ($is_initial_partial_verification) {
                    $billingApprovalType = "FIRST_PARTIAL";
                } elseif ($billingIsBackJob) {
                    $billingApprovalType = "BACKJOB_PAYMENT";
                } elseif (jobsIsConvertedQuotationJob($job)) {
                    $billingApprovalType = "CONVERTED_QUOTATION";
                } else {
                    $billingApprovalType = "BILLING_PAYMENT";
                }
                $approvalId = jobsBillingCreateApprovalRecord($conn, $jobBeforeApproval, $jobAfterApproval, $billingApprovalType, $approvalLogId, $checked_by, $email);
                if ($approvalId <= 0) {
                    jobsBillingRestoreJobState($conn, $job_id, jobsBillingCaptureJobState($jobBeforeApproval));
                    jobsLog($conn, $job_id, $job["job_no"], "BILLING_APPROVAL_SAFETY_ROLLBACK", $next_status, $old_status, "Billing approval was automatically rolled back because the Undo safety record could not be created.", $user_id, $email);
                    jobsFlash("error", "Billing approval was not saved because the Undo safety record could not be created. Please try again.");
                    header("Location: " . jobsModeUrl("billing", $billingIsBackJob, "job_id=" . $job_id . "&focus=billing_action"));
                    exit;
                }
                $_SESSION["jobs_billing_last_approval_id"] = $approvalId;
            }
            if ($is_initial_partial_verification && $next_status === "CANCELLED") {
                jobsFlash("success", "Partial Payment verification was cancelled by Billing.");
            } elseif ($is_initial_partial_verification) {
                jobsFlash("success", $next_status === "WAITING_FINAL_PAYMENT"
                        ? "First Partial Payment verified. Goldsmith work is already complete, so the " . $billingRecordLabel . " returned to Branch for the second payment."
                        : "First Partial Payment verified by Billing. The " . $billingRecordLabel . " remains with the selected Goldsmith for processing.");
            } else {
                if ($next_status === "FOR_BRANCH_RELEASE") {
                    $stageStmt = mysqli_prepare($conn, "UPDATE job_tickets SET partial_payment_stage = CASE WHEN COALESCE(partial_payment_stage,'') <> '' THEN 'READY_FOR_BRANCH_RELEASE' ELSE partial_payment_stage END WHERE id = ?");
                    mysqli_stmt_bind_param($stageStmt, "i", $job_id);
                    mysqli_stmt_execute($stageStmt);
                    jobsFlash("success", "Billing approved. Undo is available if this was accidental.");
                } elseif ($next_status === "WAITING_FINAL_PAYMENT") {
                    jobsFlash("success", "Billing approval saved. Undo is available if this was accidental.");
                } else {
                    jobsFlash("success", "Billing approval saved. Undo is available if this was accidental.");
                }
            }
        } else {
            jobsFlash("error", "Failed to save billing payment details: " . mysqli_error($conn));
        }

        header("Location: " . jobsModeUrl($is_billing && !$is_admin ? "billing" : "billing_done", $billingIsBackJob));
        exit;
    }


    if ($action === "billing_undo_approval" && ($is_billing || $is_admin)) {
        $approvalId = intval($_POST["approval_id"] ?? 0);
        $reasonCode = strtoupper(trim((string)($_POST["undo_reason"] ?? "")));
        $reasonNote = trim((string)($_POST["undo_remarks"] ?? ""));
        if (strlen($reasonNote) > 500) $reasonNote = substr($reasonNote, 0, 500);
        $reasonOptions = jobsBillingApprovalReasonOptions();

        if ($approvalId <= 0 || !array_key_exists($reasonCode, $reasonOptions)) {
            jobsFlash("error", "Please select why you are reopening this Billing approval.");
            header("Location: " . jobsModeUrl("billing", $is_backjob_view));
            exit;
        }
        if ($reasonCode === "OTHER" && $reasonNote === "") {
            jobsFlash("error", "Please add a short remark for Other.");
            header("Location: " . jobsModeUrl("billing", $is_backjob_view));
            exit;
        }

        $approvalForRedirect = jobsBillingApprovalById($conn, $approvalId);
        $redirectJobId = intval($approvalForRedirect["job_id"] ?? 0);
        $redirectIsBackJob = false;
        if ($redirectJobId > 0) {
            $redirectJob = getJobTicket($conn, $redirectJobId);
            $redirectIsBackJob = $redirectJob ? jobsIsBackJobType($redirectJob["ticket_type"] ?? "JOB") : false;
        }

        mysqli_begin_transaction($conn);
        try {
            $approval = jobsBillingApprovalById($conn, $approvalId, true);
            if (!$approval) throw new Exception("Billing approval record not found.");

            $jobId = intval($approval["job_id"] ?? 0);
            $jobRowsForUpdate = jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE id = ? LIMIT 1 FOR UPDATE", "i", $jobId);
            $currentJob = $jobRowsForUpdate[0] ?? null;
            if (!$currentJob) throw new Exception("Job record not found.");
            $redirectJobId = $jobId;
            $redirectIsBackJob = jobsIsBackJobType($currentJob["ticket_type"] ?? "JOB");

            $blockedReason = jobsBillingApprovalDownstreamReason($conn, $approval, $currentJob);
            if ($blockedReason !== "") throw new Exception("Cannot reopen — " . $blockedReason);

            $jobBefore = json_decode((string)($approval["job_before_json"] ?? ""), true);
            if (!is_array($jobBefore) || !jobsBillingRestoreJobState($conn, $jobId, $jobBefore)) {
                throw new Exception("Unable to restore the previous Billing review state.");
            }

            $paymentUpdateId = intval($approval["payment_update_id"] ?? 0);
            if ($paymentUpdateId > 0) {
                $paymentBefore = json_decode((string)($approval["payment_update_before_json"] ?? ""), true);
                if (!is_array($paymentBefore) || !jobsBillingRestorePaymentState($conn, $paymentUpdateId, $paymentBefore)) {
                    throw new Exception("Unable to restore the payment review state.");
                }
            }

            $undoneBy = $full_name ? ($full_name . " (" . $email . ")") : $email;
            $now = date("Y-m-d H:i:s");
            $reasonLabel = $reasonOptions[$reasonCode];
            $reasonText = $reasonLabel . ($reasonNote !== "" ? " — " . $reasonNote : "");
            $modeLabel = jobsBillingApprovalIsQuickUndo($approval) ? "Quick Undo" : "Reopen Review";

            $stmt = mysqli_prepare($conn, "UPDATE job_billing_approval_actions
                SET status = 'UNDONE', undone_by = ?, undone_by_email = ?, undone_at = ?, undo_reason = ?, undo_remarks = ?
                WHERE id = ? AND status = 'ACTIVE'");
            mysqli_stmt_bind_param($stmt, "sssssi", $undoneBy, $email, $now, $reasonCode, $reasonNote, $approvalId);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) {
                throw new Exception("This Billing approval was already reopened or changed.");
            }

            $restoredStatus = (string)($jobBefore["status"] ?? "");
            $auditDetails = "Billing approval reopened.\nOriginal approval: " . jobsBillingApprovalTypeLabel($approval["approval_type"] ?? "")
                . "\nMode: " . $modeLabel
                . "\nReason: " . $reasonText
                . "\nOriginal approval by: " . (($approval["approved_by"] ?? "") ?: ($approval["approved_by_email"] ?? "-"))
                . "\nOriginal approval time: " . (($approval["approved_at"] ?? "") ?: "-");
            jobsLog($conn, $jobId, (string)($approval["job_no"] ?? $currentJob["job_no"] ?? ""), "BILLING_APPROVAL_UNDONE", (string)($currentJob["status"] ?? ""), $restoredStatus, $auditDetails, $user_id, $email);

            mysqli_commit($conn);
            if (intval($_SESSION["jobs_billing_last_approval_id"] ?? 0) === $approvalId) {
                unset($_SESSION["jobs_billing_last_approval_id"]);
            }
            jobsFlash("success", "Billing approval reopened. Reason saved: " . $reasonText . ". Please review the item again.");
        } catch (Exception $e) {
            mysqli_rollback($conn);
            jobsFlash("error", $e->getMessage());
        }

        $extra = $redirectJobId > 0 ? "job_id=" . $redirectJobId . "&focus=billing_action" : "";
        header("Location: " . jobsModeUrl("billing", $redirectIsBackJob, $extra));
        exit;
    }

    if (in_array($action, ["branch_receive", "branch_release"], true) && $is_branch) {
        $job_id = intval($_POST["job_id"] ?? 0);
        // Zero re-typing: release details come from the original ticket and session.
        $branch_release_remarks = "Released to client by Branch via ORDESK.";
        $customer_date_release = date("Y-m-d");

        $job = getJobTicket($conn, $job_id);
        if (!$job || strtoupper($job["request_branch"]) !== $branch) {
            jobsFlash("error", "Job ticket not found for your branch.");
            header("Location: jobs_ticketing.php?mode=for_receive");
            exit;
        }
        $releaseIsBackJob = jobsIsBackJobType($job["ticket_type"] ?? "JOB");
        $releaseRecordLabel = $releaseIsBackJob ? "BackJob" : "Job";

        if (!in_array($job["status"], ["FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE", "RELEASED_TO_BRANCH"], true)) {
            jobsFlash("error", "This job is not ready for client release.");
            header("Location: jobs_ticketing.php?mode=for_receive");
            exit;
        }
        if (empty($job["billing_date"])) {
            jobsFlash("error", "Billing has not completed this job yet.");
            header("Location: " . jobsModeUrl("my_jobs", jobsIsBackJobType($job["ticket_type"] ?? "JOB"), "job_id=" . $job_id));
            exit;
        }
        if (jobsIsConvertedQuotationJob($job) && !jobsConvertedQuotationCustomerReleaseReady($job)) {
            jobsFlash("error", "This job is not yet cleared by Billing for client release.");
            header("Location: " . jobsModeUrl("my_jobs", false, "job_id=" . $job_id));
            exit;
        }
        $isRegularPartialFlow = jobsIsRegularPartialPaymentFlow($job);
        if (jobsPendingPaymentUpdateCount($conn, $job_id) > 0) {
            jobsFlash("error", "Please wait for Billing to confirm the payment update before client release.");
            header("Location: " . jobsModeUrl("for_receive", jobsIsBackJobType($job["ticket_type"] ?? "JOB"), "job_id=" . $job_id));
            exit;
        }
        if (floatval($job["balance"] ?? 0) > 0 && jobsPaymentNeedsFollowup($job["payment_status"] ?? "")) {
            jobsFlash("error", "The remaining balance must be settled before client release.");
            header("Location: " . jobsModeUrl("for_receive", jobsIsBackJobType($job["ticket_type"] ?? "JOB"), "job_id=" . $job_id));
            exit;
        }
        if ($isRegularPartialFlow && !in_array(jobsPartialPaymentStage($job), ["READY_FOR_BRANCH_RELEASE", "READY_FOR_BRANCH_RECEIVE"], true)) {
            // PATCH 203: Do not block a Billing-cleared Partial Payment job because
            // of a stale stage value. Repair the stage before completing release.
            $stageStmt = mysqli_prepare($conn, "UPDATE job_tickets SET partial_payment_stage = 'READY_FOR_BRANCH_RELEASE' WHERE id = ?");
            mysqli_stmt_bind_param($stageStmt, "i", $job_id);
            if (!mysqli_stmt_execute($stageStmt)) {
                jobsFlash("error", "Unable to prepare this Job for client release. Please try again.");
                header("Location: " . jobsModeUrl("for_receive", $releaseIsBackJob, "job_id=" . $job_id));
                exit;
            }
            $job["partial_payment_stage"] = "READY_FOR_BRANCH_RELEASE";
        }

        $old_status = $job["status"];
        $next_status = "COMPLETED";
        $receive_at = date("Y-m-d H:i:s");
        $received_by = $full_name ? ($full_name . " (" . $email . ")") : $email;
        $customer_date_release_db = date("Y-m-d");

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE job_tickets
             SET status = ?, branch_receive_by = ?, branch_receive_at = ?, branch_release_remarks = ?, customer_date_release = ?,
                 billing_status = COALESCE(NULLIF(billing_status, ''), payment_status),
                 audit_status = 'NOT REQUIRED',
                 updated_by = ?, updated_by_email = ?
             WHERE id = ?
               AND status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','RELEASED_TO_BRANCH')"
        );
        mysqli_stmt_bind_param($stmt, "sssssisi", $next_status, $received_by, $receive_at, $branch_release_remarks, $customer_date_release_db, $user_id, $email, $job_id);

        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
            if ($isRegularPartialFlow) {
                $stageStmt = mysqli_prepare($conn, "UPDATE job_tickets SET partial_payment_stage = 'COMPLETED' WHERE id = ?");
                mysqli_stmt_bind_param($stageStmt, "i", $job_id);
                mysqli_stmt_execute($stageStmt);
            }
            jobsLog($conn, $job_id, $job["job_no"], "BRANCH_RELEASE_TO_CLIENT", $old_status, $next_status, $branch_release_remarks, $user_id, $email);
            jobsFlash("success", "Client release confirmed. " . $releaseRecordLabel . " " . $job["job_no"] . " is completed.");
        } elseif (mysqli_stmt_errno($stmt)) {
            jobsFlash("error", "Failed to confirm client release: " . mysqli_stmt_error($stmt));
        } else {
            jobsFlash("error", "This job was already released or its status changed. Refresh the queue to see the latest record.");
        }

        header("Location: " . jobsModeUrl("my_jobs", $releaseIsBackJob, "job_id=" . $job_id));
        exit;
    }

}

$mode = $_GET["mode"] ?? ($is_manager_oversight ? "dashboard" : ($is_branch ? "submit" : ($is_billing ? "billing" : "dashboard")));

if ($is_manager_oversight) {
    $allowed = ["all_active", "dashboard", "completed", "cancelled", "history"];
} elseif ($is_branch) {
    $allowed = ["submit", "my_jobs", "for_receive", "completed", "history"];
} elseif ($is_quotation_view && $is_billing && !$is_admin && !$is_sm) {
    $allowed = ["billing", "billing_done", "history"];
} elseif ($is_billing && !$is_admin && !$is_sm) {
    // Billing keeps a focused action queue, plus a separate all-branch monitoring view.
    $allowed = ["billing", "all_active", "payment_updates", "billing_done", "history"];
} else {
    // PATCH 172: SM / Stock Management can create Jobs, Quotations, and BackJobs.
    // Visibility/monitoring flow stays the same; only submit access is added here.
    $allowed = ["submit", "dashboard", "pending", "in_progress", "for_branch_receive", "billing_flow", "payment_updates", "completed", "cancelled", "reports", "history"];
}
// V2.958: Branch Findings dashboard is Billing + Admin only ($is_billing includes Admin).
if ($is_billing && !$is_branch) $allowed[] = "findings";
if (!in_array($mode, $allowed, true)) $mode = $allowed[0];
$findingsData = $mode === "findings" ? jobsFindingsData($conn) : null;
if ($mode === "findings") { // opening Branch Findings clears the sidebar badge + bell items for this user
    require_once __DIR__ . "/helpers/live_notifications.php";
    ordesk_live_mark_read($conn, intval($_SESSION["user_id"] ?? 0), ordesk_live_unread_admin_edit_keys($conn, intval($_SESSION["user_id"] ?? 0)));
}

$backjobStatusOptions = jobsBackJobStatusFilterOptions();
$backjob_status_filter = strtoupper(trim((string)($_GET["backjob_status"] ?? "")));
if (!$is_backjob_view || !array_key_exists($backjob_status_filter, $backjobStatusOptions)) {
    $backjob_status_filter = "";
}

$selected_id = intval($_GET["job_id"] ?? 0);
$selectedJob = $selected_id > 0 ? getJobTicket($conn, $selected_id) : null;
if ($selectedJob && $is_branch && strtoupper($selectedJob["request_branch"]) !== $branch) $selectedJob = null;
if ($selectedJob) {
    $selectedTicketType = $selectedJob["ticket_type"] ?? "JOB";
    if (jobsIsBackJobType($selectedTicketType) !== $is_backjob_view || jobsIsQuotationType($selectedTicketType) !== $is_quotation_view) {
        $selectedJob = null;
    }
}
// PATCH V2 399: normal Stock Control Monitoring is the OFJI workspace only.
// Keep Quotations and BackJobs in their own sidebar destinations and prevent a crafted
// normal-Job detail URL from opening another Goldsmith workspace through Monitoring.
if ($selectedJob
    && $jobs_stock_workspace_user
    && $jobs_stock_workspace === "monitoring"
    && in_array($jobs_stock_monitor_view, ["all", "completed", "cancelled"], true)
    && !$is_backjob_view
    && !$is_quotation_view
    && jobsNormalizeGoldsmith($selectedJob["process_goldsmith"] ?? $selectedJob["goldsmith"] ?? "") !== "OFJI") {
    $selectedJob = null;
}

$success = getJobsFlash("success");
$error = getJobsFlash("error");

$billingUndoReasonOptions = jobsBillingApprovalReasonOptions();
$billingLastApproval = null;
$billingLastApprovalBlockedReason = "";
$billingLastApprovalJob = null;
if (($is_billing || $is_admin) && intval($_SESSION["jobs_billing_last_approval_id"] ?? 0) > 0) {
    $billingLastApproval = jobsBillingApprovalById($conn, intval($_SESSION["jobs_billing_last_approval_id"]));
    if (!$billingLastApproval || strtoupper((string)($billingLastApproval["status"] ?? "")) !== "ACTIVE" || !jobsBillingApprovalIsQuickUndo($billingLastApproval)) {
        unset($_SESSION["jobs_billing_last_approval_id"]);
        $billingLastApproval = null;
    } else {
        $billingLastApprovalJob = getJobTicket($conn, intval($billingLastApproval["job_id"] ?? 0));
        $billingLastApprovalBlockedReason = jobsBillingApprovalDownstreamReason($conn, $billingLastApproval, $billingLastApprovalJob);
        if ($billingLastApprovalJob) {
            $lastIsBackJob = jobsIsBackJobType($billingLastApprovalJob["ticket_type"] ?? "JOB");
            $lastIsQuotation = jobsIsQuotationType($billingLastApprovalJob["ticket_type"] ?? "JOB");
            if ($lastIsBackJob !== $is_backjob_view || $lastIsQuotation !== $is_quotation_view) {
                $billingLastApproval = null;
            }
        }
    }
}

$jobsTypeWhere = jobsTypeWhere($is_backjob_view, "", $is_quotation_view);
$jobsTypeWhereLog = jobsTypeWhere($is_backjob_view, "j", $is_quotation_view);

$billingNeedsActionWhere = "(billing_date IS NULL OR COALESCE(payment_status,'') IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL')) AND COALESCE(billing_status,'') <> 'WAITING FOR BRANCH PAYMENT'";
$fullyPaidBillingWhere = "(UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID') AND billing_date IS NULL AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK'))";
$noChargeBillingWhere = "(UPPER(COALESCE(payment_status,'')) IN ('NO CHARGE / WARRANTY','NO CHARGE','WARRANTY') AND COALESCE(ticket_type,'JOB') <> 'BACKJOB' AND billing_date IS NULL AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK'))";

if ($is_quotation_view) {
    $pendingStatusSql = "'QTN_DRAFT'";
    $billingWhere = "status = 'QTN_SENT_TO_SM'";
    $auditWhere = "status IN ('QTN_DECLINED','QTN_CLIENT_DECLINED')";
    $receiveWhere = "status IN ('QTN_APPROVED','QTN_CLIENT_APPROVED')";
    $completedWhere = $is_manager_oversight ? "status = 'QTN_CONVERTED'" : "status IN ('QTN_CONVERTED','CANCELLED')";
} else {
    $pendingStatusSql = "'FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','WAITING_FINAL_PAYMENT'";
    $pendingPaymentUpdateExclusion = " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pending_payment WHERE pending_payment.job_id = job_tickets.id AND pending_payment.status = 'PENDING')";
    $pendingPaymentUpdateExists = "EXISTS (SELECT 1 FROM job_payment_updates pending_payment WHERE pending_payment.job_id = job_tickets.id AND pending_payment.status = 'PENDING')";
    // PATCH 249: one Billing action queue includes normal checks and additional/second payments.
    $billingWhere = "($fullyPaidBillingWhere OR $noChargeBillingWhere OR (partial_payment_stage = 'FIRST_PAYMENT_VERIFICATION') OR (status IN ('FOR_BILLING','FOR_VERIFICATION') AND $billingNeedsActionWhere AND COALESCE(partial_payment_stage,'') <> 'FINAL_PAYMENT_VERIFICATION') OR $pendingPaymentUpdateExists)";
    $auditWhere = "status IN ('CANCELLED')";
    $receiveWhere = "status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')";
    $completedWhere = "status = 'COMPLETED'";
}

$totalJobs = $is_branch ? jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere", "s", $branch) : jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere");
$pendingJobs = $is_branch ? jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere AND status IN ($pendingStatusSql)", "s", $branch) : jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere AND status IN ($pendingStatusSql)");
$billingJobs = $is_branch ? jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere AND $billingWhere", "s", $branch) : jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere AND $billingWhere");
$auditJobs = $is_branch ? jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere AND $auditWhere", "s", $branch) : jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere AND $auditWhere");
$forReceiveJobs = $is_branch ? jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere AND $receiveWhere", "s", $branch) : jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere AND $receiveWhere");
$completedJobs = $is_branch ? jobsCountPrepared($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere AND $completedWhere", "s", $branch) : jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere AND $completedWhere");
$secondPaymentPendingCount = (!$is_quotation_view) ? jobsPendingSecondPaymentCount($conn, $is_backjob_view) : 0;
$fullyPaidPendingCount = (!$is_quotation_view) ? jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere AND UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID') AND billing_date IS NULL AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK') AND NOT EXISTS (SELECT 1 FROM job_payment_updates pending_payment WHERE pending_payment.job_id = job_tickets.id AND pending_payment.status='PENDING')") : 0;
$noChargePendingCount = (!$is_quotation_view && !$is_backjob_view) ? jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $jobsTypeWhere AND UPPER(COALESCE(payment_status,'')) IN ('NO CHARGE / WARRANTY','NO CHARGE','WARRANTY') AND billing_date IS NULL AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK') AND NOT EXISTS (SELECT 1 FROM job_payment_updates pending_payment WHERE pending_payment.job_id = job_tickets.id AND pending_payment.status='PENDING')") : 0;
$otherBillingPendingCount = max(0, intval($billingJobs) - intval($fullyPaidPendingCount) - intval($noChargePendingCount));
$regularPaymentPendingCount = max(0, intval($billingJobs) - intval($secondPaymentPendingCount) - intval($noChargePendingCount));
$branchPaymentActionCount = ($is_branch && !$is_quotation_view) ? jobsBranchPaymentActionCount($conn, $branch, $is_backjob_view) : 0;
$branchFullPaymentFixCount = ($is_branch && !$is_quotation_view) ? jobsBranchFullPaymentFixCount($conn, $branch, $is_backjob_view) : 0;
$branchFirstFullPaymentFix = ($is_branch && !$is_quotation_view && $branchFullPaymentFixCount > 0) ? jobsBranchFirstFullPaymentFix($conn, $branch, $is_backjob_view) : null;
$branchFullPaymentFixUrl = $branchFirstFullPaymentFix ? jobsFullPaymentCorrectionUrl($branchFirstFullPaymentFix, $is_backjob_view) : jobsModeUrl("my_jobs", $is_backjob_view);
$branchNoChargeFixCount = ($is_branch && !$is_quotation_view) ? jobsBranchNoChargeFixCount($conn, $branch, $is_backjob_view) : 0;
$branchReceiveActionCount = ($is_branch && !$is_quotation_view) ? jobsBranchReceiveActionCount($conn, $branch, $is_backjob_view) : 0;
$branchReleasedTodayCount = 0;
$branchCompletedMonthCount = 0;
if ($is_branch && !$is_quotation_view) {
    $branchReleasedTodayCount = jobsCountPrepared(
        $conn,
        "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere AND status = 'COMPLETED' AND DATE(COALESCE(branch_receive_at, updated_at)) = CURDATE()",
        "s",
        $branch
    );
    $branchCompletedMonthCount = jobsCountPrepared(
        $conn,
        "SELECT COUNT(*) AS total FROM job_tickets WHERE request_branch = ? AND $jobsTypeWhere AND status = 'COMPLETED' AND YEAR(COALESCE(branch_receive_at, updated_at)) = YEAR(CURDATE()) AND MONTH(COALESCE(branch_receive_at, updated_at)) = MONTH(CURDATE())",
        "s",
        $branch
    );
}

function getJobsList($conn, $mode, $is_branch, $branch, $is_billing, $is_audit, $is_backjob_view, $backjob_status_filter = "", $is_quotation_view = false) {
    $typeWhere = jobsTypeWhere($is_backjob_view, "", $is_quotation_view);
    $statusWhere = $is_backjob_view ? jobsBackJobStatusFilterWhere($backjob_status_filter) : "";
    $billingNeedsActionWhere = "(billing_date IS NULL OR COALESCE(payment_status,'') IN ('PENDING PAYMENT','PARTIAL PAYMENT','FOR COLLECTION','FOR VERIFICATION','UNPAID','PARTIAL'))";
    $fullyPaidBillingWhere = "(UPPER(COALESCE(payment_status,'')) IN ('FULLY PAID','PAID') AND billing_date IS NULL AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK'))";
    $noChargeBillingWhere = "(UPPER(COALESCE(payment_status,'')) IN ('NO CHARGE / WARRANTY','NO CHARGE','WARRANTY') AND COALESCE(ticket_type,'JOB') <> 'BACKJOB' AND billing_date IS NULL AND UPPER(COALESCE(billing_status,'')) IN ('FOR VERIFICATION','FOR CHECKING','FOR BILLING','NEEDS BILLING CHECK'))";
    $pendingPaymentUpdateExclusion = " AND NOT EXISTS (SELECT 1 FROM job_payment_updates pending_payment WHERE pending_payment.job_id = job_tickets.id AND pending_payment.status = 'PENDING')";

    if ($is_quotation_view) {
        if ($is_branch) {
            if ($mode === "for_receive") return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere AND status IN ('QTN_APPROVED','QTN_CLIENT_APPROVED') ORDER BY updated_at DESC", "s", $branch);
            if ($mode === "completed") return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere AND status IN ('QTN_CLIENT_DECLINED','QTN_DECLINED','QTN_CONVERTED','CANCELLED') ORDER BY updated_at DESC", "s", $branch);
            if ($mode === "my_jobs") return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere AND status NOT IN ('QTN_APPROVED','QTN_CLIENT_APPROVED','QTN_CLIENT_DECLINED','QTN_DECLINED','QTN_CONVERTED','CANCELLED') ORDER BY updated_at DESC LIMIT 100", "s", $branch);
            return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere ORDER BY updated_at DESC LIMIT 100", "s", $branch);
        }
        if ($mode === "pending") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status = 'QTN_SENT_TO_SM' ORDER BY updated_at DESC");
        if ($mode === "billing" || $mode === "billing_flow") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status = 'QTN_SENT_TO_SM' ORDER BY updated_at DESC");
        if ($mode === "billing_done") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND billing_date IS NOT NULL ORDER BY updated_at DESC");
        if ($mode === "in_progress") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status = 'QTN_APPROVED' ORDER BY updated_at DESC");
        if ($mode === "cancelled") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status IN ('QTN_CLIENT_DECLINED','QTN_DECLINED','CANCELLED') ORDER BY updated_at DESC");
        if ($mode === "completed") {
            if (function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight()) {
                return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status = 'QTN_CONVERTED' ORDER BY updated_at DESC");
            }
            return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status IN ('QTN_CLIENT_DECLINED','QTN_DECLINED','QTN_CONVERTED','CANCELLED') ORDER BY updated_at DESC");
        }
        return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere ORDER BY updated_at DESC LIMIT 100");
    }

    if ($is_branch) {
        if ($mode === "for_receive") {
            $branchReceiveWhere = "status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')";
            return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere AND $branchReceiveWhere $statusWhere ORDER BY updated_at DESC", "s", $branch);
        }
        if ($mode === "completed") return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere AND status = 'COMPLETED' $statusWhere ORDER BY updated_at DESC", "s", $branch);
        if ($mode === "my_jobs") return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere AND status NOT IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','COMPLETED','CANCELLED','REJECTED') $statusWhere ORDER BY updated_at DESC LIMIT 100", "s", $branch);
        return jobsRowsPrepared($conn, "SELECT * FROM job_tickets WHERE request_branch = ? AND $typeWhere $statusWhere ORDER BY updated_at DESC LIMIT 100", "s", $branch);
    }

    if ($mode === "all_active") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status NOT IN ('COMPLETED','CANCELLED','REJECTED') $statusWhere ORDER BY updated_at DESC LIMIT 200");
    if ($mode === "pending") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status = 'FOR_GOLDSMITH' $statusWhere ORDER BY updated_at DESC");
    if ($mode === "in_progress") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','WAITING_FINAL_PAYMENT') $statusWhere ORDER BY updated_at DESC");
    if ($mode === "for_branch_receive") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status IN ('FOR_BILLING','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE') $statusWhere ORDER BY updated_at DESC");
    if ($mode === "billing_flow" || $mode === "billing") return jobsRows($conn, "SELECT job_tickets.*, EXISTS (SELECT 1 FROM job_payment_updates pending_payment_flag WHERE pending_payment_flag.job_id = job_tickets.id AND pending_payment_flag.status='PENDING') AS has_pending_payment_update FROM job_tickets WHERE $typeWhere AND ($fullyPaidBillingWhere OR $noChargeBillingWhere OR (partial_payment_stage = 'FIRST_PAYMENT_VERIFICATION') OR (status IN ('FOR_BILLING','FOR_VERIFICATION') AND $billingNeedsActionWhere AND COALESCE(partial_payment_stage,'') <> 'FINAL_PAYMENT_VERIFICATION') OR EXISTS (SELECT 1 FROM job_payment_updates pending_payment WHERE pending_payment.job_id = job_tickets.id AND pending_payment.status='PENDING')) $statusWhere ORDER BY CASE WHEN EXISTS (SELECT 1 FROM job_payment_updates pending_payment2 WHERE pending_payment2.job_id = job_tickets.id AND pending_payment2.status='PENDING') THEN 0 WHEN $noChargeBillingWhere THEN 1 WHEN $fullyPaidBillingWhere THEN 2 ELSE 3 END, updated_at ASC");
    if ($mode === "billing_done") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND billing_date IS NOT NULL $statusWhere ORDER BY updated_at DESC");
    if ($mode === "cancelled") return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status = 'CANCELLED' $statusWhere ORDER BY updated_at DESC");
    if ($mode === "completed") {
        if (function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight()) {
            return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status IN ('COMPLETED','PENDING_FINAL') $statusWhere ORDER BY updated_at DESC");
        }
        return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere AND status IN ('COMPLETED','PENDING_FINAL','CANCELLED') $statusWhere ORDER BY updated_at DESC");
    }
    return jobsRows($conn, "SELECT * FROM job_tickets WHERE $typeWhere $statusWhere ORDER BY updated_at DESC LIMIT 100");
}


// PATCH 372: ORDESK Smart Search + server-side pagination pilot.
// This is intentionally limited to normal Jobs list views first. Billing action queues
// keep their existing focused workflow until the same pattern is rolled out separately.
function jobsSmartListEnabled($mode) {
    return in_array($mode, [
        "dashboard", "all_active", "pending", "in_progress", "for_branch_receive",
        "completed", "cancelled", "my_jobs", "for_receive", "billing_done"
    ], true);
}

function jobsSmartListState($is_branch, $branch, $JOB_STATUSES, $BRANCHES, $is_quotation_view) {
    $search = trim((string)($_GET["q"] ?? ""));
    if (strlen($search) > 120) $search = substr($search, 0, 120);

    $branchFilter = strtoupper(trim((string)($_GET["branch_filter"] ?? "")));
    if ($is_branch) {
        $branchFilter = strtoupper(trim((string)$branch));
    } elseif ($branchFilter !== "" && !in_array($branchFilter, $BRANCHES, true)) {
        $branchFilter = "";
    }

    $statusFilter = strtoupper(trim((string)($_GET["status_filter"] ?? "")));
    if ($statusFilter !== "" && !in_array($statusFilter, $JOB_STATUSES, true)) {
        $statusFilter = "";
    }
    if ($is_quotation_view && $statusFilter !== "" && strpos($statusFilter, "QTN_") !== 0 && $statusFilter !== "CANCELLED") {
        $statusFilter = "";
    }
    if (!$is_quotation_view && strpos($statusFilter, "QTN_") === 0) {
        $statusFilter = "";
    }

    $dateFilter = trim((string)($_GET["date_filter"] ?? ""));
    if ($dateFilter !== "" && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $dateFilter)) $dateFilter = "";

    $monthFilter = trim((string)($_GET["month_filter"] ?? ""));
    if ($monthFilter !== "" && !preg_match('/^\\d{4}-\\d{2}$/', $monthFilter)) $monthFilter = "";

    $dateFrom = trim((string)($_GET["date_from"] ?? ""));
    if ($dateFrom !== "" && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $dateFrom)) $dateFrom = "";
    $dateTo = trim((string)($_GET["date_to"] ?? ""));
    if ($dateTo !== "" && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $dateTo)) $dateTo = "";

    $perPage = intval($_GET["per_page"] ?? 15);
    if (!in_array($perPage, [15, 25, 50], true)) $perPage = 15;

    $page = max(1, intval($_GET["page"] ?? 1));

    return [
        "q" => $search,
        "branch" => $branchFilter,
        "status" => $statusFilter,
        "date" => $dateFilter,
        "month" => $monthFilter,
        "date_from" => $dateFrom,
        "date_to" => $dateTo,
        "per_page" => $perPage,
        "page" => $page,
    ];
}

function jobsSmartBaseSpec($mode, $is_branch, $branch, $is_backjob_view, $backjob_status_filter, $is_quotation_view) {
    $typeWhere = jobsTypeWhere($is_backjob_view, "", $is_quotation_view);
    $statusWhere = $is_backjob_view ? jobsBackJobStatusFilterWhere($backjob_status_filter) : "";
    $where = [$typeWhere];
    $types = "";
    $params = [];

    if ($is_branch) {
        $where[] = "request_branch = ?";
        $types .= "s";
        $params[] = $branch;
    }

    if ($is_quotation_view) {
        if ($is_branch) {
            if ($mode === "for_receive") $where[] = "status IN ('QTN_APPROVED','QTN_CLIENT_APPROVED')";
            elseif ($mode === "completed") $where[] = "status IN ('QTN_CLIENT_DECLINED','QTN_DECLINED','QTN_CONVERTED','CANCELLED')";
            elseif ($mode === "my_jobs") $where[] = "status NOT IN ('QTN_APPROVED','QTN_CLIENT_APPROVED','QTN_CLIENT_DECLINED','QTN_DECLINED','QTN_CONVERTED','CANCELLED')";
        } else {
            if ($mode === "pending") $where[] = "status = 'QTN_SENT_TO_SM'";
            elseif ($mode === "in_progress") $where[] = "status = 'QTN_APPROVED'";
            elseif ($mode === "cancelled") $where[] = "status IN ('QTN_CLIENT_DECLINED','QTN_DECLINED','CANCELLED')";
            elseif ($mode === "completed") {
                if (function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight()) $where[] = "status = 'QTN_CONVERTED'";
                else $where[] = "status IN ('QTN_CLIENT_DECLINED','QTN_DECLINED','QTN_CONVERTED','CANCELLED')";
            } elseif ($mode === "billing_done") $where[] = "billing_date IS NOT NULL";
        }
    } else {
        if ($is_branch) {
            if ($mode === "for_receive") $where[] = "status IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')";
            elseif ($mode === "completed") $where[] = "status = 'COMPLETED'";
            elseif ($mode === "my_jobs") $where[] = "status NOT IN ('FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','COMPLETED','CANCELLED','REJECTED')";
        } else {
            if ($mode === "all_active") $where[] = "status NOT IN ('COMPLETED','CANCELLED','REJECTED')";
            elseif ($mode === "pending") $where[] = "status = 'FOR_GOLDSMITH'";
            elseif ($mode === "in_progress") $where[] = "status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','WAITING_FINAL_PAYMENT')";
            elseif ($mode === "for_branch_receive") $where[] = "status IN ('FOR_BILLING','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')";
            elseif ($mode === "billing_done") $where[] = "billing_date IS NOT NULL";
            elseif ($mode === "cancelled") $where[] = "status = 'CANCELLED'";
            elseif ($mode === "completed") {
                if (function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight()) $where[] = "status IN ('COMPLETED','PENDING_FINAL')";
                else $where[] = "status IN ('COMPLETED','PENDING_FINAL','CANCELLED')";
            }
        }
    }

    $whereSql = implode(" AND ", array_filter($where));
    if ($statusWhere !== "") $whereSql .= $statusWhere;

    return ["where" => $whereSql, "types" => $types, "params" => $params, "order" => "updated_at DESC, id DESC"];
}

function jobsSmartApplyFilters($spec, $state, $is_branch) {
    $whereSql = $spec["where"];
    $types = $spec["types"];
    $params = $spec["params"];

    if ($state["q"] !== "") {
        $like = "%" . $state["q"] . "%";
        $compact = preg_replace('/[^A-Z0-9]+/', '', strtoupper($state["q"]));
        $compactLike = "%" . $compact . "%";
        $whereSql .= " AND (job_no LIKE ? OR rr_no LIKE ? OR customer_name LIKE ? OR contact_no LIKE ? OR request_branch LIKE ? OR item_category LIKE ? OR items_description LIKE ? OR jobs_description LIKE ? OR process_goldsmith LIKE ? OR source_quotation_no LIKE ? OR converted_job_no LIKE ? OR REPLACE(REPLACE(REPLACE(UPPER(job_no),'-',''),' ',''),'/','') LIKE ?)";
        $types .= str_repeat("s", 12);
        $params = array_merge($params, array_fill(0, 11, $like), [$compactLike]);
    }

    if (!$is_branch && $state["branch"] !== "") {
        $whereSql .= " AND request_branch = ?";
        $types .= "s";
        $params[] = $state["branch"];
    }

    if ($state["status"] !== "") {
        $whereSql .= " AND status = ?";
        $types .= "s";
        $params[] = $state["status"];
    }

    if ($state["date"] !== "") {
        $whereSql .= " AND DATE(created_at) = ?";
        $types .= "s";
        $params[] = $state["date"];
    } elseif ($state["month"] !== "") {
        $whereSql .= " AND DATE_FORMAT(created_at, '%Y-%m') = ?";
        $types .= "s";
        $params[] = $state["month"];
    }
    // PATCH V2 400: Monitoring date ranges always filter by ticket submission date.
    // due_date is a workflow deadline and must never change which records match a submitted-date search.
    if (($state["date_from"] ?? "") !== "") {
        $whereSql .= " AND DATE(created_at) >= ?";
        $types .= "s";
        $params[] = $state["date_from"];
    }
    if (($state["date_to"] ?? "") !== "") {
        $whereSql .= " AND DATE(created_at) <= ?";
        $types .= "s";
        $params[] = $state["date_to"];
    }

    $spec["where"] = $whereSql;
    $spec["types"] = $types;
    $spec["params"] = $params;
    return $spec;
}

function jobsSmartFetchPage($conn, $spec, $state) {
    $countSql = "SELECT COUNT(*) AS total FROM job_tickets WHERE " . $spec["where"];
    $total = $spec["types"] !== ""
        ? jobsCountPrepared($conn, $countSql, $spec["types"], ...$spec["params"])
        : jobsCount($conn, $countSql);

    $perPage = intval($state["per_page"]);
    $pageCount = max(1, (int)ceil(max(0, $total) / max(1, $perPage)));
    $page = min(max(1, intval($state["page"])), $pageCount);
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT * FROM job_tickets WHERE " . $spec["where"] . " ORDER BY " . $spec["order"] . " LIMIT ? OFFSET ?";
    $types = $spec["types"] . "ii";
    $params = array_merge($spec["params"], [$perPage, $offset]);
    $rows = jobsRowsPrepared($conn, $sql, $types, ...$params);

    return [
        "rows" => $rows,
        "total" => intval($total),
        "page" => $page,
        "pages" => $pageCount,
        "per_page" => $perPage,
        "from" => $total > 0 ? $offset + 1 : 0,
        "to" => min($offset + $perPage, intval($total)),
    ];
}

function jobsSmartStateExtra($extra = "") {
    $params = [];
    foreach (["workspace", "view", "queue", "q", "branch_filter", "status_filter", "date_filter", "month_filter", "date_from", "date_to", "backjob_status", "per_page", "page"] as $key) {
        if (isset($_GET[$key]) && (string)$_GET[$key] !== "") $params[$key] = (string)$_GET[$key];
    }
    if ($extra !== "") {
        $extraParams = [];
        parse_str($extra, $extraParams);
        foreach ($extraParams as $key => $value) $params[$key] = $value;
    }
    return http_build_query($params);
}

function jobsSmartPageUrl($page) {
    $params = $_GET;
    unset($params["job_id"], $params["ajax"]);
    $params["page"] = max(1, intval($page));
    return "jobs_ticketing.php?" . http_build_query($params);
}

function jobsSmartRecordUrl($mode, $is_backjob_view, $jobId, $is_quotation_view = false, $extra = "") {
    $parts = [];
    if ($extra !== "") parse_str($extra, $parts);
    $parts["job_id"] = intval($jobId);
    $state = jobsSmartStateExtra(http_build_query($parts));
    return jobsModeUrl($mode, $is_backjob_view, $state, $is_quotation_view);
}

// PATCH V2 376: normal list records now open as a dedicated detail screen.
// Keep the Smart Search / filter / pagination state so Back returns users to the
// exact list context they came from instead of rebuilding or appending details below it.
function jobsDedicatedDetailBackUrl() {
    $params = $_GET;
    unset($params["job_id"], $params["focus"], $params["ajax"]);
    return "jobs_ticketing.php?" . http_build_query($params);
}

function jobsDedicatedDetailBackLabel($mode, $isBackJob = false, $isQuotation = false) {
    if (function_exists("ordesk_is_stock_team") && ordesk_is_stock_team()) {
        $workspace = strtolower(trim((string)($_GET["workspace"] ?? "")));
        if ($workspace === "work_queue") return "Back to Work Queue";
        if ($workspace === "monitoring") return "Back to Jobs Monitoring";
        if ($workspace === "overview") return "Back to Jobs Overview";
        if ($workspace === "create_submit") return "Back to Create / Submit";
    }
    if ($isQuotation) {
        if ($mode === "completed") return "Back to Closed Quotations";
        if ($mode === "for_receive") return "Back to Ready to Convert";
        return "Back to Quotations";
    }
    if ($isBackJob) {
        if ($mode === "completed") return "Back to Completed BackJobs";
        if ($mode === "cancelled") return "Back to Cancelled BackJobs";
        return "Back to BackJobs";
    }
    if ($mode === "completed") return "Back to Completed Jobs";
    if ($mode === "cancelled") return "Back to Cancelled Jobs";
    if ($mode === "pending") return "Back to Jobs for Goldsmith";
    if ($mode === "in_progress") return "Back to Goldsmith Progress";
    if ($mode === "for_branch_receive" || $mode === "for_receive") return "Back to Branch Release";
    return "Back to Jobs";
}

function jobsSmartStatusOptions($JOB_STATUSES, $is_quotation_view) {
    $options = [];
    foreach ($JOB_STATUSES as $status) {
        $isQuotationStatus = strpos($status, "QTN_") === 0;
        if ($is_quotation_view && !$isQuotationStatus && $status !== "CANCELLED") continue;
        if (!$is_quotation_view && $isQuotationStatus) continue;
        $options[$status] = jobsDisplayStatus($status);
    }
    return $options;
}

function renderJobsSmartFilters($state, $is_branch, $BRANCHES, $JOB_STATUSES, $is_quotation_view, $mode, $is_backjob_view, $backjob_status_filter = "", $backjobStatusOptions = []) {
    $statusOptions = jobsSmartStatusOptions($JOB_STATUSES, $is_quotation_view);
    $hasFilters = $state["q"] !== "" || (!$is_branch && $state["branch"] !== "") || $state["status"] !== "" || $state["date"] !== "" || $state["month"] !== "" || ($is_backjob_view && $backjob_status_filter !== "");
    $ticketType = $is_quotation_view ? "quotation" : ($is_backjob_view ? "backjob" : "job");
    ?>
    <form method="GET" action="jobs_ticketing.php" class="jobs-smart-filter" data-jobs-smart-filter autocomplete="off">
        <input type="hidden" name="mode" value="<?php echo h($mode); ?>">
        <input type="hidden" name="ticket_type" value="<?php echo h($ticketType); ?>">
        <div class="jobs-smart-search" data-jobs-smart-search>
            <span class="jobs-smart-search-icon" aria-hidden="true">⌕</span>
            <input type="search" name="q" value="<?php echo h($state["q"]); ?>" placeholder="Search job no., client name, reference..." aria-label="Search Jobs" data-jobs-search-input>
            <button type="button" class="jobs-smart-clear" data-jobs-search-clear aria-label="Clear search" <?php echo $state["q"] === "" ? "hidden" : ""; ?>>×</button>
            <div class="jobs-smart-suggestions" data-jobs-suggestions hidden></div>
        </div>
        <?php if (!$is_branch): ?>
        <select name="branch_filter" aria-label="Filter by branch" data-jobs-auto-filter>
            <option value="">All Branches</option>
            <?php foreach ($BRANCHES as $branchOption): ?><option value="<?php echo h($branchOption); ?>" <?php echo $state["branch"] === $branchOption ? "selected" : ""; ?>><?php echo h(jobsBranchLabel($branchOption)); ?></option><?php endforeach; ?>
        </select>
        <?php endif; ?>
        <select name="status_filter" aria-label="Filter by status" data-jobs-auto-filter>
            <option value="">All Statuses</option>
            <?php foreach ($statusOptions as $statusKey => $statusLabel): ?><option value="<?php echo h($statusKey); ?>" <?php echo $state["status"] === $statusKey ? "selected" : ""; ?>><?php echo h($statusLabel); ?></option><?php endforeach; ?>
        </select>
        <?php if ($is_backjob_view && !empty($backjobStatusOptions)): ?>
        <select name="backjob_status" aria-label="Filter BackJobs workflow" data-jobs-auto-filter>
            <?php foreach ($backjobStatusOptions as $statusKey => $statusLabel): ?><option value="<?php echo h($statusKey); ?>" <?php echo $backjob_status_filter === $statusKey ? "selected" : ""; ?>><?php echo h($statusLabel); ?></option><?php endforeach; ?>
        </select>
        <?php endif; ?>
        <input type="date" name="date_filter" value="<?php echo h($state["date"]); ?>" aria-label="Filter by exact created date" title="Created date" data-jobs-date-filter>
        <input type="month" name="month_filter" value="<?php echo h($state["month"]); ?>" aria-label="Filter by created month" title="Created month" data-jobs-month-filter>
        <div class="jobs-smart-filter-actions">
            <?php if ($hasFilters): ?><a class="jobs-smart-reset" href="<?php echo h(jobsModeUrl($mode, $is_backjob_view, "", $is_quotation_view)); ?>">Clear Filters</a><?php endif; ?>
        </div>
    </form>
    <?php
}

function renderJobsSmartMeta($pageInfo) {
    if (!$pageInfo) return;
    $total = intval($pageInfo["total"] ?? 0);
    $perPage = intval($pageInfo["per_page"] ?? 15);
    ?>
    <div class="jobs-list-meta">
        <div class="jobs-result-count"><?php if ($total > 0): ?>Showing <?php echo intval($pageInfo["from"]); ?>–<?php echo intval($pageInfo["to"]); ?> of <?php echo $total; ?> record<?php echo $total === 1 ? "" : "s"; ?><?php else: ?>0 records<?php endif; ?></div>
        <form method="GET" action="jobs_ticketing.php" class="jobs-per-page-form" data-jobs-per-page-form>
            <?php foreach ($_GET as $key => $value): if (in_array($key, ["per_page", "page", "job_id", "ajax"], true) || is_array($value)) continue; ?><input type="hidden" name="<?php echo h($key); ?>" value="<?php echo h($value); ?>"><?php endforeach; ?>
            <span>Show</span>
            <select name="per_page" aria-label="Records per page" data-jobs-per-page><?php foreach ([15,25,50] as $size): ?><option value="<?php echo $size; ?>" <?php echo $perPage === $size ? "selected" : ""; ?>><?php echo $size; ?></option><?php endforeach; ?></select>
            <span>per page</span>
        </form>
    </div>
    <?php
}

function renderJobsSmartPagination($pageInfo) {
    if (!$pageInfo) return;
    $page = intval($pageInfo["page"] ?? 1);
    $pages = intval($pageInfo["pages"] ?? 1);
    ?>
    <?php if ($pages > 1): ?>
    <nav class="jobs-pagination" aria-label="Jobs pages">
        <a class="jobs-page-btn <?php echo $page <= 1 ? "disabled" : ""; ?>" <?php if ($page > 1): ?>href="<?php echo h(jobsSmartPageUrl($page - 1)); ?>"<?php else: ?>aria-disabled="true"<?php endif; ?>>‹ Previous</a>
        <div class="jobs-page-numbers">
            <?php
            $show = [1, $pages, $page - 1, $page, $page + 1];
            if ($page <= 3) $show = array_merge($show, [2,3,4]);
            if ($page >= $pages - 2) $show = array_merge($show, [$pages-1,$pages-2,$pages-3]);
            $show = array_values(array_unique(array_filter($show, function ($n) use ($pages) { return $n >= 1 && $n <= $pages; })));
            sort($show);
            $last = 0;
            foreach ($show as $n):
                if ($last && $n > $last + 1): ?><span class="jobs-page-ellipsis">…</span><?php endif; ?>
                <a class="jobs-page-number <?php echo $n === $page ? "active" : ""; ?>" href="<?php echo h(jobsSmartPageUrl($n)); ?>" <?php echo $n === $page ? 'aria-current="page"' : ''; ?>><?php echo $n; ?></a>
                <?php $last = $n; endforeach; ?>
        </div>
        <a class="jobs-page-btn <?php echo $page >= $pages ? "disabled" : ""; ?>" <?php if ($page < $pages): ?>href="<?php echo h(jobsSmartPageUrl($page + 1)); ?>"<?php else: ?>aria-disabled="true"<?php endif; ?>>Next ›</a>
        <span class="jobs-mobile-page">Page <?php echo $page; ?> of <?php echo $pages; ?></span>
    </nav>
    <?php endif; ?>
    <?php
}

$jobsSmartEnabled = jobsSmartListEnabled($mode);
$jobsSmartState = jobsSmartListState($is_branch, $branch, $JOB_STATUSES, $BRANCHES, $is_quotation_view);
$jobsSmartPageInfo = null;

if ($jobsSmartEnabled) {
    $jobsSmartSpec = jobsSmartBaseSpec($mode, $is_branch, $branch, $is_backjob_view, $backjob_status_filter, $is_quotation_view);

    // PATCH V2 402: Stock Control Monitoring is a submission-date monitoring workspace.
    // Keep OFJI Jobs, Quotations and BackJobs in a stable newest-submitted-first order.
    // Do not sort these pages by updated_at because later workflow activity would reshuffle
    // older tickets and make month/date-filter results appear out of chronological order.
    if ($jobs_stock_workspace_user && $jobs_stock_workspace === "monitoring") {
        $jobsSmartSpec["order"] = "created_at DESC, id DESC";
    }

    // PATCH V2 399: the Stock Control "OFJI Jobs" destination must never mix in
    // OFAR / OMOA / OBIC / SWASIA processing rows. Scope both the list and AJAX
    // search suggestions at SQL level so pagination/counts stay accurate.
    if ($jobs_stock_workspace_user
        && $jobs_stock_workspace === "monitoring"
        && in_array($jobs_stock_monitor_view, ["all", "completed", "cancelled"], true)
        && !$is_backjob_view
        && !$is_quotation_view) {
        $jobsSmartSpec["where"] .= " AND UPPER(TRIM(COALESCE(process_goldsmith,''))) = 'OFJI'";
    }

    $jobsSmartSpec = jobsSmartApplyFilters($jobsSmartSpec, $jobsSmartState, $is_branch);

    if (($_GET["ajax"] ?? "") === "jobs_suggestions") {
        header("Content-Type: application/json; charset=utf-8");
        if ($jobsSmartState["q"] === "") {
            echo json_encode(["results" => []]);
            exit;
        }
        $suggestSql = "SELECT id, job_no, customer_name, request_branch, status, created_at FROM job_tickets WHERE " . $jobsSmartSpec["where"] . " ORDER BY " . $jobsSmartSpec["order"] . " LIMIT 6";
        $suggestRows = $jobsSmartSpec["types"] !== ""
            ? jobsRowsPrepared($conn, $suggestSql, $jobsSmartSpec["types"], ...$jobsSmartSpec["params"])
            : jobsRows($conn, $suggestSql);
        $results = [];
        foreach ($suggestRows as $row) {
            $results[] = [
                "job_no" => (string)($row["job_no"] ?? ""),
                "customer" => (string)($row["customer_name"] ?? ""),
                "branch" => jobsBranchLabel((string)($row["request_branch"] ?? "")),
                "status" => jobsDisplayStatus((string)($row["status"] ?? "")),
                "date" => !empty($row["created_at"]) ? date("M d, Y", strtotime($row["created_at"])) : "",
                "url" => jobsSmartRecordUrl($mode, $is_backjob_view, intval($row["id"] ?? 0), $is_quotation_view),
            ];
        }
        echo json_encode(["results" => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $jobsSmartPageInfo = jobsSmartFetchPage($conn, $jobsSmartSpec, $jobsSmartState);
    $jobsSmartState["page"] = $jobsSmartPageInfo["page"];
    $jobRows = $jobsSmartPageInfo["rows"];
} else {
    $jobRows = in_array($mode, ["dashboard", "all_active", "pending", "in_progress", "billing_flow", "for_branch_receive", "completed", "cancelled", "my_jobs", "for_receive", "billing", "billing_done"], true)
        ? getJobsList($conn, $mode, $is_branch, $branch, $is_billing, $is_audit, $is_backjob_view, $backjob_status_filter, $is_quotation_view)
        : [];
}

// PATCH 249: optional task chips filter the same unified queue without creating extra sidebar pages.
$billingTaskFilter = strtolower(trim((string)($_GET["task"] ?? "")));
if ($is_billing && !$is_admin && !$is_sm && !$is_quotation_view && $mode === "billing" && in_array($billingTaskFilter, ["payment", "second", "no_charge"], true)) {
    $jobRows = array_values(array_filter($jobRows, function ($row) use ($billingTaskFilter) {
        $hasSecond = intval($row["has_pending_payment_update"] ?? 0) > 0;
        $isNoCharge = jobsIsNoChargePayment($row);
        if ($billingTaskFilter === "second") return $hasSecond;
        if ($billingTaskFilter === "no_charge") return !$hasSecond && $isNoCharge;
        return !$hasSecond && !$isNoCharge;
    }));
}

// PATCH V2 398: Billing users no longer auto-open the first pending Job.
// The queue stays a clean full-width list until the user explicitly clicks Review/View.
$jobsBillingDedicatedDetail = $is_billing
    && !$is_admin
    && !$is_sm
    && !$is_quotation_view
    && $mode === "billing"
    && $selectedJob !== null
    && intval($_GET["job_id"] ?? 0) > 0;

$jobsStockWorkQueueDetail = $jobs_stock_workspace_user
    && $jobs_stock_workspace === "work_queue"
    && $selectedJob !== null
    && intval($_GET["job_id"] ?? 0) > 0
    && intval($_GET["queue_detail"] ?? 0) === 1;
$jobsDedicatedDetail = !$jobsStockWorkQueueDetail
    && $selectedJob !== null
    && intval($_GET["job_id"] ?? 0) > 0
    && ($jobsSmartEnabled || $jobsBillingDedicatedDetail);
$jobsDedicatedBackUrl = $jobsDedicatedDetail
    ? ($jobsBillingDedicatedDetail ? jobsModeUrl("billing", $is_backjob_view) : jobsDedicatedDetailBackUrl())
    : "";
$jobsDedicatedBackLabel = $jobsDedicatedDetail
    ? ($jobsBillingDedicatedDetail ? "Back to Jobs Billing" : jobsDedicatedDetailBackLabel($mode, $is_backjob_view, $is_quotation_view))
    : "";

$paymentUpdateRows = ($mode === "payment_updates" && !$is_quotation_view) ? jobsPaymentUpdatesQueue($conn, $is_backjob_view) : [];

$historyRows = $mode === "history" ? jobsRows($conn, "SELECT l.* FROM job_ticket_logs l JOIN job_tickets j ON j.id = l.job_id WHERE $jobsTypeWhereLog ORDER BY l.created_at DESC LIMIT 150") : [];
if ($is_branch && $mode === "history") {
    $historyRows = jobsRowsPrepared($conn, "SELECT l.* FROM job_ticket_logs l JOIN job_tickets j ON j.id = l.job_id WHERE j.request_branch = ? AND $jobsTypeWhereLog ORDER BY l.created_at DESC LIMIT 150", "s", $branch);
}

function renderJobsTabs($mode, $is_branch, $is_billing, $is_audit, $is_sm, $is_admin, $is_backjob_view, $backjob_status_filter = "", $backjobStatusOptions = [], $is_quotation_view = false) {
    $workspaceValue = $is_quotation_view ? "quotation" : ($is_backjob_view ? "backjob" : "job");
    $jobsWorkspaceMode = $is_branch ? 'my_jobs' : ($is_billing ? 'billing' : 'dashboard');
    $quotationWorkspaceMode = $is_branch ? 'my_jobs' : 'dashboard';
    echo '<div class="workspace-switch">';
    echo '<a class="workspace-pill ' . (!$is_backjob_view && !$is_quotation_view ? 'active' : '') . '" href="jobs_ticketing.php?mode=' . $jobsWorkspaceMode . '">Jobs</a>';
    echo '<a class="workspace-pill ' . ($is_quotation_view ? 'active' : '') . '" href="jobs_ticketing.php?mode=' . $quotationWorkspaceMode . '&ticket_type=quotation">Quotations</a>';
    echo '<a class="workspace-pill ' . ($is_backjob_view ? 'active' : '') . '" href="jobs_ticketing.php?mode=' . $jobsWorkspaceMode . '&ticket_type=backjob">BackJobs</a>';
    echo '</div>';

    $managerOversight = function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight();
    if ($managerOversight) {
        $tabs = $is_quotation_view
            ? ["dashboard" => "All Quotations", "completed" => "Converted", "cancelled" => "Cancelled", "history" => "History"]
            : ["dashboard" => ($is_backjob_view ? "All BackJobs" : "All Jobs"), "completed" => "Completed", "cancelled" => "Cancelled", "history" => "History"];
        echo '<div class="billing-view-tabs" role="navigation" aria-label="Manager read-only Jobs views">';
        foreach ($tabs as $viewKey => $viewLabel) {
            $active = $mode === $viewKey ? ' active' : '';
            echo '<a class="billing-view-tab' . $active . '" href="' . h(jobsModeUrl($viewKey, $is_backjob_view, "", $is_quotation_view)) . '">' . h($viewLabel) . '</a>';
        }
        echo '</div>';
        return;
    }

    if ($is_branch) {
        $tabs = $is_quotation_view
            ? ["my_jobs" => "Active", "for_receive" => "Ready to Convert", "completed" => "Closed"]
            : ["my_jobs" => "Active", "for_receive" => "Ready for Release", "completed" => "Completed"];
        echo '<div class="branch-view-bar">';
        echo '<div class="branch-friendly-tabs" role="navigation" aria-label="Ticket views">';
        foreach ($tabs as $key => $label) {
            $active = $mode === $key ? ' active' : '';
            echo '<a class="branch-friendly-tab' . $active . '" href="' . h(jobsModeUrl($key, $is_backjob_view, "", $is_quotation_view)) . '">' . h($label) . '</a>';
        }
        echo '</div>';
        echo '<div class="branch-view-actions">';
        echo '<a class="btn btn-light" href="' . h(jobsModeUrl("history", $is_backjob_view, "", $is_quotation_view)) . '">History</a>';
        echo '<a class="btn btn-primary" href="' . h(jobsModeUrl("submit", $is_backjob_view, "", $is_quotation_view)) . '">+ ' . h($is_quotation_view ? "New Quotation" : ($is_backjob_view ? "New BackJob" : "New Job")) . '</a>';
        echo '</div></div>';
        return;
    }

    if ($is_billing && !$is_admin && !$is_sm && !$is_quotation_view) {
        $billingViews = [
            "billing" => "Needs Action",
            "all_active" => "All Active",
            "billing_done" => "Done",
            "history" => "History"
        ];
        echo '<div class="billing-view-tabs" role="navigation" aria-label="Billing Jobs views">';
        foreach ($billingViews as $viewKey => $viewLabel) {
            $active = $mode === $viewKey ? ' active' : '';
            echo '<a class="billing-view-tab' . $active . '" href="' . h(jobsModeUrl($viewKey, $is_backjob_view)) . '">' . h($viewLabel) . '</a>';
        }
        echo '</div>';
        return;
    }

    // PATCH 373: Stock Control/System Admin use the existing sidebar + workspace pills.
    // The old View dropdown duplicated those navigation controls and has been removed.
    return;
}

function renderJobForm($is_branch, $branch, $BRANCHES, $JOB_CATEGORIES, $JOB_SOURCES, $OCAMPOS_ITEM_CATEGORIES, $GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS, $JOB_SERVICE_OPTIONS, $is_backjob_view, $is_quotation_view = false) {
    ?>
    <div class="panel jobs-form-panel" data-quotation-default="<?php echo $is_quotation_view ? "1" : "0"; ?>">
        <div class="quotation-form-head">
            <div>
                <h2><?php echo $is_quotation_view ? "Create Quotation" : ($is_backjob_view ? "Submit BackJob" : "Submit Job Ticket"); ?></h2>
                <p class="panel-sub"><?php echo $is_quotation_view ? "Enter the quotation once and send it to Stock Control. After approval, the Branch converts it to a Job and selects the actual Goldsmith." : ($is_backjob_view ? "Submit a customer BackJob and route it directly to the selected Goldsmith processor." : "Submit a customer Job and route it directly to the selected Goldsmith processor. Select Quotation as source when creating a quotation."); ?></p>
            </div>
            <?php if ($is_quotation_view): ?><span class="pill orange">QTN WORKSPACE</span><?php endif; ?>
        </div>
        <form method="POST" enctype="multipart/form-data" autocomplete="off" data-job-create-form data-payment-foundation-form <?php echo $is_backjob_view ? "data-backjob-charge-form" : ""; ?>>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create_job">
            <!-- PATCH 161: main item category removed; use per-item category rows only -->
            <input type="hidden" name="ticket_type" value="<?php echo $is_quotation_view ? "quotation" : ($is_backjob_view ? "backjob" : "job"); ?>" data-ticket-type-field>

            <div class="quotation-note" data-quotation-note>
                <b>Quotation mode</b>
                <span>Payment and Goldsmith details are added later. Stock Control reviews the quotation first; the Branch completes the final amount and payment details when converting it to a Job.</span>
            </div>

            <div class="form-grid">
                <?php if (!$is_branch): ?>
                    <div><label>Branch</label><select name="request_branch" required><option value="">Select Branch</option><?php foreach ($BRANCHES as $b): ?><option value="<?php echo h($b); ?>"><?php echo h(jobsBranchLabel($b)); ?></option><?php endforeach; ?></select></div>
                <?php else: ?>
                    <div><label>Branch</label><input type="text" value="<?php echo h(jobsBranchLabel($branch)); ?>" readonly></div>
                <?php endif; ?>

                <div><label>Branch Staff</label><input type="text" name="staff_name" placeholder="Staff name" autocomplete="off"></div>
                <div><label>Customer</label><input type="text" name="customer_name" placeholder="Customer name" autocomplete="off"></div>
                <div><label>Contact #</label><input type="text" name="contact_no" placeholder="09XXXXXXXXX" autocomplete="off"></div>
                <div>
                    <label>Source</label>
                    <select name="source" data-source-select <?php echo $is_quotation_view ? "disabled" : ""; ?>>
                        <option value="">Select Source</option>
                        <?php foreach ($JOB_SOURCES as $source): ?><?php if (!$is_quotation_view && $source === "QUOTATION") continue; ?><option value="<?php echo h($source); ?>" <?php echo ($is_quotation_view && $source === "QUOTATION") ? "selected" : ""; ?>><?php echo h($source); ?></option><?php endforeach; ?>
                    </select>
                    <?php if ($is_quotation_view): ?><input type="hidden" name="source" value="QUOTATION"><?php endif; ?>
                </div>
                <div><label><?php echo $is_backjob_view ? "LWF # (OLD)" : "LWF #"; ?> <span class="required-mark">*</span></label><input type="text" name="rr_no" inputmode="numeric" pattern="[0-9]*" autocomplete="off" data-numeric-only placeholder="Numbers only" required></div>
                <?php if ($is_backjob_view): ?>
                    <div><label>LWF From # <span class="required-mark">*</span></label><input type="text" name="lwf_from_no" inputmode="numeric" pattern="[0-9]*" autocomplete="off" data-numeric-only placeholder="Numbers only" required></div>
                    <div><label>LWF To # <span class="required-mark">*</span></label><input type="text" name="lwf_to_no" inputmode="numeric" pattern="[0-9]*" autocomplete="off" data-numeric-only placeholder="Numbers only" required></div>
                <?php else: ?>
                    <div data-hide-for-quotation><label>Alliance Number <span class="required-mark">*</span></label><input type="text" name="alliance_no" inputmode="numeric" pattern="[0-9]*" autocomplete="off" data-numeric-only placeholder="Numbers only" <?php echo $is_quotation_view ? "disabled" : "required"; ?> data-required-when-visible></div>
                <?php endif; ?>
                <div><label>Items Quantity</label><input type="text" name="item_quantity" inputmode="numeric" pattern="[0-9]*" data-numeric-only data-item-quantity placeholder="Example: 5" autocomplete="off"></div>
                <?php if (!$is_quotation_view): ?>
                    <div><label>Code of Services</label><input type="text" name="code_services" placeholder="Example: LSE X22" autocomplete="off"></div>
                <?php endif; ?>
                <div><label>Size From</label><input type="text" name="size_from" placeholder="From" autocomplete="off"></div>
                <div><label>Size To</label><input type="text" name="size_to" placeholder="To" autocomplete="off"></div>
                <?php if (!$is_quotation_view): ?>
                    <div><label>Goldsmith Workspace <span class="required-mark">*</span></label><select name="goldsmith" required data-goldsmith-route><option value="">Select Workspace</option><?php foreach ($GOLDSMITH_OPTIONS as $gs): ?><option value="<?php echo h($gs); ?>"><?php echo h(jobsGoldsmithProcessorLabel($gs)); ?></option><?php endforeach; ?></select><small class="field-helper" data-goldsmith-route-preview>Select a workspace to preview the direct route.</small></div>
                <?php endif; ?>
                <div><label>Gold Use</label><input type="text" name="gold_use" placeholder="CGS + Karat + Quantity" autocomplete="off"></div>
                <div><label>Date Needed</label><input type="date" name="due_date" autocomplete="off"></div>
                <div><label data-price-label><?php echo $is_quotation_view ? "Estimated Quotation Price" : "Estimated / Final Amount"; ?><?php if ($is_backjob_view): ?> <span class="required-mark">*</span><?php endif; ?></label><input type="number" step="0.01" min="0.01" name="price" placeholder="<?php echo $is_quotation_view ? "Optional" : "0.00"; ?>" autocomplete="off" data-final-amount <?php echo $is_backjob_view ? "required" : ""; ?>><?php if ($is_quotation_view): ?><small class="field-helper" data-quotation-price-helper>Optional. Leave blank if the estimate is not available yet.</small><?php endif; ?></div>
                <?php if ($is_backjob_view): ?>
                    <div class="backjob-charge-wide">
                        <label>Client Charge <span class="required-mark">*</span></label>
                        <div class="backjob-charge-choices" role="radiogroup" aria-label="Client Charge">
                            <label class="backjob-charge-choice">
                                <input type="radio" name="backjob_charge_type" value="WITH_CHARGE" data-backjob-charge checked>
                                <span><b>With Charge</b><small>Client has an amount to pay.</small></span>
                            </label>
                            <label class="backjob-charge-choice">
                                <input type="radio" name="backjob_charge_type" value="WITHOUT_CHARGE" data-backjob-charge>
                                <span><b>Without Charge</b><small>No client payment needed.</small></span>
                            </label>
                        </div>
                        <input type="hidden" name="payment_status" value="PENDING PAYMENT" data-payment-status>
                        <small class="field-helper">Payment status and balance are calculated automatically.</small>
                    </div>
                    <div data-backjob-with-charge><label>Paid Amount</label><input type="number" step="0.01" min="0" name="initial_payment" placeholder="0.00" autocomplete="off" data-paid-amount></div>
                    <div data-backjob-with-charge><label>Balance</label><input type="number" step="0.01" name="balance" placeholder="0.00" autocomplete="off" data-balance-amount readonly></div>
                    <div data-backjob-with-charge><label>Invoice # <span class="required-mark">*</span></label><input type="text" name="invoice_no" placeholder="Invoice no." autocomplete="off" data-backjob-invoice></div>
                    <div data-backjob-with-charge class="backjob-payment-preview"><label>Payment Status</label><div class="auto-status-pill" data-backjob-payment-preview>Pending Payment</div></div>
                    <div data-backjob-no-charge hidden>
                        <label>No Charge Reason <span class="required-mark">*</span></label>
                        <select name="backjob_no_charge_reason" data-backjob-no-charge-reason>
                            <option value="">Select reason</option>
                            <?php foreach (jobsBackJobNoChargeReasonOptions() as $reasonValue => $reasonLabel): ?>
                                <option value="<?php echo h($reasonValue); ?>"><?php echo h($reasonLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div data-backjob-no-charge-note hidden>
                        <label>Short Note <span class="field-helper">(required for Other)</span></label>
                        <input type="text" name="backjob_no_charge_note" placeholder="Short explanation" autocomplete="off" data-backjob-no-charge-note-field>
                    </div>
                <?php else: ?>
                    <div data-hide-for-quotation><label>Status of Payment</label><select name="payment_status" autocomplete="off" data-payment-status><option value="">Select Status</option><?php foreach (jobsPaymentDropdownOptions($PAYMENT_STATUS_OPTIONS) as $payStatus): ?><option value="<?php echo h($payStatus); ?>"><?php echo h(jobsPaymentStatusLabel($payStatus)); ?></option><?php endforeach; ?></select></div>
                    <div data-hide-for-quotation data-no-charge-fields hidden>
                        <label>No Charge Reason <span class="required-mark">*</span></label>
                        <select name="no_charge_reason" data-no-charge-reason>
                            <option value="">Select reason</option>
                            <?php foreach (jobsNoChargeReasonOptions() as $reasonValue => $reasonLabel): ?><option value="<?php echo h($reasonValue); ?>"><?php echo h($reasonLabel); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div data-hide-for-quotation data-no-charge-note hidden>
                        <label>Short Note <span class="field-helper">(required for Other)</span></label>
                        <input type="text" name="no_charge_note" placeholder="Short explanation" autocomplete="off" data-no-charge-note-field>
                    </div>
                    <div data-hide-for-quotation><label>Paid Amount</label><input type="number" step="0.01" name="initial_payment" placeholder="0.00" autocomplete="off" data-paid-amount></div>
                    <div data-hide-for-quotation><label>Balance</label><input type="number" step="0.01" name="balance" placeholder="0.00" autocomplete="off" data-balance-amount readonly></div>
                    <div data-hide-for-quotation><label>Invoice # <span class="required-mark" data-payment-invoice-required>*</span></label><input type="text" name="invoice_no" placeholder="Invoice no." autocomplete="off" <?php echo $is_quotation_view ? "disabled" : "required"; ?> data-required-when-visible data-payment-invoice></div>
                <?php endif; ?>
                <div class="job-services-field">
                    <label>Job Services <span class="field-helper">(multiple services per item)</span></label>
                    <input type="hidden" name="items_description" data-job-services-summary-value>
                    <div class="job-service-builder" data-job-service-builder>
                        <div class="job-service-head">
                            <strong data-job-service-count>1 item</strong>
                            <span class="pill blue" data-job-service-summary>Select item category and services</span>
                        </div>
                        <div class="job-service-rows" data-job-service-rows></div>
                        <small>Set Items Quantity first. Each item has one Item Category and can contain multiple Job Services. Use Add Service inside the same item instead of creating a duplicate item.</small>
                    </div>
                </div>
            </div>

            <label>Job Description <span class="required-mark">*</span> <span class="field-helper">(Required)</span></label>
            <textarea name="jobs_description" placeholder="Enter the work needed, special instruction, estimated work, or customer request." required></textarea>

            <div <?php echo $is_backjob_view ? "data-backjob-payment-proof" : ""; ?>>
                <label>
                    <?php echo $is_quotation_view ? "Quotation Attachment" : ($is_backjob_view ? "BackJob Attachment" : "Job Attachment"); ?>
                    <?php if (!$is_quotation_view): ?><span class="required-mark">*</span><?php endif; ?>
                </label>
                <input
                    type="file"
                    name="attachment"
                    accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"
                    <?php echo !$is_quotation_view ? "required" : ""; ?>
                    data-backjob-proof
                    data-main-payment-proof
                >
                <small class="field-helper" data-backjob-proof-helper data-main-proof-helper><?php echo $is_quotation_view ? "Optional supporting photo or document." : ($is_backjob_view ? "Required. Attach the item photo, previous job record, receipt, or other supporting document." : "Required. Attach the Job supporting photo, receipt, or document before submitting."); ?></small>
            </div>

            <div class="button-row" data-normal-submit-row><button class="btn btn-primary" type="submit"><?php echo $is_backjob_view ? "Submit BackJob" : "Submit Job Ticket"; ?></button></div>
            <?php if ($is_quotation_view): ?>
                <div class="quotation-validation-note" data-quotation-validation-note hidden>Please complete the required quotation details highlighted above.</div>
            <?php endif; ?>
            <div class="button-row quotation-actions" data-quotation-submit-row>
                <button class="btn btn-light" type="submit" name="quotation_submit_action" value="draft">Save Draft</button>
                <button class="btn btn-primary" type="submit" name="quotation_submit_action" value="send">Send to Stock Control</button>
            </div>
        </form>
    </div>
    <?php
}

function jobsServiceSummaryParts($summary) {
    $summary = trim((string)$summary);
    if ($summary === '') return [];
    $parts = preg_split('/\s*,\s*/', $summary);
    $clean = [];
    foreach ($parts as $part) {
        $part = jobsCanonicalServiceText(trim((string)$part));
        if ($part !== '') $clean[] = $part;
    }
    return $clean;
}

function jobsBillingTaskLabel($row) {
    if (intval($row["has_pending_payment_update"] ?? 0) > 0) return "Second Payment";
    if (jobsIsNoChargePayment($row)) return "No Charge Check";
    if (jobsNormalizePaymentStatus($row["payment_status"] ?? "") === "FULLY PAID") return "Payment Check";
    return "Payment Check";
}

function jobsBillingTaskTone($row) {
    if (intval($row["has_pending_payment_update"] ?? 0) > 0) return "orange";
    if (jobsIsNoChargePayment($row)) return "blue";
    return "green";
}

/* PATCH 250: Billing-only display helpers keep compact tables readable without changing stored workflow values. */
function jobsBillingCompactStatusLabel($status) {
    $status = strtoupper(trim((string)$status));
    $labels = [
        "FOR_GOLDSMITH" => "Goldsmith Queue",
        "IN_GOLDSMITH_PROCESS" => "In Goldsmith",
        "IN_PROGRESS" => "In Goldsmith",
        "FOR_BILLING" => "For Billing",
        "FOR_VERIFICATION" => "Billing Check",
        "WAITING_FINAL_PAYMENT" => "Waiting Payment",
        "FOR_BRANCH_RELEASE" => "Branch Release",
        "FOR_BRANCH_RECEIVE" => "Branch Release",
        "RELEASED_TO_BRANCH" => "Branch Release",
        "COMPLETED" => "Completed",
        "CANCELLED" => "Cancelled",
        "REJECTED" => "Rejected"
    ];
    return $labels[$status] ?? jobsDisplayStatus($status);
}

function jobsBillingPaymentSubtext($row) {
    $paymentStatus = jobsNormalizePaymentStatus($row["payment_status"] ?? "");
    if ($paymentStatus === "FULLY PAID") return "Paid in full";
    if ($paymentStatus === "NO CHARGE / WARRANTY") return "No payment required";
    if ($paymentStatus === "PARTIAL PAYMENT") {
        return "₱" . number_format(max(0, floatval($row["balance"] ?? 0)), 2) . " balance";
    }
    $balance = max(0, floatval($row["balance"] ?? 0));
    return $balance > 0 ? "₱" . number_format($balance, 2) . " balance" : "No balance due";
}

// PATCH V2 399: Billing Needs Action queue amount helper.
// V398 introduced the dedicated full-width Billing action queue, but the queue
// renderer called jobsBillingQueueAmountLabel() before the helper existed.
// On production this caused PHP to stop rendering after the first row, which
// made a 16-record Needs Action queue look like it only contained one record.
function jobsBillingQueueAmountLabel($row) {
    if (!is_array($row)) return "-";

    $paymentStatus = jobsNormalizePaymentStatus($row["payment_status"] ?? "");
    $hasSecondPayment = intval($row["has_pending_payment_update"] ?? 0) > 0;
    $price = max(0, floatval($row["price"] ?? 0));
    $balance = max(0, floatval($row["balance"] ?? 0));

    if ($hasSecondPayment) {
        return $balance > 0
            ? "₱" . number_format($balance, 2) . " balance"
            : "Payment update pending";
    }

    if ($paymentStatus === "NO CHARGE / WARRANTY") {
        return "No payment required";
    }

    if ($paymentStatus === "FULLY PAID") {
        return $price > 0
            ? "₱" . number_format($price, 2) . " total"
            : "Paid in full";
    }

    if ($balance > 0) {
        return "₱" . number_format($balance, 2) . " balance";
    }

    return jobsBillingPaymentSubtext($row);
}

function jobsBillingUpdatedParts($value) {
    if (!$value) return ["-", ""];
    $ts = strtotime((string)$value);
    if (!$ts) return [(string)$value, ""];
    return [date("M d, Y", $ts), date("h:i A", $ts)];
}

function renderBillingActionQueue($rows, $selectedId, $is_backjob_view = false, $is_quotation_view = false) {
    ?>
    <section class="billing-jobs-list panel" aria-label="Billing jobs needs action">
        <div class="billing-jobs-list-head">
            <div>
                <h2>Needs Action <span class="billing-queue-count"><?php echo count($rows); ?></span></h2>
                <p>Review one billing task at a time. Open a record to view proof and complete the Billing action on a dedicated page.</p>
            </div>
            <input type="search" class="billing-queue-search" placeholder="Search job, branch, customer..." data-billing-queue-search autocomplete="off">
        </div>
        <div class="table-wrap billing-jobs-table-wrap" data-billing-queue-list>
            <table class="billing-jobs-table">
                <thead><tr>
                    <th>Job / Ref</th>
                    <th>Customer / Branch</th>
                    <th>Item / Service</th>
                    <th>Action Needed</th>
                    <th>Payment</th>
                    <th>Due / Updated</th>
                    <th>Action</th>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                        $rowId = intval($row["id"] ?? 0);
                        $taskLabel = jobsBillingTaskLabel($row);
                        $taskTone = jobsBillingTaskTone($row);
                        $serviceParts = jobsServiceSummaryParts($row["items_description"] ?? "");
                        $serviceLabel = $serviceParts[0] ?? trim((string)($row["code_services"] ?? ""));
                        if ($serviceLabel === "") $serviceLabel = "Job service";
                        $itemLabel = trim((string)($row["item_category"] ?? ""));
                        if ($itemLabel === "") $itemLabel = trim((string)($row["category"] ?? ""));
                        if ($itemLabel === "") $itemLabel = "Job";
                        $searchText = strtolower(trim(($row["job_no"] ?? "") . " " . ($row["request_branch"] ?? "") . " " . ($row["customer_name"] ?? "") . " " . $taskLabel . " " . $serviceLabel));
                        $rowUrl = jobsModeUrl("billing", $is_backjob_view, "job_id=" . $rowId . "&billing_detail=1", $is_quotation_view);
                        [$updatedDate,$updatedTime] = jobsBillingUpdatedParts($row["updated_at"] ?? ($row["created_at"] ?? ""));
                        $due = !empty($row["due_date"]) ? date("M d", strtotime($row["due_date"])) : "-";
                    ?>
                    <tr data-billing-queue-item data-search="<?php echo h($searchText); ?>">
                        <td><strong class="billing-row-primary"><?php echo h($row["job_no"] ?: "JOB"); ?></strong><small>LWF #: <?php echo h(($row["lwf_no"] ?? "") ?: "-"); ?></small></td>
                        <td><strong><?php echo h(($row["customer_name"] ?? "") ?: "No customer name"); ?></strong><small><?php echo h(jobsBranchLabel(($row["request_branch"] ?? "") ?: "-")); ?></small></td>
                        <td><strong class="billing-row-one-line" title="<?php echo h($itemLabel); ?>"><?php echo h($itemLabel); ?></strong><small class="billing-row-one-line" title="<?php echo h($serviceLabel); ?>"><?php echo h($serviceLabel); ?></small></td>
                        <td><span class="pill <?php echo h($taskTone); ?> billing-task-pill"><?php echo h($taskLabel); ?></span></td>
                        <td><strong><?php echo h(jobsPaymentStatusLabel($row["payment_status"] ?? "")); ?></strong><small><?php echo h(jobsBillingQueueAmountLabel($row)); ?></small></td>
                        <td><strong><?php echo h($due); ?></strong><small>Updated <?php echo h($updatedDate); ?><?php echo $updatedTime !== "" ? " • " . h($updatedTime) : ""; ?></small></td>
                        <td><a class="btn btn-light billing-review-btn" href="<?php echo h($rowUrl); ?>">Review</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (count($rows) === 0): ?>
                    <tr><td colspan="7"><div class="billing-queue-empty">No Billing action is waiting right now.</div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            <div class="billing-queue-no-match" data-billing-queue-no-match hidden>No matching pending task.</div>
        </div>
    </section>
    <?php
}

function renderJobsTable($rows, $is_branch, $is_backjob_view, $is_quotation_view = false, $is_billing = false, $show_submitted_date = false) {
    if ($is_branch) {
        ?>
        <div class="table-wrap branch-jobs-wrap">
            <table class="branch-jobs-table">
                <thead><tr>
                    <th><?php echo $is_quotation_view ? "Quotation No." : "Job No."; ?></th>
                    <th>Customer</th>
                    <th>Type</th>
                    <th>Current With</th>
                    <th>Status</th>
                    <th>Due Date</th>
                    <th>Action</th>
                </tr></thead>
                <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                            $rowStatus = strtoupper((string)($row["status"] ?? ""));
                            $rowFullPaymentNeedsFix = !$is_quotation_view && jobsIsFullPaymentFixRequired($row);
                            $rowReleaseReady = !$rowFullPaymentNeedsFix
                                && !$is_quotation_view
                                && in_array($rowStatus, ["FOR_BRANCH_RELEASE","FOR_BRANCH_RECEIVE"], true)
                                && !empty($row["billing_date"])
                                && (floatval($row["balance"] ?? 0) <= 0 || !jobsPaymentNeedsFollowup($row["payment_status"] ?? ""));
                            $typeLabel = $is_quotation_view ? "Quotation" : ($is_backjob_view ? "BackJob" : "Job");
                            $goldsmithLabel = jobsGoldsmithProcessorLabel($row["process_goldsmith"] ?: $row["goldsmith"] ?: "");
                            $currentHandler = jobsBranchCurrentHandler($row, $is_quotation_view);
                        ?>
                        <tr>
                            <td data-label="Ticket"><div class="job-id-main"><?php echo h($row["job_no"]); ?></div><div class="job-id-meta">LWF: <?php echo h($row["rr_no"] ?: "-"); ?></div><?php if (!$is_quotation_view && !empty($row["source_quotation_no"] ?? "")): ?><div class="job-id-meta qtn-link-note">From QTN: <?php echo h($row["source_quotation_no"]); ?></div><?php endif; ?></td>
                            <td data-label="Customer"><div class="cell-strong"><?php echo h($row["customer_name"] ?: "-"); ?></div><?php if (!empty($row["contact_no"])): ?><div class="cell-sub"><?php echo h($row["contact_no"]); ?></div><?php endif; ?></td>
                            <td data-label="Type"><span class="pill gray"><?php echo h($typeLabel); ?></span></td>
                            <td data-label="Current With"><div class="cell-strong"><?php echo h($currentHandler ?: "-"); ?></div><?php if (!$is_quotation_view && $currentHandler !== $goldsmithLabel && $goldsmithLabel !== ""): ?><div class="cell-sub">Goldsmith: <?php echo h($goldsmithLabel); ?></div><?php endif; ?></td>
                            <td data-label="Status"><?php if ($rowFullPaymentNeedsFix): ?><span class="pill red">Payment Needs Fix</span><?php else: ?><span class="pill <?php echo h(jobsBranchStatusClass($rowStatus, $is_quotation_view)); ?>"><?php echo h(jobsBranchDisplayStatus($rowStatus, $is_quotation_view)); ?></span><?php endif; ?></td>
                            <td data-label="Due Date"><div class="date-cell"><?php echo h($row["due_date"] ?: "-"); ?></div></td>
                            <td data-label="Action" class="action-cell">
                                <?php if ($rowFullPaymentNeedsFix): ?>
                                    <a class="btn btn-primary payment-fix-link" href="<?php echo h(jobsFullPaymentCorrectionUrl($row, $is_backjob_view)); ?>">Fix Payment</a>
                                <?php elseif ($rowReleaseReady): ?>
                                    <button type="button" class="btn btn-primary" data-open-release-drawer
                                        data-job-id="<?php echo intval($row["id"]); ?>"
                                        data-job-no="<?php echo h($row["job_no"]); ?>"
                                        data-client="<?php echo h($row["customer_name"] ?: "-"); ?>"
                                        data-contact="<?php echo h($row["contact_no"] ?: "-"); ?>"
                                        data-service="<?php echo h($row["items_description"] ?: $row["jobs_description"] ?: "-"); ?>"
                                        data-amount="<?php echo h(number_format(floatval($row["price"] ?? 0), 2)); ?>"
                                        data-payment="<?php echo h(jobsPaymentStatusLabel($row["payment_status"] ?? "")); ?>"
                                        data-billing-date="<?php echo h(jobsDate($row["billing_date"] ?? "")); ?>"
                                        data-branch="<?php echo h(jobsBranchLabel($row["request_branch"] ?: "-")); ?>">View &amp; Release</button>
                                <?php else: ?>
                                    <a class="btn btn-light" href="<?php echo h(jobsSmartRecordUrl($_GET["mode"] ?? "my_jobs", $is_backjob_view, intval($row["id"]), $is_quotation_view)); ?>">View</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="7" class="empty">No <?php echo $is_quotation_view ? "quotations" : "tickets"; ?> in this view.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return;
    }

    if ($is_billing) {
        ?>
        <div class="table-wrap billing-compact-wrap">
            <table class="billing-compact-table">
                <thead><tr><th>Job No.</th><th>Branch / Customer</th><th>Payment</th><th>Status</th><th>Updated</th><th>Action</th></tr></thead>
                <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <?php [$billingUpdatedDate, $billingUpdatedTime] = jobsBillingUpdatedParts($row["updated_at"] ?? ""); ?>
                        <tr>
                            <td><div class="job-id-main"><?php echo h($row["job_no"]); ?></div><div class="job-id-meta">LWF: <?php echo h(($row["rr_no"] ?? "") ?: "-"); ?></div></td>
                            <td><div class="cell-strong"><?php echo h(jobsBranchLabel(($row["request_branch"] ?? "") ?: "-")); ?></div><div class="cell-sub"><?php echo h(($row["customer_name"] ?? "") ?: "-"); ?></div></td>
                            <td class="billing-payment-cell"><span class="pill <?php echo h(jobsPaymentStatusClass($row["payment_status"] ?? "")); ?>"><?php echo h(jobsPaymentStatusLabel($row["payment_status"] ?? "")); ?></span><div class="cell-sub billing-payment-subtext"><?php echo h(jobsBillingPaymentSubtext($row)); ?></div></td>
                            <td class="billing-status-cell"><span class="pill <?php echo h(jobsStatusClass($row["status"] ?? "")); ?> billing-status-pill" title="<?php echo h(jobsDisplayStatus($row["status"] ?? "")); ?>"><?php echo h(jobsBillingCompactStatusLabel($row["status"] ?? "")); ?></span></td>
                            <td class="billing-updated-cell"><div class="date-cell billing-date-main"><?php echo h($billingUpdatedDate); ?></div><?php if ($billingUpdatedTime !== ""): ?><div class="cell-sub billing-time-sub"><?php echo h($billingUpdatedTime); ?></div><?php endif; ?></td>
                            <td class="action-cell"><a class="btn btn-light" href="<?php echo h(jobsSmartRecordUrl($_GET["mode"] ?? "all_active", $is_backjob_view, intval($row["id"]), $is_quotation_view, "focus=billing_action")); ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?><tr><td colspan="6" class="empty">No jobs found in this view.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return;
    }

    $managerOversight = function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight();
    if ($managerOversight) {
        ?>
        <div class="table-wrap manager-jobs-wrap">
            <table class="manager-jobs-table">
                <thead><tr>
                    <th class="mjob-ticket"><?php echo $is_quotation_view ? "Quotation" : "Job"; ?></th>
                    <th class="mjob-status">Status</th>
                    <th class="mjob-branch">Branch</th>
                    <th class="mjob-customer">Customer</th>
                    <th class="mjob-item">Item</th>
                    <th class="mjob-service">Services</th>
                    <th class="mjob-payment"><?php echo $is_quotation_view ? "Approval" : "Payment"; ?></th>
                    <th class="mjob-due">Due</th>
                    <th class="mjob-action">Action</th>
                </tr></thead>
                <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <?php $serviceParts = jobsServiceSummaryParts($row["items_description"] ?: $row["jobs_description"] ?: "-"); ?>
                        <tr>
                            <td data-label="Ticket" class="mjob-ticket"><div class="job-id-main manager-job-code"><?php echo h($row["job_no"]); ?></div><div class="job-id-meta">LWF: <?php echo h(($row["rr_no"] ?? "") ?: "-"); ?></div></td>
                            <td data-label="Status" class="mjob-status"><span class="pill <?php echo h(jobsStatusClass($row["status"] ?? "")); ?> status-pill-wrap"><?php echo h(jobsDisplayStatus($row["status"] ?? "")); ?></span></td>
                            <td data-label="Branch" class="mjob-branch"><div class="cell-strong"><?php echo h(jobsBranchLabel(($row["request_branch"] ?? "") ?: "-")); ?></div></td>
                            <td data-label="Customer" class="mjob-customer"><div class="cell-strong"><?php echo h(($row["customer_name"] ?? "") ?: "-"); ?></div><?php if (!empty($row["contact_no"])): ?><div class="cell-sub"><?php echo h($row["contact_no"]); ?></div><?php endif; ?></td>
                            <td data-label="Item" class="mjob-item"><div class="cell-strong"><?php echo h(($row["item_category"] ?? "") ?: "-"); ?></div><div class="cell-sub">Qty: <?php echo h(($row["item_quantity"] ?? "") ?: "-"); ?></div></td>
                            <td data-label="Services" class="mjob-service"><div class="services-stack manager-service-stack"><?php if (!empty($serviceParts)): ?><?php foreach ($serviceParts as $servicePart): ?><span class="service-tag"><?php echo h($servicePart); ?></span><?php endforeach; ?><?php else: ?><span class="service-tag muted-tag">-</span><?php endif; ?></div></td>
                            <td data-label="<?php echo $is_quotation_view ? "Approval" : "Payment"; ?>" class="mjob-payment"><?php if ($is_quotation_view): ?><div class="cell-strong" title="<?php echo h(($row["quotation_approved_by"] ?? "") ?: "Pending approval"); ?>"><?php echo h(jobsQuotationApprovalCompactLabel($row)); ?></div><?php else: ?><span class="pill <?php echo h(jobsPaymentStatusClass($row["billing_status"] ?: $row["payment_status"] ?: "")); ?>"><?php echo h(jobsPaymentStatusLabel($row["billing_status"] ?: $row["payment_status"] ?: "")); ?></span><?php endif; ?></td>
                            <td data-label="Due" class="mjob-due"><div class="date-cell"><?php echo h(($row["due_date"] ?? "") ?: "-"); ?></div></td>
                            <td data-label="Action" class="mjob-action action-cell"><a class="btn btn-light" href="<?php echo h(jobsSmartRecordUrl($_GET["mode"] ?? "dashboard", $is_backjob_view, intval($row["id"]), $is_quotation_view)); ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?><tr><td colspan="9" class="empty">No <?php echo $is_quotation_view ? "quotations" : "job tickets"; ?> found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return;
    }
    ?>
    <div class="table-wrap jobs-list-wrap jobs-adaptive-compact-wrap">
        <table class="jobs-list-table jobs-adaptive-compact-table">
            <thead>
                <tr>
                    <th class="col-job-group"><?php echo $is_quotation_view ? "Quotation / Ref" : "Job / Ref"; ?></th>
                    <th class="col-customer-group">Customer / Branch</th>
                    <th class="col-item-group">Item</th>
                    <th class="col-services-group">Services</th>
                    <th class="col-status-group"><?php echo $is_quotation_view ? "Status / Approval" : "Status"; ?></th>
                    <th class="col-dates-group">Dates</th>
                    <th class="col-action-group">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($rows) > 0): ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                            $serviceParts = jobsServiceSummaryParts($row["items_description"] ?: $row["jobs_description"] ?: "-");
                            $jobLineMeta = ($is_backjob_view ? "LWF # (OLD): " : "LWF #: ") . (($row["rr_no"] ?? "") ?: "-");
                            $jobHoverParts = [$row["job_no"] ?? "-", $jobLineMeta];
                            if ($is_backjob_view) $jobHoverParts[] = "From " . (($row["lwf_from_no"] ?? "") ?: "-") . " to " . (($row["lwf_to_no"] ?? "") ?: "-");
                            if (!$is_quotation_view && !empty($row["source_quotation_no"] ?? "")) $jobHoverParts[] = "From Quotation: " . $row["source_quotation_no"];
                            if ($is_quotation_view && !empty($row["converted_job_no"] ?? "")) $jobHoverParts[] = "Converted: " . $row["converted_job_no"];
                            $jobHoverText = implode(" • ", $jobHoverParts);

                            $customerName = trim((string)(($row["customer_name"] ?? "") ?: "-"));
                            $branchLabel = jobsBranchLabel(($row["request_branch"] ?? "") ?: "-");
                            $customerHoverText = $customerName . " • " . $branchLabel;
                            if (!empty($row["contact_no"])) $customerHoverText .= " • " . $row["contact_no"];

                            $itemCategory = trim((string)(($row["item_category"] ?? "") ?: "-"));
                            $itemQty = trim((string)(($row["item_quantity"] ?? "") ?: "-"));
                            $itemLabel = $itemCategory . ($itemQty !== "-" ? " ×" . $itemQty : "");

                            $servicesHoverText = !empty($serviceParts) ? implode(" • ", $serviceParts) : "-";
                            $visibleServices = array_slice($serviceParts, 0, 2);
                            $hiddenServiceCount = max(0, count($serviceParts) - count($visibleServices));

                            $createdRaw = trim((string)($row["created_at"] ?? ""));
                            $dueRaw = trim((string)($row["due_date"] ?? ""));
                            $updatedRaw = trim((string)($row["updated_at"] ?? ""));
                            $createdTs = $createdRaw !== "" ? strtotime($createdRaw) : false;
                            $dueTs = $dueRaw !== "" ? strtotime($dueRaw) : false;
                            $updatedTs = $updatedRaw !== "" ? strtotime($updatedRaw) : false;
                            $createdCompact = $createdTs ? date("M d", $createdTs) : "-";
                            $dueCompact = $dueTs ? date("M d", $dueTs) : "-";
                            $updatedCompact = $updatedTs ? date("M d", $updatedTs) : "-";
                            $createdFull = $createdRaw !== "" ? jobsDate($createdRaw) : "-";
                            $updatedFull = $updatedRaw !== "" ? jobsDate($updatedRaw) : "-";

                            $statusLabel = jobsDisplayStatus($row["status"] ?? "");
                            $statusClass = jobsStatusClass($row["status"] ?? "");
                            $paymentLabel = jobsPaymentStatusLabel(($row["billing_status"] ?? "") ?: ($row["payment_status"] ?? ""));
                            $paymentClass = jobsPaymentStatusClass(($row["billing_status"] ?? "") ?: ($row["payment_status"] ?? ""));
                            $approvalRaw = trim((string)(($row["quotation_approved_by"] ?? "") ?: ""));
                            $approvalLabel = $is_quotation_view ? jobsQuotationApprovalCompactLabel($row) : "";
                        ?>
                        <tr>
                            <td class="col-job-group" data-label="<?php echo $is_quotation_view ? "Quotation / Ref" : "Job / Ref"; ?>" title="<?php echo h($jobHoverText); ?>">
                                <div class="jobs-compact-primary jobs-compact-job-no"><?php echo h($row["job_no"] ?: "-"); ?></div>
                                <div class="jobs-compact-secondary"><?php echo h($jobLineMeta); ?></div>
                            </td>
                            <td class="col-customer-group" data-label="Customer / Branch" title="<?php echo h($customerHoverText); ?>">
                                <div class="jobs-compact-primary"><?php echo h($customerName); ?></div>
                                <div class="jobs-compact-secondary"><?php echo h($branchLabel); ?></div>
                            </td>
                            <td class="col-item-group" data-label="Item" title="<?php echo h($itemLabel); ?>">
                                <div class="jobs-compact-primary"><?php echo h($itemLabel); ?></div>
                            </td>
                            <td class="col-services-group" data-label="Services" title="<?php echo h($servicesHoverText); ?>">
                                <div class="services-stack services-one-line jobs-compact-services">
                                    <?php if (!empty($visibleServices)): ?>
                                        <?php foreach ($visibleServices as $servicePart): ?><span class="service-tag"><?php echo h($servicePart); ?></span><?php endforeach; ?>
                                        <?php if ($hiddenServiceCount > 0): ?><span class="service-more">+<?php echo intval($hiddenServiceCount); ?></span><?php endif; ?>
                                    <?php else: ?><span class="service-tag muted-tag">-</span><?php endif; ?>
                                </div>
                            </td>
                            <td class="col-status-group" data-label="<?php echo $is_quotation_view ? "Status / Approval" : "Status"; ?>">
                                <div class="jobs-compact-statuses" title="<?php echo h($is_quotation_view ? ($statusLabel . ($approvalRaw !== "" ? " • " . $approvalRaw : "")) : ($statusLabel . " • " . $paymentLabel)); ?>">
                                    <span class="pill <?php echo h($statusClass); ?> status-pill-wrap"><?php echo h($statusLabel); ?></span>
                                    <?php if ($is_quotation_view): ?>
                                        <span class="jobs-compact-approval"><?php echo h($approvalLabel); ?></span>
                                    <?php else: ?>
                                        <span class="pill <?php echo h($paymentClass); ?>"><?php echo h($paymentLabel); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="col-dates-group" data-label="Dates" title="<?php if ($show_submitted_date): ?>Submitted: <?php echo h($createdFull); ?> • <?php endif; ?>Due: <?php echo h($dueRaw ?: "-"); ?> • Updated: <?php echo h($updatedFull); ?>">
                                <?php if ($show_submitted_date): ?>
                                    <div class="jobs-compact-date-primary">Submitted <?php echo h($createdCompact); ?></div>
                                    <div class="jobs-compact-secondary">Due <?php echo h($dueCompact); ?></div>
                                <?php else: ?>
                                    <div class="jobs-compact-date-primary">Due <?php echo h($dueCompact); ?></div>
                                <?php endif; ?>
                                <div class="jobs-compact-secondary">Updated <?php echo h($updatedCompact); ?></div>
                            </td>
                            <td class="action-cell col-action-group" data-label="Action">
                                <div class="actions compact-actions"><a class="btn btn-light" href="<?php echo h(jobsSmartRecordUrl($_GET["mode"] ?? "dashboard", $is_backjob_view, intval($row["id"]), $is_quotation_view)); ?>"><?php echo in_array(($_GET["mode"] ?? ""), ["billing", "billing_flow"], true) ? "Check Payment" : "View"; ?></a></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?><tr><td colspan="7" class="empty">No <?php echo $is_quotation_view ? "quotations" : "job tickets"; ?> found.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function renderPaymentUpdatesTable($rows, $is_backjob_view) {
    ?>
    <div class="panel payment-updates-panel">
        <div class="panel-head">
            <div>
                <h2>Payment Updates for Confirmation</h2>
                <p>Branch reported these payments. Billing must confirm before the official paid amount and balance change.</p>
            </div>
            <span class="pill orange"><?php echo count($rows); ?> Pending</span>
        </div>
        <div class="payment-help-strip">
            <div><b>Branch action</b><span>Reports payment + reference / receipt.</span></div>
            <div><b>Billing action</b><span>Confirm or return to branch.</span></div>
            <div><b>System action</b><span>Updates total paid and balance only after confirmation.</span></div>
        </div>
        <div class="table-wrap payment-update-wrap">
            <table class="payment-update-table">
                <thead>
                    <tr>
                        <th>Reported</th>
                        <th><?php echo $is_backjob_view ? "BackJob No." : "Job No."; ?></th>
                        <th>Branch / Customer</th>
                        <th>Amount</th>
                        <th>Payment Details</th>
                        <th>Current Balance</th>
                        <th>Proof</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rows) > 0): ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $rowIsBackJob = jobsIsBackJobType($row["ticket_type"] ?? "JOB"); ?>
                            <tr>
                                <td><div class="date-cell"><?php echo h(jobsDate($row["reported_at"] ?? "")); ?></div><small><?php echo h(($row["reported_by_email"] ?? "") ?: "-"); ?></small></td>
                                <td>
                                    <div class="job-id-cell">
                                        <div class="job-id-main"><?php echo h($row["job_no"] ?? "-"); ?></div>
                                        <?php if (!empty($row["source_quotation_no"] ?? "")): ?><div class="job-id-meta qtn-link-note">From QTN: <?php echo h($row["source_quotation_no"]); ?></div><?php endif; ?>
                                    </div>
                                </td>
                                <td><div class="cell-strong"><?php echo h(jobsBranchLabel(($row["request_branch"] ?? "") ?: "-")); ?></div><div class="cell-sub"><?php echo h(($row["customer_name"] ?? "") ?: "-"); ?></div></td>
                                <td><b class="money-strong">₱<?php echo number_format(floatval($row["amount"] ?? 0), 2); ?></b></td>
                                <td>
                                    <div class="payment-detail-stack">
                                        <span><?php echo h(($row["payment_method"] ?? "") ?: "-"); ?></span>
                                        <span><?php echo h(($row["payment_date"] ?? "") ?: "-"); ?></span>
                                        <span>Receipt: <?php echo h(($row["reference_no"] ?? "") ?: "-"); ?></span>
                                        <?php if (!empty($row["transaction_ref"] ?? "")): ?><span>Transaction: <?php echo h($row["transaction_ref"]); ?></span><?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="payment-detail-stack">
                                        <span>Paid: ₱<?php echo number_format(floatval($row["initial_payment"] ?? 0), 2); ?></span>
                                        <span>Balance: ₱<?php echo number_format(floatval($row["balance"] ?? 0), 2); ?></span>
                                        <span class="pill <?php echo h(jobsPaymentStatusClass($row["payment_status"] ?? "")); ?>"><?php echo h(jobsPaymentStatusLabel($row["payment_status"] ?? "")); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!empty($row["proof_path"] ?? "")): ?>
                                        <a class="btn btn-light" href="<?php echo h($row["proof_path"]); ?>" target="_blank">View Receipt</a>
                                    <?php else: ?>
                                        <span class="pill gray">No file</span>
                                    <?php endif; ?>
                                </td>
                                <td><a class="btn btn-primary" href="<?php echo h(jobsModeUrl("payment_updates", $rowIsBackJob, "job_id=" . intval($row["job_id"]))); ?>">Review</a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="empty">No branch payment updates waiting for Billing confirmation.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

function renderJobDetails($conn, $job, $is_sm, $is_admin, $is_billing, $is_audit, $is_branch, $branch, $JOB_STATUSES, $PROCESS_GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS = [], $OCAMPOS_ITEM_CATEGORIES = [], $JOB_SERVICE_OPTIONS = []) {
    if (!$job) return;
    if (!is_array($JOB_SERVICE_OPTIONS)) {
        $JOB_SERVICE_OPTIONS = [];
    }
    if (empty($JOB_SERVICE_OPTIONS) && isset($GLOBALS["JOB_SERVICE_OPTIONS"]) && is_array($GLOBALS["JOB_SERVICE_OPTIONS"])) {
        $JOB_SERVICE_OPTIONS = $GLOBALS["JOB_SERVICE_OPTIONS"];
    }
    $JOB_SERVICE_OPTIONS = array_values(array_unique(array_filter(array_map("trim", $JOB_SERVICE_OPTIONS))));
    if (!is_array($PROCESS_GOLDSMITH_OPTIONS)) {
        $PROCESS_GOLDSMITH_OPTIONS = [];
    }
    $PROCESS_GOLDSMITH_OPTIONS = array_values(array_unique(array_filter(array_map('jobsNormalizeGoldsmith', $PROCESS_GOLDSMITH_OPTIONS))));
    if (empty($PROCESS_GOLDSMITH_OPTIONS)) {
        $PROCESS_GOLDSMITH_OPTIONS = ordesk_goldsmith_workspaces();
    }

    // PATCH 113: Detail view should detect whether the selected record is a BackJob.
    // This prevents undefined variable warnings and keeps BackJob-specific fields clean.
    $isJobBackJob = jobsIsBackJobType($job["ticket_type"] ?? "JOB");
    $isJobQuotation = jobsIsQuotationType($job["ticket_type"] ?? "JOB");

    $logs = jobsRowsPrepared($conn, "SELECT * FROM job_ticket_logs WHERE job_id = ? ORDER BY created_at DESC LIMIT 8", "i", intval($job["id"]));
    $goldsmithTransfers = [];
    if (jobsTableExists($conn, "job_goldsmith_transfers")) {
        $goldsmithTransfers = jobsRowsPrepared($conn, "SELECT * FROM job_goldsmith_transfers WHERE job_id = ? ORDER BY id ASC", "i", intval($job["id"]));
    }
    $goldsmithRouteNodes = [];
    $routeOrigin = trim((string)($job["request_branch"] ?? ""));
    if ($routeOrigin !== "") $goldsmithRouteNodes[] = jobsBranchLabel($routeOrigin);
    if (!empty($goldsmithTransfers)) {
        $firstFrom = jobsNormalizeGoldsmith($goldsmithTransfers[0]["from_workspace"] ?? "");
        if ($firstFrom !== "") {
            $firstFromLabel = jobsGoldsmithProcessorLabel($firstFrom);
            if (empty($goldsmithRouteNodes) || end($goldsmithRouteNodes) !== $firstFromLabel) $goldsmithRouteNodes[] = $firstFromLabel;
        }
        foreach ($goldsmithTransfers as $transferRow) {
            $to = jobsNormalizeGoldsmith($transferRow["to_workspace"] ?? "");
            if ($to === "") continue;
            $toLabel = jobsGoldsmithProcessorLabel($to);
            if (empty($goldsmithRouteNodes) || end($goldsmithRouteNodes) !== $toLabel) $goldsmithRouteNodes[] = $toLabel;
        }
    } else {
        $currentProcess = jobsNormalizeGoldsmith($job["process_goldsmith"] ?? $job["goldsmith"] ?? "");
        if ($currentProcess !== "") {
            $currentLabel = jobsGoldsmithProcessorLabel($currentProcess);
            if (empty($goldsmithRouteNodes) || end($goldsmithRouteNodes) !== $currentLabel) $goldsmithRouteNodes[] = $currentLabel;
        }
    }
    $paymentUpdates = jobsPaymentUpdateRows($conn, intval($job["id"]));
    $pendingPaymentUpdates = jobsPendingPaymentUpdates($conn, intval($job["id"]));
    $hasPendingPaymentUpdate = count($pendingPaymentUpdates) > 0;
    $latestRejectedPayment = null;
    foreach ($paymentUpdates as $paymentUpdateRow) {
        if (strtoupper((string)($paymentUpdateRow["status"] ?? "")) === "REJECTED") {
            $latestRejectedPayment = $paymentUpdateRow;
            break;
        }
    }
    $loggedUserLabel = ($_SESSION["full_name"] ?? "") ? ($_SESSION["full_name"] . " (" . ($_SESSION["email"] ?? "") . ")") : ($_SESSION["email"] ?? "");
    $billingSelectedApproval = null;
    $billingSelectedApprovalBlockedReason = "";
    $billingUndoReasonOptions = jobsBillingApprovalReasonOptions();
    if ($is_billing && !$isJobQuotation) {
        $billingSelectedApproval = jobsBillingLatestApproval($conn, intval($job["id"] ?? 0));
        if (!$billingSelectedApproval || strtoupper((string)($billingSelectedApproval["status"] ?? "")) !== "ACTIVE") {
            $billingSelectedApproval = null;
        } else {
            $billingSelectedApprovalBlockedReason = jobsBillingApprovalDownstreamReason($conn, $billingSelectedApproval, $job);
        }
    }
    ?>
    <div class="panel<?php echo $is_billing ? " billing-detail-panel" : ""; ?>">
        <div class="panel-head billing-detail-head">
            <div>
                <h2><?php echo $isJobQuotation ? "Quotation Details" : ($isJobBackJob ? "BackJob Details" : "Job Ticket Details"); ?></h2>
                <p><?php echo h($job["job_no"]); ?> • <?php echo h(jobsBranchLabel($job["request_branch"])); ?></p>
            </div>
            <span class="pill <?php echo h(jobsStatusClass($job["status"])); ?>"><?php echo h(jobsDisplayStatus($job["status"])); ?></span>
        </div>

        <?php if ($is_billing): ?>
            <div class="billing-direct-note"><b>Ready for action</b><span>Whether opened from a notification or the queue, the Billing action is shown first below.</span></div>
        <?php endif; ?>

        <div class="job-quick-strip">
            <div><label>Customer</label><b><?php echo h($job["customer_name"] ?: "-"); ?></b></div>
            <div><label>Branch</label><b><?php echo h(jobsBranchLabel($job["request_branch"] ?: "-")); ?></b></div>
            <div><label>Due Date</label><b><?php echo h($job["due_date"] ?: "-"); ?></b></div>
            <div><label><?php echo $isJobQuotation ? "SM / Client Status" : "Billing"; ?></label><b><?php echo h($isJobQuotation ? jobsDisplayStatus($job["status"] ?? "") : ($job["billing_status"] ?: $job["payment_status"] ?: "-")); ?></b></div>
            <div><label><?php echo $isJobQuotation ? "Converted Job" : "Release"; ?></label><b><?php echo h($isJobQuotation ? (($job["converted_job_no"] ?? "") ?: "-") : (in_array(strtoupper((string)$job["status"]), ["FOR_BRANCH_RELEASE","FOR_BRANCH_RECEIVE"], true) ? "Ready for Branch" : (strtoupper((string)$job["status"]) === "COMPLETED" ? "Released to Client" : "-"))); ?></b></div>
            <div><label><?php echo $isJobQuotation ? "Estimated Price" : "Final"; ?></label><b><?php echo $isJobQuotation ? h(jobsQuotationPriceDisplay($job["price"] ?? 0)) : h(($job["final_status_white_copy"] ?? "") ?: "-"); ?></b></div>
        </div>

        <?php if ($is_billing && !empty($job["attachment_path"] ?? "")): ?>
            <?php $billingProofPath = (string)$job["attachment_path"]; $billingProofExt = strtolower(pathinfo(parse_url($billingProofPath, PHP_URL_PATH) ?: $billingProofPath, PATHINFO_EXTENSION)); ?>
            <div class="billing-proof-card">
                <div class="billing-proof-copy"><span>Receipt / Payment Proof</span><b><?php echo h(($job["attachment_name"] ?? "") ?: "Attached proof"); ?></b></div>
                <?php if (in_array($billingProofExt, ["jpg","jpeg","png","webp","gif"], true)): ?>
                    <a href="<?php echo h($billingProofPath); ?>" target="_blank" class="billing-proof-thumb"><img src="<?php echo h($billingProofPath); ?>" alt="Payment proof preview"></a>
                <?php else: ?>
                    <a href="<?php echo h($billingProofPath); ?>" target="_blank" class="btn btn-light">Open Proof</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <details class="job-section billing-secondary-section" <?php echo $is_billing ? "" : "open"; ?>>
            <summary>
                <span>Branch / Request Details</span>
                <small>Customer, item, service, payment, attachment</small>
            </summary>
            <div class="details-grid">
            <div class="detail-box"><label>Name</label><b><?php echo h($job["staff_name"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Source</label><b><?php echo h($job["source"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Customer</label><b><?php echo h($job["customer_name"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Contact</label><b><?php echo h($job["contact_no"] ?: "-"); ?></b></div>
            <div class="detail-box"><label><?php echo $isJobBackJob ? "LWF # (OLD)" : "LWF #"; ?></label><b><?php echo h($job["rr_no"] ?: "-"); ?></b></div>
            <?php if ($isJobBackJob): ?>
                <div class="detail-box"><label>LWF From #</label><b><?php echo h(($job["lwf_from_no"] ?? "") ?: "-"); ?></b></div>
                <div class="detail-box"><label>LWF To #</label><b><?php echo h(($job["lwf_to_no"] ?? "") ?: "-"); ?></b></div>
            <?php elseif (!$isJobQuotation): ?>
                <div class="detail-box"><label>Alliance Number</label><b><?php echo h($job["alliance_no"] ?: "-"); ?></b></div>
            <?php endif; ?>
            <div class="detail-box"><label>Items Category</label><b><?php echo h($job["item_category"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Items Quantity</label><b><?php echo h($job["item_quantity"] ?: "-"); ?></b></div>
            <?php if (!$isJobQuotation): ?><div class="detail-box"><label>Code of Services</label><b><?php echo h($job["code_services"] ?: "-"); ?></b></div><?php endif; ?>
            <div class="detail-box"><label>Resize Size</label><b><?php echo h(($job["size_from"] || $job["size_to"]) ? (($job["size_from"] ?: "-") . " → " . ($job["size_to"] ?: "-")) : "-"); ?></b></div>
            <div class="detail-box"><label>Due Date</label><b><?php echo h($job["due_date"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Goldsmith</label><b><?php echo h($job["goldsmith"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Gold Use</label><b><?php echo h($job["gold_use"] ?: "-"); ?></b></div>
            <div class="detail-box"><label><?php echo $isJobQuotation ? "Estimated Quotation Price" : ($isJobBackJob ? "Estimated / Final Amount" : "Price"); ?></label><b><?php echo $isJobQuotation ? h(jobsQuotationPriceDisplay($job["price"] ?? 0)) : "₱" . number_format(floatval($job["price"]), 2); ?></b></div>
            <?php if ($isJobBackJob): ?>
                <div class="detail-box"><label>Client Charge</label><b><?php echo h(jobsBackJobChargeLabel(($job["backjob_charge_type"] ?? "") ?: (jobsNormalizePaymentStatus($job["payment_status"] ?? "") === "NO CHARGE / WARRANTY" ? "WITHOUT_CHARGE" : "WITH_CHARGE"))); ?></b></div>
                <?php if (jobsIsNoChargeBackJob($job)): ?>
                    <div class="detail-box"><label>No Charge Reason</label><b><?php echo h(jobsBackJobNoChargeReasonLabel($job["backjob_no_charge_reason"] ?? "")); ?></b></div>
                <?php else: ?>
                    <div class="detail-box"><label>Invoice</label><b><?php echo h($job["invoice_no"] ?: "-"); ?></b></div>
                <?php endif; ?>
            <?php elseif (!$isJobQuotation): ?>
                <div class="detail-box"><label>Invoice</label><b><?php echo h($job["invoice_no"] ?: "-"); ?></b></div>
            <?php endif; ?>
        </div>

        <?php if (ordesk_workspace_actor_is_system_admin()):
            $adminEditInv = !$isJobQuotation && jobsNormalizePaymentStatus($job["payment_status"] ?? "") !== "NO CHARGE / WARRANTY" && !($isJobBackJob && jobsIsNoChargeBackJob($job)); ?>
            <details class="note-box">
                <summary><b>Edit Details (System Admin)</b></summary>
                <form method="POST" class="smart-action-form smart-grid-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="admin_branch_detail_edit">
                    <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                    <?php if (!empty($job["billing_date"])): ?><div class="smart-form-wide"><b>Billing already verified this job.</b> The correction will be logged for Billing and the Sales Captain.</div><?php endif; ?>
                    <div><label>LWF # (numbers only) <span class="required-mark">*</span></label><input type="text" name="rr_no" inputmode="numeric" pattern="[0-9]*" maxlength="100" value="<?php echo h($job["rr_no"] ?? ""); ?>" required></div>
                    <?php if ($adminEditInv): ?><div><label>Invoice # <span class="required-mark">*</span></label><input type="text" name="invoice_no" maxlength="100" value="<?php echo h($job["invoice_no"] ?? ""); ?>" required></div>
                    <div><label>Price (₱) <span class="required-mark">*</span></label><input type="number" name="price" min="0" step="0.01" value="<?php echo h(number_format(floatval($job["price"] ?? 0), 2, ".", "")); ?>" required></div><?php endif; ?>
                    <div class="smart-form-wide"><label>Reason for edit <span class="required-mark">*</span></label><textarea name="edit_reason" maxlength="255" rows="2" required placeholder="Example: Branch staff entered the invoice number in the LWF # field."></textarea></div>
                    <div class="smart-form-wide"><button type="submit" class="btn btn-primary">Save correction</button></div>
                </form>
            </details>
        <?php endif; ?>

        <div class="note-box"><b>Job Services Summary</b><p><?php echo nl2br(h($job["items_description"] ?: "-")); ?></p></div>
        <?php if (!empty($job["job_services_breakdown"] ?? "")): ?>
            <div class="note-box"><b>Job Services Per Item</b><p><?php echo nl2br(h(jobsCanonicalServiceText($job["job_services_breakdown"]))); ?></p></div>
        <?php endif; ?>
        <div class="note-box"><b>Jobs Description</b><p><?php echo nl2br(h($job["jobs_description"] ?: "-")); ?></p></div>
        <?php if ($isJobBackJob && jobsIsNoChargeBackJob($job) && !empty($job["backjob_no_charge_note"] ?? "")): ?>
            <div class="note-box"><b>No Charge Note</b><p><?php echo nl2br(h($job["backjob_no_charge_note"])); ?></p></div>
        <?php endif; ?>
        <?php if ($isJobQuotation): ?>
            <div class="note-box qtn-trace-box"><b>Quotation Trace</b><p><?php echo !empty($job["converted_job_no"] ?? "") ? "Converted to Job: " . h($job["converted_job_no"]) : "Still tracked as quotation."; ?><?php if (!empty($job["quotation_remarks"] ?? "")): ?><br>Remarks / Decisions: <?php echo nl2br(h($job["quotation_remarks"])); ?><?php endif; ?><?php if (strtoupper((string)($job["status"] ?? "")) === "CANCELLED"): ?><br>Cancelled: <?php echo h(jobsQuotationCancelReasonLabel($job["quotation_cancel_reason"] ?? "")); ?><?php if (!empty($job["quotation_cancel_note"] ?? "")): ?> — <?php echo h($job["quotation_cancel_note"]); ?><?php endif; ?><br><?php echo h(($job["quotation_cancelled_by"] ?? "") ?: "-"); ?> • <?php echo h(jobsDate($job["quotation_cancelled_at"] ?? "")); ?><?php endif; ?></p></div>
        <?php elseif (!empty($job["source_quotation_no"] ?? "")): ?>
            <div class="note-box qtn-trace-box"><b>Quotation Trace</b><p>Created from Quotation: <?php echo h($job["source_quotation_no"]); ?></p></div>
        <?php endif; ?>

        <?php if (!empty($job["attachment_path"])): ?>
            <div class="note-box"><b>Attachment</b><p><a class="btn btn-light" href="<?php echo h($job["attachment_path"]); ?>" target="_blank">Open Attachment</a> <?php echo h($job["attachment_name"]); ?></p></div>
        <?php endif; ?>
        </details>

        <details class="job-section billing-secondary-section">
            <summary>
                <span>Goldsmith Processing Details</span>
                <small>Current workspace, route history, processing status</small>
            </summary>
            <?php if (!$isJobQuotation && !empty($goldsmithRouteNodes)): ?>
                <div class="goldsmith-route-card">
                    <div class="goldsmith-route-head"><b>Goldsmith Route</b><span>Same Job No. is preserved across forwarding.</span></div>
                    <div class="goldsmith-route-strip">
                        <?php foreach ($goldsmithRouteNodes as $routeIndex => $routeNode): ?>
                            <?php if ($routeIndex > 0): ?><span class="goldsmith-route-arrow">→</span><?php endif; ?>
                            <span class="goldsmith-route-node <?php echo $routeIndex === count($goldsmithRouteNodes) - 1 ? "current" : ""; ?>"><?php echo h($routeNode); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($goldsmithTransfers)): ?>
                        <div class="goldsmith-transfer-list">
                            <?php foreach (array_reverse($goldsmithTransfers) as $transferRow): ?>
                                <div class="goldsmith-transfer-row">
                                    <b><?php echo h(jobsGoldsmithProcessorLabel($transferRow["from_workspace"] ?? "")); ?> → <?php echo h(jobsGoldsmithProcessorLabel($transferRow["to_workspace"] ?? "")); ?></b>
                                    <span><?php echo h(jobsDate($transferRow["forwarded_at"] ?? "")); ?><?php if (!empty($transferRow["forwarded_by_name"] ?? $transferRow["forwarded_by_email"] ?? "")): ?> • By <?php echo h(($transferRow["forwarded_by_name"] ?? "") ?: ($transferRow["forwarded_by_email"] ?? "")); ?><?php endif; ?></span>
                                    <span>Reason: <?php echo h(($transferRow["reason_label"] ?? "") ?: "Forwarded to another Goldsmith"); ?><?php if (!empty($transferRow["remarks"] ?? "")): ?> • Remark: <?php echo h($transferRow["remarks"]); ?><?php endif; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="details-grid">
            <div class="detail-box"><label>SM Date Received</label><b><?php echo h(jobsDate($job["sm_date_received"] ?? "")); ?></b></div>
            <div class="detail-box"><label>SM Received By</label><b><?php echo h(($job["sm_received_by"] ?? "") ?: "-"); ?></b></div>
            <div class="detail-box"><label>Goldsmith Completion</label><b><?php echo h(($job["goldsmith_completion_date"] ?? "") ?: "-"); ?></b></div>
            <div class="detail-box"><label>Date Release</label><b><?php echo h(jobsDate($job["sm_date_release"] ?? "")); ?></b></div>
        </div>
        <div class="note-box"><b>Process Goldsmith</b><p><?php echo nl2br(h(($job["process_goldsmith"] ?? "") ?: "-")); ?></p></div>
        <div class="note-box"><b>Release Raw Material</b><p><?php echo nl2br(h(($job["release_raw_material"] ?? "") ?: "-")); ?></p></div>
        <div class="note-box"><b>Jobs Status (Goldsmith)</b><p><?php echo nl2br(h(($job["jobs_status_goldsmith"] ?? "") ?: "-")); ?></p></div>
        <div class="note-box"><b>SM Remarks</b><p><?php echo nl2br(h(trim($job["sm_remarks"] ?? "") ?: "-")); ?></p></div>
        </details>

        <?php if (!$isJobQuotation): ?>
        <details class="job-section billing-history-section">
            <summary>
                <span>Billing and Legacy Verification History</span>
                <small>Current Billing data plus read-only historical Audit / final-check records</small>
            </summary>
            <div class="billing-summary-strip">
                <div class="billing-mini-card"><span>Payment Required</span><b><?php echo h(jobsPaymentRequiredLabel($job["payment_status"] ?? "")); ?></b></div>
                <div class="billing-mini-card"><span>Final Amount</span><b>₱<?php echo number_format(floatval($job["price"]), 2); ?></b></div>
                <div class="billing-mini-card"><span>Total Paid</span><b>₱<?php echo number_format(floatval($job["initial_payment"]), 2); ?></b></div>
                <div class="billing-mini-card"><span>Balance</span><b>₱<?php echo number_format(floatval($job["balance"]), 2); ?></b></div>
                <div class="billing-mini-card"><span>Status</span><b><span class="pill <?php echo h(jobsPaymentStatusClass($job["payment_status"] ?? "")); ?>"><?php echo h(jobsPaymentStatusLabel($job["payment_status"] ?? "")); ?></span></b></div>
            </div>
            <div class="details-grid">
            <div class="detail-box"><label>Payment Status</label><b><?php echo h(jobsPaymentStatusLabel($job["payment_status"] ?? "")); ?></b></div>
            <?php if (jobsIsNoChargePayment($job)): ?>
                <div class="detail-box"><label>No Charge Reason</label><b><?php echo h(jobsNoChargeReasonLabel($job["no_charge_reason"] ?? "")); ?></b></div>
                <?php if (!empty($job["no_charge_note"] ?? "")): ?><div class="detail-box"><label>No Charge Note</label><b><?php echo h($job["no_charge_note"]); ?></b></div><?php endif; ?>
            <?php endif; ?>
            <div class="detail-box"><label>Final Amount</label><b>₱<?php echo number_format(floatval($job["price"]), 2); ?></b></div>
            <div class="detail-box"><label>Total Paid</label><b>₱<?php echo number_format(floatval($job["initial_payment"]), 2); ?></b></div>
            <div class="detail-box"><label>Balance</label><b>₱<?php echo number_format(floatval($job["balance"]), 2); ?></b></div>
            <div class="detail-box"><label>Billing Date</label><b><?php echo h(jobsDate($job["billing_date"] ?? "")); ?></b></div>
            <div class="detail-box"><label>Billing Status</label><b><?php echo h(jobsPaymentStatusLabel($job["billing_status"] ?: $job["payment_status"] ?: "")); ?></b></div>
            <div class="detail-box"><label>Billing Checked By</label><b><?php echo h(($job["billing_checked_by"] ?? "") ?: "-"); ?></b></div>
            <div class="detail-box"><label>Legacy Audit Status</label><b><?php echo h($job["audit_status"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Legacy Audited By</label><b><?php echo h($job["audited_by"] ?: "-"); ?></b></div>
            <div class="detail-box"><label>Legacy Final Check</label><b><?php echo h(($job["final_status_white_copy"] ?? "") ?: "-"); ?></b></div>
            <div class="detail-box"><label>Final Date</label><b><?php echo h(jobsDate($job["final_date"] ?? "")); ?></b></div>
            <div class="detail-box"><label>Final Updated By</label><b><?php echo h(($job["final_updated_by"] ?? "") ?: "-"); ?></b></div>
        </div>
        <div class="note-box"><b>Billing Remarks</b><p><?php echo nl2br(h(trim(jobsFormatBillingRemarksForDisplay($job["billing_remarks"] ?? "")) ?: "-")); ?></p></div>
        <div class="payment-history-box">
            <div class="payment-history-head">
                <b>Payment Update History</b>
                <span class="pill gray"><?php echo count($paymentUpdates); ?> record<?php echo count($paymentUpdates) === 1 ? "" : "s"; ?></span>
            </div>
            <?php if (count($paymentUpdates) > 0): ?>
                <div class="payment-history-list">
                    <?php foreach ($paymentUpdates as $paymentRow): ?>
                        <div class="payment-history-item">
                            <div>
                                <strong>₱<?php echo number_format(floatval($paymentRow["amount"] ?? 0), 2); ?></strong>
                                <small><?php echo h(($paymentRow["payment_method"] ?? "") ?: "-"); ?> • <?php echo h(($paymentRow["payment_date"] ?? "") ?: "-"); ?> • Receipt: <?php echo h(($paymentRow["reference_no"] ?? "") ?: "-"); ?></small>
                                <?php if (!empty($paymentRow["transaction_ref"] ?? "")): ?><small>Transaction: <?php echo h($paymentRow["transaction_ref"]); ?></small><?php endif; ?>
                                <?php if (!empty($paymentRow["remarks"] ?? "")): ?><p><?php echo nl2br(h($paymentRow["remarks"])); ?></p><?php endif; ?>
                                <?php if (!empty($paymentRow["proof_path"] ?? "")): ?><a class="mini-link" href="<?php echo h($paymentRow["proof_path"]); ?>" target="_blank">View receipt</a><?php endif; ?>
                            </div>
                            <div class="payment-history-status">
                                <span class="pill <?php echo h(jobsPaymentUpdateStatusClass($paymentRow["status"] ?? "")); ?>"><?php echo h(jobsPaymentUpdateStatusLabel($paymentRow["status"] ?? "")); ?></span>
                                <small><?php echo h(jobsDate($paymentRow["reported_at"] ?? "")); ?></small>
                                <?php if (!empty($paymentRow["reviewed_by"] ?? "")): ?><small>By: <?php echo h($paymentRow["reviewed_by"]); ?></small><?php endif; ?>
                                <?php if (!empty($paymentRow["review_remarks"] ?? "")): ?><small>Note: <?php echo h($paymentRow["review_remarks"]); ?></small><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="payment-history-empty">No branch payment updates yet.</p>
            <?php endif; ?>
        </div>
        <div class="note-box"><b>Legacy Audit Remarks</b><p><?php echo nl2br(h(trim($job["audit_remarks"]) ?: "-")); ?></p></div>
        <div class="note-box"><b>Final Remarks</b><p><?php echo nl2br(h(trim($job["final_remarks"] ?? "") ?: "-")); ?></p></div>
        </details>
        <?php endif; ?>

        <details class="job-section billing-secondary-section">
            <summary>
                <span>Branch Release / Receive Details</span>
                <small>SM release, branch payment update, customer release date</small>
            </summary>
            <div class="details-grid">
            <div class="detail-box"><label>Branch Receive Timestamp</label><b><?php echo h(jobsDate($job["branch_receive_at"] ?? "")); ?></b></div>
            <div class="detail-box"><label>Received / Updated By</label><b><?php echo h(($job["branch_receive_by"] ?? "") ?: "-"); ?></b></div>
            <div class="detail-box"><label>Customer Date Release</label><b><?php echo h(($job["customer_date_release"] ?? "") ?: "-"); ?></b></div>
            <div class="detail-box"><label>Branch Submitted By</label><b><?php echo h($job["created_by_email"] ?: "-"); ?></b></div>
        </div>
        <div class="note-box"><b>Branch Release Remarks</b><p><?php echo nl2br(h(trim($job["branch_release_remarks"] ?? "") ?: "-")); ?></p></div>
        </details>

        <details class="job-section job-action-section" id="smart-action-panel" open>
            <summary>
                <span>Smart Action</span>
                <small>One clear next step only — less scrolling, less confusion</small>
            </summary>

            <?php
                $currentStatus = strtoupper($job["status"] ?? "");
                $billingNeedsFollowup = jobsPaymentNeedsFollowup($job["payment_status"] ?? "");
                $billingAlreadyDone = !empty($job["billing_date"]) && !$billingNeedsFollowup;
                $fullPaymentVerificationPending = jobsIsFullyPaidVerificationPending($job);
                $fullPaymentNeedsFix = jobsIsFullPaymentFixRequired($job);
                $noChargeVerificationPending = jobsIsNoChargeVerificationPending($job);
                $noChargeNeedsFix = jobsIsNoChargeFixRequired($job);
                $goldsmithWorkCompleted = jobsGoldsmithWorkCompleted($job);
                $billingCanAct = $is_billing && strtoupper((string)($job["billing_status"] ?? "")) !== "WAITING FOR BRANCH PAYMENT" && (!$billingAlreadyDone || $billingNeedsFollowup || $noChargeVerificationPending) && ($fullPaymentVerificationPending || $noChargeVerificationPending || jobsPartialPaymentStage($job) === "FIRST_PAYMENT_VERIFICATION" || in_array($currentStatus, ["FOR_BILLING", "RELEASED_TO_BRANCH", "FOR_BRANCH_RECEIVE", "BRANCH_RECEIVED", "FOR_VERIFICATION"], true));
                // Patch 140: SM approves/declines only. Conversion is a Branch action after SM approval.
                $canConvertQuotation = ($is_admin || ($is_branch && strtoupper($job["request_branch"] ?? "") === $branch));
                $canCancelQuotation = $isJobQuotation
                    && ($is_admin || ($is_branch && strtoupper((string)($job["request_branch"] ?? "")) === $branch))
                    && in_array($currentStatus, ["QTN_DRAFT", "QTN_SENT_TO_SM", "QTN_CATEGORY_CORRECTION", "QTN_APPROVED", "QTN_CLIENT_APPROVED"], true)
                    && intval($job["converted_job_id"] ?? 0) === 0
                    && trim((string)($job["converted_job_no"] ?? "")) === "";
            ?>

            <?php if ($isJobQuotation): ?>
                <?php if ($currentStatus === "QTN_CATEGORY_CORRECTION" && $canConvertQuotation): ?>
                    <?php
                        $correctionRows = jobsStoredItemRows($job["job_services_breakdown"] ?? "", $job["item_category"] ?? "");
                        $correctionQty = max(1, intval($job["item_quantity"] ?? count($correctionRows)));
                    ?>
                    <div class="smart-action-card qtn-action-card qtn-correction-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Branch Correction</span>
                            <h3>Correct Quotation Details</h3>
                            <p>Stock Control returned this quotation for correction. Update any incorrect quotation field, then resubmit the same record.</p>
                            <div class="smart-return-reason"><b>Stock Control Remarks</b><span><?php echo h(($job["quotation_remarks"] ?? "") ?: "Please review and correct the quotation details."); ?></span></div>
                        </div>
                        <form method="POST" enctype="multipart/form-data" class="smart-action-form smart-grid-form qtn-correction-form" data-qtn-correction-form>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="quotation_correction_update">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <div class="smart-form-wide qtn-correction-section-head"><strong>Quotation Details</strong><span>Edit only the fields that need correction.</span></div>
                            <div><label>Branch Staff</label><input type="text" name="staff_name" value="<?php echo h($job["staff_name"] ?? ""); ?>"></div>
                            <div><label>Customer</label><input type="text" name="customer_name" value="<?php echo h($job["customer_name"] ?? ""); ?>"></div>
                            <div><label>Contact #</label><input type="text" name="contact_no" value="<?php echo h($job["contact_no"] ?? ""); ?>"></div>
                            <div><label>LWF # <span class="required-mark">*</span></label><input type="text" name="rr_no" inputmode="numeric" pattern="[0-9]*" value="<?php echo h($job["rr_no"] ?? ""); ?>" required></div>
                            <div><label>Items Quantity <span class="required-mark">*</span></label><input type="number" name="item_quantity" min="1" max="50" value="<?php echo intval($correctionQty); ?>" required data-qtn-correction-qty></div>
                            <div><label>Size From</label><input type="text" name="size_from" value="<?php echo h($job["size_from"] ?? ""); ?>"></div>
                            <div><label>Size To</label><input type="text" name="size_to" value="<?php echo h($job["size_to"] ?? ""); ?>"></div>
                            <div><label>Gold Use</label><input type="text" name="gold_use" value="<?php echo h($job["gold_use"] ?? ""); ?>"></div>
                            <div><label>Date Needed</label><input type="date" name="due_date" value="<?php echo h($job["due_date"] ?? ""); ?>"></div>
                            <div><label>Estimated Quotation Price</label><input type="number" step="0.01" min="0" name="price" value="<?php echo h(floatval($job["price"] ?? 0) > 0 ? number_format(floatval($job["price"]), 2, ".", "") : ""); ?>" placeholder="Optional"></div>
                            <div class="smart-form-wide qtn-correction-section-head"><strong>Items &amp; Services</strong><span>Each item keeps its own category and selected services.</span></div>
                            <div class="smart-form-wide qtn-correction-items" data-qtn-correction-items>
                                <?php foreach ($correctionRows as $index => $correctionRow): ?>
                                    <?php $currentServices = array_values(array_filter(array_map('trim', explode('|', (string)($correctionRow["services_text"] ?? ""))))); ?>
                                    <div class="qtn-correction-item" data-qtn-correction-item>
                                        <div class="qtn-correction-item-head"><strong>Item <?php echo intval($index + 1); ?></strong><span>Category + Services</span></div>
                                        <label>Item Category <span class="required-mark">*</span></label>
                                        <select name="job_service_categories[]" required>
                                            <option value="">Select Item Category</option>
                                            <?php foreach ($OCAMPOS_ITEM_CATEGORIES as $categoryOption): ?>
                                                <option value="<?php echo h($categoryOption); ?>" <?php echo strtoupper((string)($correctionRow["category"] ?? "")) === strtoupper((string)$categoryOption) ? "selected" : ""; ?>><?php echo h($categoryOption); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <label class="qtn-service-label">Job Services <span class="required-mark">*</span></label>
                                        <div class="qtn-correction-service-grid">
                                            <?php foreach ($JOB_SERVICE_OPTIONS as $serviceOption): ?>
                                                <label class="qtn-correction-service"><input type="checkbox" name="job_services[<?php echo intval($index); ?>][]" value="<?php echo h($serviceOption); ?>" <?php echo in_array($serviceOption, $currentServices, true) ? "checked" : ""; ?>><span><?php echo h($serviceOption); ?></span></label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <template data-qtn-correction-template>
                                <div class="qtn-correction-item" data-qtn-correction-item>
                                    <div class="qtn-correction-item-head"><strong>Item __NUMBER__</strong><span>Category + Services</span></div>
                                    <label>Item Category <span class="required-mark">*</span></label>
                                    <select name="job_service_categories[]" required>
                                        <option value="">Select Item Category</option>
                                        <?php foreach ($OCAMPOS_ITEM_CATEGORIES as $categoryOption): ?><option value="<?php echo h($categoryOption); ?>"><?php echo h($categoryOption); ?></option><?php endforeach; ?>
                                    </select>
                                    <label class="qtn-service-label">Job Services <span class="required-mark">*</span></label>
                                    <div class="qtn-correction-service-grid">
                                        <?php foreach ($JOB_SERVICE_OPTIONS as $serviceOption): ?><label class="qtn-correction-service"><input type="checkbox" name="job_services[__INDEX__][]" value="<?php echo h($serviceOption); ?>"><span><?php echo h($serviceOption); ?></span></label><?php endforeach; ?>
                                    </div>
                                </div>
                            </template>
                            <div class="smart-form-wide qtn-correction-section-head"><strong>Additional Details</strong><span>Update the description or attachment only when needed.</span></div>
                            <div class="smart-form-wide"><label>Job Description <span class="required-mark">*</span></label><textarea name="jobs_description" required><?php echo h($job["jobs_description"] ?? ""); ?></textarea></div>
                            <div class="smart-form-wide"><label>Replace Attachment <span class="field-helper">(Optional)</span></label><input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"><small class="field-helper">Leave blank to keep the current attachment<?php echo !empty($job["attachment_name"]) ? ": " . h($job["attachment_name"]) : "."; ?></small></div>
                            <button class="btn btn-primary smart-submit" type="submit">Save Corrections &amp; Resubmit</button>
                        </form>
                    </div>
                <?php elseif ($currentStatus === "QTN_DRAFT" && $canConvertQuotation): ?>
                    <div class="smart-action-card qtn-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Quotation Step 1</span>
                            <h3>Send for Approval</h3>
                            <p>This quotation is still a draft. Send it to Stock Control when the estimate is ready.</p>
                        </div>
                        <form method="POST" class="smart-action-form one-button">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="send_quotation_to_sm">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <button class="btn btn-primary" type="submit">Send to Stock Control</button>
                        </form>
                    </div>
                <?php elseif (in_array($currentStatus, ["FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS", "FOR_BILLING"], true)): ?>
                    <div class="smart-empty-card">
                        <b>Legacy quotation routing detected.</b>
                        <p>Refresh this page once. ORDESK will return the quotation to the Stock Control approval queue without requiring Goldsmith processing.</p>
                    </div>
                <?php elseif ($currentStatus === "QTN_SENT_TO_SM" && ($is_sm || $is_admin)): ?>
                    <div class="smart-action-card qtn-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Stock Control Approval</span>
                            <h3>Approve or Return Quotation</h3>
                            <p>Review the quotation details. Approved quotations return to the Branch ready for Job conversion.</p>
                        </div>
                        <form method="POST" class="smart-action-form smart-grid-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="quotation_decision">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <div>
                                <label>Decision</label>
                                <select name="decision" required>
                                    <option value="APPROVED">Approve</option>
                                    <option value="CORRECTION">Return for Correction</option>
                                    <option value="DECLINED">Return to Branch / Decline</option>
                                </select>
                            </div>
                            <div class="smart-form-wide">
                                <label>Remarks</label>
                                <input type="text" name="quotation_remarks" placeholder="Required when returned">
                            </div>
                            <button class="btn btn-primary smart-submit" type="submit">Save Decision</button>
                        </form>
                    </div>
                <?php elseif ($currentStatus === "QTN_APPROVED" && ($is_sm && !$is_admin)): ?>
                    <div class="smart-empty-card done">
                        <b>Approved by Stock Control.</b>
                        <p>The originating Branch can now convert this quotation to a Job. No Stock Control action is needed.</p>
                    </div>
                <?php elseif (in_array($currentStatus, ["QTN_APPROVED", "QTN_CLIENT_APPROVED"], true) && $canConvertQuotation): ?>
                    <div class="smart-action-card qtn-action-card final-action">
                        <div class="smart-action-copy">
                            <span class="smart-step">Convert to Job</span>
                            <h3>Approved Quotation</h3>
                            <p>Most details are already filled. Select the Goldsmith and add the payment details to create the JOB number. The original Quotation No. stays linked.</p>
                        </div>
                        <form method="POST" enctype="multipart/form-data" class="smart-action-form smart-grid-form" data-payment-foundation-form>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="convert_quotation">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <div>
                                <label>Quotation No.</label>
                                <input type="text" value="<?php echo h($job["job_no"]); ?>" readonly>
                            </div>
                            <div>
                                <label>Final Job Amount <span class="required-mark">*</span></label>
                                <input type="number" step="0.01" min="0.01" name="price" value="<?php echo floatval($job["price"] ?? 0) > 0 ? h($job["price"]) : ""; ?>" placeholder="Enter final amount" data-final-amount required>
                                <?php if (floatval($job["price"] ?? 0) > 0): ?><small class="field-helper">Pre-filled from the quotation estimate. Update it if the final amount changed.</small><?php else: ?><small class="field-helper">Enter the final amount before creating the Job.</small><?php endif; ?>
                            </div>
                            <div>
                                <label>Goldsmith Workspace <span class="required-mark">*</span></label>
                                <select name="goldsmith" required>
                                    <option value="">Select Workspace</option>
                                    <?php foreach ($PROCESS_GOLDSMITH_OPTIONS as $gs): ?>
                                        <option value="<?php echo h($gs); ?>"><?php echo h(jobsGoldsmithProcessorLabel($gs)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label>Code of Services <span class="required-mark">*</span></label>
                                <input type="text" name="code_services" maxlength="160" placeholder="Example: LSE X22" autocomplete="off" required>
                            </div>
                            <div>
                                <label>Alliance Number <span class="required-mark">*</span></label>
                                <input type="text" name="alliance_no" inputmode="numeric" pattern="[0-9]*" data-numeric-only placeholder="Numbers only" required>
                            </div>
                            <div>
                                <label>Status of Payment</label>
                                <select name="payment_status" data-payment-status required>
                                    <option value="PARTIAL PAYMENT">Partial Payment</option>
                                    <option value="FULLY PAID">Fully Paid</option>
                                    <option value="NO CHARGE / WARRANTY">No Charge</option>
                                </select>
                            </div>
                            <div data-no-charge-fields hidden>
                                <label>No Charge Reason <span class="required-mark">*</span></label>
                                <select name="no_charge_reason" data-no-charge-reason>
                                    <option value="">Select reason</option>
                                    <?php foreach (jobsNoChargeReasonOptions() as $reasonValue => $reasonLabel): ?><option value="<?php echo h($reasonValue); ?>"><?php echo h($reasonLabel); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div data-no-charge-note hidden>
                                <label>Short Note <span class="field-helper">(required for Other)</span></label>
                                <input type="text" name="no_charge_note" placeholder="Short explanation" data-no-charge-note-field>
                            </div>
                            <div>
                                <label>Paid Amount</label>
                                <input type="number" step="0.01" name="paid_amount" placeholder="0.00" data-paid-amount>
                            </div>
                            <div>
                                <label>Balance</label>
                                <input type="number" step="0.01" name="balance" placeholder="0.00" data-balance-amount readonly>
                            </div>
                            <div>
                                <label>Invoice # <span class="required-mark" data-payment-invoice-required>*</span></label>
                                <input type="text" name="invoice_no" placeholder="Invoice no." required data-payment-invoice>
                            </div>
                            <div>
                                <label>Date Needed</label>
                                <input type="date" name="due_date" value="<?php echo h($job["due_date"] ?? ""); ?>">
                            </div>
                            <div class="smart-form-wide">
                                <label>Receipt / Payment Proof <span class="field-helper">(required for Partial or Fully Paid; optional for No Charge)</span></label>
                                <input type="file" name="conversion_attachment" accept="image/*,.pdf" capture="environment" data-conversion-payment-proof>
                            </div>
                            <div class="qtn-primary-actions smart-form-wide">
                                <button class="btn btn-primary" type="submit">Create Job</button>
                                <?php if ($canCancelQuotation): ?>
                                    <button class="btn btn-danger-outline" type="button" data-qtn-cancel-open>Cancel Quotation</button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                <?php elseif ($currentStatus === "QTN_CONVERTED"): ?>
                    <div class="smart-empty-card done">
                        <b>Already converted to Job.</b>
                        <p>Converted Job: <?php echo h(($job["converted_job_no"] ?? "") ?: "-"); ?>. This quotation remains here for tracking/history.</p>
                        <?php if (!empty($job["converted_job_id"] ?? "")): ?>
                            <?php
                                $convertedJobMode = $is_branch ? "my_jobs" : "dashboard";
                                $convertedJobExtra = "job_id=" . intval($job["converted_job_id"]) . "&focus=payment_update";
                                $convertedJobUrl = jobsModeUrl($convertedJobMode, false, $convertedJobExtra, false) . "#branch-payment-update";
                            ?>
                            <div class="button-row"><a class="btn btn-primary" href="<?php echo h($convertedJobUrl); ?>">Open Converted Job</a></div>
                        <?php endif; ?>
                    </div>
                <?php elseif ($currentStatus === "QTN_DECLINED"): ?>
                    <div class="smart-empty-card">
                        <b>Quotation returned by Stock Control.</b>
                        <p><?php echo h(($job["quotation_remarks"] ?? "") ?: "No remarks provided."); ?></p>
                    </div>
                <?php elseif ($currentStatus === "CANCELLED"): ?>
                    <div class="smart-empty-card qtn-cancelled-card">
                        <b>Quotation Cancelled</b>
                        <p><?php echo h(jobsQuotationCancelReasonLabel($job["quotation_cancel_reason"] ?? "")); ?><?php if (!empty($job["quotation_cancel_note"] ?? "")): ?> — <?php echo h($job["quotation_cancel_note"]); ?><?php endif; ?></p>
                        <small><?php echo h(($job["quotation_cancelled_by"] ?? "") ?: "-"); ?> • <?php echo h(jobsDate($job["quotation_cancelled_at"] ?? "")); ?></small>
                        <?php if ($is_admin): ?>
                            <form method="POST" class="qtn-restore-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="restore_quotation">
                                <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                                <button class="btn btn-light" type="submit">Restore Quotation</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="smart-empty-card">
                        <b>No quotation action required right now.</b>
                        <p>Current status: <?php echo h(jobsDisplayStatus($currentStatus)); ?>.</p>
                    </div>
                <?php endif; ?>

                <?php if ($canCancelQuotation): ?>
                    <?php if (!in_array($currentStatus, ["QTN_APPROVED", "QTN_CLIENT_APPROVED"], true)): ?>
                        <div class="qtn-visible-cancel-action">
                            <div>
                                <b>Client no longer proceeding?</b>
                                <small>Keep the quotation history and close it safely.</small>
                            </div>
                            <button class="btn btn-danger-outline" type="button" data-qtn-cancel-open>Cancel Quotation</button>
                        </div>
                    <?php endif; ?>

                    <div class="qtn-cancel-modal" data-qtn-cancel-modal hidden>
                        <button class="qtn-cancel-backdrop" type="button" data-qtn-cancel-close aria-label="Close cancellation window"></button>
                        <div class="qtn-cancel-dialog" role="dialog" aria-modal="true" aria-labelledby="qtnCancelTitle">
                            <button class="qtn-cancel-x" type="button" data-qtn-cancel-close aria-label="Close">&times;</button>
                            <div class="qtn-cancel-copy">
                                <span class="smart-step danger">Quotation Action</span>
                                <h3 id="qtnCancelTitle">Cancel Quotation?</h3>
                                <p>The quotation will move to Closed. Its approval and activity history will stay recorded.</p>
                            </div>
                            <form method="POST" class="qtn-cancel-form" data-qtn-cancel-form>
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="cancel_quotation">
                                <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                                <div>
                                    <label>Reason <span class="required-mark">*</span></label>
                                    <select name="cancel_reason" required data-qtn-cancel-reason>
                                        <option value="CLIENT_CANCELLED" selected>Client Cancelled</option>
                                        <option value="PRICE_NOT_ACCEPTED">Price Not Accepted</option>
                                        <option value="NO_RESPONSE">Client Not Responding</option>
                                        <option value="DUPLICATE">Duplicate Quotation</option>
                                        <option value="OTHER">Other</option>
                                    </select>
                                </div>
                                <div>
                                    <label>Short Note <span class="field-helper">(optional)</span></label>
                                    <input type="text" name="cancel_note" maxlength="300" placeholder="Add a short note only when needed">
                                </div>
                                <div class="qtn-cancel-buttons">
                                    <button class="btn btn-light" type="button" data-qtn-cancel-close>Back</button>
                                    <button class="btn btn-danger" type="submit" data-qtn-cancel-submit>Confirm Cancel</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            <?php else: ?>

            <?php if ($is_sm || $is_admin): ?>
                <?php
                    $showSmReceiveAction = in_array($currentStatus, ["PENDING"], true);
                    $showSmGoldsmithAction = in_array($currentStatus, ["SM_RECEIVED", "JOBS_RECEIVED"], true);
                    $smPartialStage = jobsPartialPaymentStage($job);
                    $showSmReleaseAction = (in_array($currentStatus, ["IN_GOLDSMITH_PROCESS", "IN_PROGRESS"], true) && $smPartialStage !== "FIRST_PAYMENT_VERIFICATION")
                        || ($currentStatus === "READY_FOR_SM_RELEASE" && $smPartialStage === "READY_FOR_SM_RELEASE");
                    $smRequestsFinalPayment = $smPartialStage === "SM_PROCESSING" && floatval($job["balance"] ?? 0) > 0 && in_array($currentStatus, ["IN_GOLDSMITH_PROCESS", "IN_PROGRESS"], true);
                    $smPerformsFinalRelease = $smPartialStage === "READY_FOR_SM_RELEASE" || ($smPartialStage === "SM_PROCESSING" && floatval($job["balance"] ?? 0) <= 0);
                ?>

                <?php if ($showSmReceiveAction): ?>
                    <div class="smart-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Legacy Step — SM Receive</span>
                            <h3>Receive Legacy Pending Job</h3>
                            <p>New submissions now go straight to the selected Goldsmith. Use this only for older pending records.</p>
                        </div>

                        <form method="POST" class="smart-action-form one-button">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="sm_update">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <input type="hidden" name="next_status" value="SM_RECEIVED">
                            <input type="hidden" name="sm_remarks" value="Received by SM">
                            <button class="btn btn-primary" type="submit">Receive Job</button>
                        </form>
                    </div>

                <?php elseif (in_array($currentStatus, ["FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS"], true)): ?>
                    <?php $selectedGoldsmith = jobsNormalizeGoldsmith($job["process_goldsmith"] ?? $job["goldsmith"] ?? ""); ?>
                    <div class="smart-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step"><?php echo jobsGoldsmithCanProcess($selectedGoldsmith, $is_admin, $is_sm, $is_branch, $branch) ? "Goldsmith Processing" : "Shadow Monitoring"; ?></span>
                            <h3><?php echo h(jobsGoldsmithProcessorLabel($selectedGoldsmith)); ?></h3>
                            <p><?php echo jobsGoldsmithCanProcess($selectedGoldsmith, $is_admin, $is_sm, $is_branch, $branch) ? "Open the Goldsmith Accomplishment queue to start or complete the assigned services. No duplicate entry is required." : "The selected Goldsmith owns this step. Stock Control can view the full timeline and progress without an approval action."; ?></p>
                        </div>
                        <a class="btn btn-primary" href="goldsmith_accomplishments.php?search=<?php echo urlencode($job["job_no"]); ?>"><?php echo jobsGoldsmithCanProcess($selectedGoldsmith, $is_admin, $is_sm, $is_branch, $branch) ? "Open Processing Queue" : "View Progress"; ?></a>
                    </div>
                <?php elseif ($showSmGoldsmithAction): ?>
                    <?php $selectedGoldsmith = jobsNormalizeGoldsmith($job["process_goldsmith"] ?? $job["goldsmith"] ?? ""); ?>
                    <div class="smart-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Goldsmith Processing — Step 2</span>
                            <h3><?php echo h(jobsGoldsmithProcessorLabel($selectedGoldsmith)); ?></h3>
                            <p>Goldsmith details are saved once in the grouped Goldsmith Processing drawer. Items and services remain inside one ticket record.</p>
                        </div>
                        <a class="btn btn-primary" href="goldsmith_accomplishments.php?search=<?php echo urlencode($job["job_no"]); ?>">Open Goldsmith Processing</a>
                    </div>

                <?php elseif ($showSmReleaseAction): ?>
                    <div class="smart-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Step 3 — Forward to Billing</span>
                            <h3><?php echo $smRequestsFinalPayment ? "Request Final Payment from Branch" : "Forward to Billing"; ?></h3>
                            <p><?php echo $smRequestsFinalPayment ? "Goldsmith work is done. Return the Job to Branch so the client can settle the remaining balance." : ($smPerformsFinalRelease ? "Billing already cleared the payment. Forward the Job directly to the originating Branch for client release." : "Goldsmith work is done. Forward the Job to Billing for final amount and payment confirmation."); ?></p>
                        </div>

                        <form method="POST" class="smart-action-form smart-inline-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="sm_update">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <input type="hidden" name="next_status" value="RELEASED_TO_BRANCH">

                            <div>
                                <label>Release Remarks</label>
                                <input type="text" name="sm_remarks" placeholder="Optional release remarks">
                            </div>

                            <button class="btn btn-primary" type="submit"><?php echo $smRequestsFinalPayment ? "Send for Final Payment" : "Forward to Billing"; ?></button>
                        </form>
                    </div>

                <?php else: ?>
                    <div class="smart-empty-card">
                        <b>No SM action required right now.</b>
                        <p>Current status: <?php echo h(jobsDisplayStatus($currentStatus)); ?>. Open the collapsed details below only if you need to review history or supporting information.</p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($is_branch && strtoupper($job["request_branch"]) === $branch): ?>
                <?php
                    $isConvertedQuotationJob = jobsIsConvertedQuotationJob($job);
                    $branchRecordLabel = $isJobBackJob ? "BackJob" : "Job";
                    $regularPartialStage = jobsPartialPaymentStage($job);
                    $initialPartialVerificationPending = jobsIsInitialPartialVerification($job);
                    $initialPartialBillingDone = !empty($job["billing_date"]);
                    $isRegularPartialFlow = jobsIsRegularPartialPaymentFlow($job);

                    // PATCH 207: Job, BackJob, and converted-Quotation Job now use
                    // the same explicit WAITING_FINAL_PAYMENT action gate.
                    $branchCanReportPayment = !$isJobQuotation
                        && $isRegularPartialFlow
                        && $regularPartialStage === "WAITING_FINAL_PAYMENT"
                        && floatval($job["balance"] ?? 0) > 0
                        && jobsPaymentNeedsFollowup($job["payment_status"] ?? "");

                    $isFirstBackJobCollection = $isJobBackJob
                        && floatval($job["initial_payment"] ?? 0) <= 0
                        && jobsNormalizePaymentStatus($job["payment_status"] ?? "") === "PENDING PAYMENT";

                    $branchCanReceiveReleased = !$isJobQuotation
                        && !$hasPendingPaymentUpdate
                        && in_array($currentStatus, ["FOR_BRANCH_RELEASE","FOR_BRANCH_RECEIVE"], true)
                        && !empty($job["billing_date"])
                        && (floatval($job["balance"] ?? 0) <= 0 || !jobsPaymentNeedsFollowup($job["payment_status"] ?? ""));

                    $quotationBillingDone = $isConvertedQuotationJob && !empty($job["billing_date"]);
                    $quotationWaitingFinalClearance = $isConvertedQuotationJob
                        && in_array($currentStatus, ["FOR_BILLING", "FOR_VERIFICATION"], true)
                        && !$branchCanReportPayment
                        && !$branchCanReceiveReleased;
                ?>
                <?php if ($noChargeNeedsFix): ?>
                    <div class="smart-action-card payment-fix-card no-charge-fix-card" id="no-charge-fix">
                        <div class="smart-action-copy">
                            <span class="smart-step">No Charge Needs Fix</span>
                            <h3>Correct reason and resend</h3>
                            <p>Billing declined the No Charge request. Update the reason only—Job, client, and Goldsmith details stay unchanged.</p>
                            <div class="payment-return-note"><b>Billing note</b><span><?php echo h(trim(jobsFormatBillingRemarksForDisplay($job["billing_remarks"] ?? "")) ?: "Please correct the No Charge reason."); ?></span></div>
                        </div>
                        <form method="POST" class="smart-action-form smart-grid-form" data-no-charge-correction-form>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="branch_no_charge_correction">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <div>
                                <label>No Charge Reason <span class="required-mark">*</span></label>
                                <select name="no_charge_reason" data-no-charge-reason required>
                                    <option value="">Select reason</option>
                                    <?php foreach (jobsNoChargeReasonOptions() as $reasonValue => $reasonLabel): ?><option value="<?php echo h($reasonValue); ?>" <?php echo strtoupper((string)($job["no_charge_reason"] ?? "")) === $reasonValue ? "selected" : ""; ?>><?php echo h($reasonLabel); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div data-no-charge-note <?php echo strtoupper((string)($job["no_charge_reason"] ?? "")) === "OTHER" ? "" : "hidden"; ?>>
                                <label>Short Note <span class="field-helper">(required for Other)</span></label>
                                <input type="text" name="no_charge_note" value="<?php echo h($job["no_charge_note"] ?? ""); ?>" placeholder="Short explanation" data-no-charge-note-field>
                            </div>
                            <button class="btn btn-primary smart-submit" type="submit">Resend to Billing</button>
                        </form>
                    </div>
                <?php elseif ($fullPaymentNeedsFix): ?>
                    <div class="smart-action-card payment-fix-card" id="full-payment-fix">
                        <div class="smart-action-copy">
                            <span class="smart-step">Payment Needs Fix</span>
                            <h3>Correct and resend</h3>
                            <p>Fix the wrong detail. The current receipt stays unless you attach a new one.</p>
                            <div class="payment-return-note"><b>Billing return reason</b><span><?php echo h(trim(jobsFormatBillingRemarksForDisplay($job["billing_remarks"] ?? "")) ?: "Please correct the payment proof."); ?></span></div>
                            <div class="payment-correction-summary" aria-label="Current payment information">
                                <div><span>Current Final Amount</span><b>₱<?php echo number_format(floatval($job["price"] ?? 0), 2); ?></b></div>
                                <div><span>Current Invoice</span><b><?php echo h(trim((string)($job["invoice_no"] ?? "")) ?: "-"); ?></b></div>
                                <div><span>Current Proof</span><b><?php if (!empty($job["attachment_path"] ?? "")): ?><a class="mini-link" href="<?php echo h($job["attachment_path"]); ?>" target="_blank" rel="noopener">Open proof</a><?php else: ?>Missing<?php endif; ?></b></div>
                            </div>
                        </div>
                        <form method="POST" enctype="multipart/form-data" class="smart-action-form smart-grid-form payment-correction-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="branch_full_payment_correction">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <div><label for="fixCustomer">Customer Name</label><input id="fixCustomer" type="text" name="customer_name" value="<?php echo h($job["customer_name"] ?? ""); ?>" required></div>
                            <div><label for="fixContact">Contact</label><input id="fixContact" type="text" name="contact_no" value="<?php echo h($job["contact_no"] ?? ""); ?>"></div>
                            <div><label for="fixLwfFrom">LWF From</label><input id="fixLwfFrom" type="text" name="lwf_from_no" value="<?php echo h($job["lwf_from_no"] ?? ""); ?>"></div>
                            <div><label for="fixLwfTo">LWF To</label><input id="fixLwfTo" type="text" name="lwf_to_no" value="<?php echo h($job["lwf_to_no"] ?? ""); ?>"></div>
                            <div><label for="fixAlliance">Alliance #</label><input id="fixAlliance" type="text" name="alliance_no" value="<?php echo h($job["alliance_no"] ?? ""); ?>"></div>
                            <div><label for="fixInvoice">Invoice #</label><input id="fixInvoice" type="text" name="invoice_no" value="<?php echo h($job["invoice_no"] ?? ""); ?>" required></div>
                            <div><label for="fixAmount">Final Amount</label><input id="fixAmount" type="number" step="0.01" min="0.01" name="final_amount" value="<?php echo h($job["price"] ?? 0); ?>" required></div>
                            <div class="smart-form-wide"><label for="fixProof">Replace receipt (optional)</label><input id="fixProof" type="file" name="full_payment_proof" accept="image/*,.pdf" capture="environment"></div>
                            <button class="btn btn-primary smart-submit" type="submit">Resend to Billing</button>
                        </form>
                    </div>
                <?php elseif ($noChargeVerificationPending): ?>
                    <div class="smart-empty-card pending-payment-card no-charge-pending-card">
                        <b>Billing is confirming the No Charge request</b>
                        <p>No client payment is required. Goldsmith work may continue and may be completed now; client release waits for Billing confirmation.</p>
                        <p class="verification-mini-status">Reason: <?php echo h(jobsNoChargeReasonLabel($job["no_charge_reason"] ?? "")); ?> &bull; Goldsmith: <?php echo $goldsmithWorkCompleted ? "Completed / waiting for Billing" : "Pending or In Progress"; ?></p>
                    </div>
                <?php elseif ($fullPaymentVerificationPending): ?>
                    <div class="smart-empty-card pending-payment-card full-payment-pending-card">
                        <b>Billing is checking the Fully Paid receipt</b>
                        <p>Goldsmith work may continue and may be completed now. Client release waits for Billing approval.</p>
                        <p class="verification-mini-status">Payment: For Checking &bull; Goldsmith: <?php echo $goldsmithWorkCompleted ? "Completed / waiting for Billing" : "Pending or In Progress"; ?></p>
                    </div>
                <?php elseif ($initialPartialVerificationPending): ?>
                    <div class="smart-empty-card pending-payment-card">
                        <b><?php echo h($branchRecordLabel); ?> is with the selected Goldsmith / First payment is with Billing</b>
                        <p>Billing is verifying the first Partial Payment while Goldsmith processing may continue and may be completed. Client release stays locked until payment clearance.</p>
                        <p class="verification-mini-status">Billing: <?php echo $initialPartialBillingDone ? "Verified" : "Pending"; ?> &bull; Goldsmith: <?php echo $goldsmithWorkCompleted ? "Completed" : "In Progress / Pending"; ?> &bull; Balance: PHP <?php echo number_format(floatval($job["balance"] ?? 0), 2); ?></p>
                    </div>
                <?php elseif ($branchCanReportPayment && !$hasPendingPaymentUpdate): ?>
                    <div class="smart-action-card branch-payment-card" id="branch-payment-update">
                        <?php if ($regularPartialStage === "WAITING_FINAL_PAYMENT"): ?>
                            <div class="smart-action-copy partial-payment-copy">
                                <span class="smart-step"><?php echo $isFirstBackJobCollection ? "Client Payment" : "Second Payment"; ?></span>
                                <h3>Balance: ₱<?php echo number_format(floatval($job["balance"] ?? 0), 2); ?></h3>
                                <div class="partial-payment-summary">
                                    <span>Total ₱<?php echo number_format(floatval($job["price"] ?? 0), 2); ?></span>
                                    <span>Paid ₱<?php echo number_format(floatval($job["initial_payment"] ?? 0), 2); ?></span>
                                </div>
                                <?php if ($latestRejectedPayment): ?>
                                    <div class="payment-return-note"><b>Returned by Billing</b><span><?php echo h(($latestRejectedPayment["review_remarks"] ?? "") ?: "Please correct the receipt details."); ?></span></div>
                                <?php endif; ?>
                            </div>
                            <form method="POST" enctype="multipart/form-data" class="smart-action-form smart-grid-form payment-update-form partial-payment-form" data-partial-payment-form>
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="branch_payment_report">
                                <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                                <div>
                                    <label>Amount</label>
                                    <input type="number" step="0.01" min="0.01" max="<?php echo h(number_format(floatval($job["balance"] ?? 0), 2, ".", "")); ?>" name="payment_amount" value="<?php echo h(number_format(floatval($job["balance"] ?? 0), 2, ".", "")); ?>" required>
                                </div>
                                <div>
                                    <label>Payment Method</label>
                                    <select name="payment_method" data-partial-payment-method required>
                                        <option value="">Select Method</option>
                                        <?php foreach (jobsPartialPaymentMethodOptions() as $method): ?>
                                            <option value="<?php echo h($method); ?>"><?php echo h($method); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label>Receipt Number</label>
                                    <input type="text" name="receipt_no" placeholder="New receipt number" autocomplete="off" required>
                                </div>
                                <div data-transaction-ref-wrap hidden>
                                    <label>Transaction Ref.</label>
                                    <input type="text" name="transaction_ref" data-transaction-ref placeholder="Reference number" autocomplete="off">
                                </div>
                                <div class="smart-form-wide receipt-upload-field">
                                    <label>Attach Receipt</label>
                                    <input type="file" name="payment_proof" accept="image/*,.pdf" capture="environment" data-payment-receipt required>
                                    <small data-payment-file-name>Take a photo or choose a file.</small>
                                </div>
                                <button class="btn btn-primary smart-submit" type="submit" data-payment-submit>Send to Billing</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php elseif ($hasPendingPaymentUpdate): ?>
                    <div class="smart-empty-card pending-payment-card">
                        <b>Payment update already sent to Billing.</b>
                        <p>Please wait for Billing verification. Once approved, the <?php echo h($branchRecordLabel); ?> returns to Branch for client release.</p>
                    </div>
                <?php elseif (in_array($regularPartialStage, ["SM_PROCESSING", "READY_FOR_SM_RELEASE", "FINAL_PAYMENT_VERIFICATION"], true)): ?>
                    <div class="smart-empty-card pending-payment-card">
                        <b>Partial Payment workflow is still in progress</b>
                        <p><?php echo $regularPartialStage === "SM_PROCESSING" ? "Billing verified the first payment. The " . $branchRecordLabel . " is currently with the selected Goldsmith processor." : ($regularPartialStage === "READY_FOR_SM_RELEASE" ? "Final payment is verified. Waiting for the selected Goldsmith stage to finish." : ($regularPartialStage === "FINAL_PAYMENT_VERIFICATION" ? "Billing is verifying the final payment." : "Billing is complete. Waiting for Branch client release.")); ?></p>
                    </div>
                <?php elseif ($quotationWaitingFinalClearance): ?>
                    <div class="smart-empty-card pending-payment-card">
                        <b>For Billing Verification — Customer Release is Locked</b>
                        <p>This Job came from Quotation. Customer release unlocks automatically after Billing confirms a cleared balance.</p>
                        <p class="verification-mini-status">Billing: <?php echo $quotationBillingDone ? "Done" : "Pending"; ?> • Balance: ₱<?php echo number_format(floatval($job["balance"] ?? 0), 2); ?></p>
                    </div>
                <?php elseif ($branchCanReceiveReleased): ?>
                    <div class="smart-action-card branch-receive-card" id="branch-receive-action">
                        <div class="smart-action-copy">
                            <span class="smart-step">Client Release</span>
                            <h3>Review and Confirm Release</h3>
                            <p>All ticket, client, payment, branch, user, and timestamp details are auto-filled. Confirm only—no re-typing.</p>
                        </div>
                        <div class="release-review-grid">
                            <div><span>Job No.</span><b><?php echo h($job["job_no"]); ?></b></div>
                            <div><span>Client</span><b><?php echo h(($job["customer_name"] ?? "") ?: "-"); ?></b></div>
                            <div><span>Contact</span><b><?php echo h(($job["contact_no"] ?? "") ?: "-"); ?></b></div>
                            <div><span>Payment</span><b><?php echo h(jobsPaymentStatusLabel($job["payment_status"] ?? "")); ?></b></div>
                            <div><span>Balance</span><b>₱<?php echo number_format(floatval($job["balance"] ?? 0), 2); ?></b></div>
                            <div><span>Billing Completed</span><b><?php echo h(jobsDate($job["billing_date"] ?? "")); ?></b></div>
                        </div>
                        <form method="POST" class="release-confirm-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="branch_release">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <button class="btn btn-primary" type="submit">Confirm Release to Client</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="smart-empty-card">
                        <b>No branch payment action needed.</b>
                        <p>Current status: <?php echo h(jobsDisplayStatus($currentStatus)); ?>. Final payment update will appear after Goldsmith and Billing processing are complete.</p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($is_billing): ?>
                <?php if ($hasPendingPaymentUpdate): ?>
                    <div class="smart-action-card payment-confirm-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Billing Confirmation</span>
                            <h3>Confirm Branch Payment</h3>
                            <p>Branch reported an additional payment. Confirm only if the reference/proof is correct. Official paid amount and balance update after confirmation.</p>
                        </div>
                        <div class="payment-confirm-list">
                            <?php foreach ($pendingPaymentUpdates as $paymentRow): ?>
                                <form method="POST" class="payment-confirm-item billing-decision-form">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="billing_payment_update_decision">
                                    <input type="hidden" name="payment_update_id" value="<?php echo intval($paymentRow["id"]); ?>">
                                    <input type="hidden" name="decision" value="" data-decision-input>
                                    <div class="payment-confirm-summary">
                                        <strong>₱<?php echo number_format(floatval($paymentRow["amount"] ?? 0), 2); ?></strong>
                                        <span><?php echo h(($paymentRow["payment_method"] ?? "") ?: "-"); ?> • <?php echo h(($paymentRow["payment_date"] ?? "") ?: "-"); ?></span>
                                        <span>Receipt: <?php echo h(($paymentRow["reference_no"] ?? "") ?: "-"); ?></span>
                                        <?php if (!empty($paymentRow["transaction_ref"] ?? "")): ?><span>Transaction: <?php echo h($paymentRow["transaction_ref"]); ?></span><?php endif; ?>
                                        <?php if (!empty($paymentRow["proof_path"] ?? "")): ?><a class="mini-link" href="<?php echo h($paymentRow["proof_path"]); ?>" target="_blank">View receipt</a><?php endif; ?>
                                        <?php if (!empty($paymentRow["remarks"] ?? "")): ?><small>Branch note: <?php echo h($paymentRow["remarks"]); ?></small><?php endif; ?>
                                    </div>
                                    <div class="billing-remarks-field">
                                        <label>Billing Remarks <span class="field-helper">(required only when declining)</span></label>
                                        <input type="text" name="review_remarks" placeholder="Optional note for approval, or decline reason">
                                    </div>
                                    <div class="button-row payment-confirm-actions">
                                        <button class="btn btn-primary" type="submit" data-decision="APPROVED">Approve Payment</button>
                                        <button class="btn btn-decline" type="submit" data-decision="REJECTED">Decline</button>
                                    </div>
                                    <small class="decision-choice-error" data-decision-error hidden>Please choose an action.</small>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php elseif ($billingCanAct && $noChargeVerificationPending): ?>
                    <div class="smart-action-card billing-review-card no-charge-review-card">
                        <div class="smart-action-copy billing-review-copy">
                            <span class="smart-step">No Charge Check</span>
                            <h3>Confirm No Charge</h3>
                            <p>There is no client payment to verify. Confirm the Branch reason once; Goldsmith work may continue in parallel.</p>
                            <div class="dual-status-line"><span>Billing: Pending Confirmation</span><span>Goldsmith: <?php echo $goldsmithWorkCompleted ? "Completed" : "In Progress / Pending"; ?></span></div>
                        </div>
                        <div class="billing-check-summary">
                            <div><span>Payment</span><b>No Charge</b></div>
                            <div><span>Reason</span><b><?php echo h(jobsNoChargeReasonLabel($job["no_charge_reason"] ?? "")); ?></b></div>
                            <div><span>Reference Value</span><b>₱<?php echo number_format(floatval($job["price"] ?? 0), 2); ?></b></div>
                            <div><span>Paid Amount</span><b>₱0.00</b></div>
                            <div><span>Balance</span><b>₱0.00</b></div>
                            <div><span>Origin</span><b><?php echo h(jobsBranchLabel(($job["request_branch"] ?? "") ?: "-")); ?></b></div>
                            <?php if (!empty($job["no_charge_note"] ?? "")): ?><div class="smart-form-wide"><span>Branch Note</span><b><?php echo h($job["no_charge_note"]); ?></b></div><?php endif; ?>
                        </div>
                        <form method="POST" class="billing-decision-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="billing_no_charge_decision">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <input type="hidden" name="decision" value="" data-decision-input>
                            <label>Decline reason <span class="field-helper">(required only when declining)</span></label>
                            <input type="text" name="review_remarks" placeholder="Example: reason needs clarification or approval basis is missing">
                            <div class="button-row">
                                <button class="btn btn-primary" type="submit" data-decision="APPROVED">Confirm No Charge</button>
                                <button class="btn btn-decline" type="submit" data-decision="REJECTED">Decline</button>
                            </div>
                            <small class="decision-choice-error" data-decision-error hidden>Please choose an action.</small>
                        </form>
                    </div>
                <?php elseif ($billingCanAct && $fullPaymentVerificationPending): ?>
                    <div class="smart-action-card billing-review-card">
                        <div class="smart-action-copy billing-review-copy">
                            <span class="smart-step">Fully Paid Check</span>
                            <h3>Verify payment once</h3>
                            <p>Compare the amount, invoice, and receipt. Goldsmith work may continue and may be completed; client release stays locked until approval.</p>
                            <div class="dual-status-line"><span>Payment: Pending</span><span>Goldsmith: <?php echo $goldsmithWorkCompleted ? "Completed" : "In Progress / Pending"; ?></span></div>
                        </div>
                        <div class="billing-check-summary">
                            <div><span>Final Amount</span><b>₱<?php echo number_format(floatval($job["price"] ?? 0), 2); ?></b></div>
                            <div><span>Paid Amount</span><b>₱<?php echo number_format(floatval($job["initial_payment"] ?? 0), 2); ?></b></div>
                            <div><span>Balance</span><b>₱<?php echo number_format(floatval($job["balance"] ?? 0), 2); ?></b></div>
                            <div><span>Invoice</span><b><?php echo h(($job["invoice_no"] ?? "") ?: "Missing"); ?></b></div>
                            <div><span>Receipt</span><b><?php if (!empty($job["attachment_path"] ?? "")): ?><a class="mini-link" href="<?php echo h($job["attachment_path"]); ?>" target="_blank">Open Receipt</a><?php else: ?>Missing<?php endif; ?></b></div>
                            <div><span>Origin</span><b><?php echo h(jobsBranchLabel(($job["request_branch"] ?? "") ?: "-")); ?></b></div>
                        </div>
                        <form method="POST" class="billing-decision-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="billing_full_payment_decision">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <input type="hidden" name="decision" value="" data-decision-input>
                            <label>Decline reason <span class="field-helper">(required only when declining)</span></label>
                            <input type="text" name="review_remarks" placeholder="Example: receipt is unclear or invoice does not match">
                            <div class="button-row">
                                <button class="btn btn-primary" type="submit" data-decision="APPROVED">Approve Payment</button>
                                <button class="btn btn-decline" type="submit" data-decision="REJECTED">Decline</button>
                            </div>
                            <small class="decision-choice-error" data-decision-error hidden>Please choose an action.</small>
                        </form>
                    </div>
                <?php elseif ($billingCanAct && $isJobQuotation): ?>
                    <div class="smart-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Quotation Billing Confirmation</span>
                            <h3>Confirm Quotation Amount</h3>
                            <p>The amount and ticket details are auto-filled. Confirm only—no re-typing. The quotation returns to the originating Branch for client confirmation.</p>
                        </div>
                        <div class="release-review-grid">
                            <div><span>Quotation No.</span><b><?php echo h($job["job_no"]); ?></b></div>
                            <div><span>Client</span><b><?php echo h(($job["customer_name"] ?? "") ?: "-"); ?></b></div>
                            <div><span>Selected Goldsmith</span><b><?php echo h(jobsGoldsmithProcessorLabel($job["process_goldsmith"] ?? $job["goldsmith"] ?? "")); ?></b></div>
                            <div><span>Quotation Amount</span><b><?php echo h(jobsQuotationPriceDisplay($job["price"] ?? 0)); ?></b></div>
                        </div>
                        <form method="POST" class="release-confirm-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="billing_update">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <input type="hidden" name="payment_required" value="NO">
                            <input type="hidden" name="final_amount" value="<?php echo h($job["price"] ?? 0); ?>">
                            <input type="hidden" name="paid_amount" value="0">
                            <input type="hidden" name="payment_status" value="FULLY PAID">
                            <input type="hidden" name="invoice_no" value="<?php echo h($job["invoice_no"] ?? ""); ?>">
                            <input type="hidden" name="billing_remarks" value="Quotation amount confirmed by Billing.">
                            <button class="btn btn-primary" type="submit">Confirm Quotation Amount</button>
                        </form>
                    </div>
                <?php elseif ($billingCanAct): ?>
                    <div class="smart-action-card">
                        <div class="smart-action-copy">
                            <span class="smart-step">Billing Check</span>
                            <h3>Verify Billing Payment</h3>
                            <p>Set the payment status as Partial Payment, Fully Paid, or Cancelled. No Charge requests use their own confirmation card.</p>
                        </div>

                        <form method="POST" class="smart-action-form smart-grid-form billing-payment-form" data-payment-foundation-form>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="billing_update">
                            <input type="hidden" name="job_id" value="<?php echo intval($job["id"]); ?>">
                            <div>
                                <label>Payment Required?</label>
                                <select name="payment_required" data-payment-required>
                                    <option value="YES" <?php echo jobsNormalizePaymentStatus($job["payment_status"] ?? "") === "NO CHARGE / WARRANTY" ? "" : "selected"; ?>>Yes / Billable</option>
                                    <option value="NO" <?php echo jobsNormalizePaymentStatus($job["payment_status"] ?? "") === "NO CHARGE / WARRANTY" ? "selected" : ""; ?>>No Charge / Warranty</option>
                                </select>
                            </div>
                            <div>
                                <label>Final Amount</label>
                                <input type="number" step="0.01" name="final_amount" value="<?php echo h($job["price"]); ?>" data-final-amount>
                            </div>
                            <div>
                                <label>Paid Amount</label>
                                <input type="number" step="0.01" name="paid_amount" value="<?php echo h($job["initial_payment"]); ?>" data-paid-amount>
                            </div>
                            <div>
                                <label>Balance</label>
                                <input type="number" step="0.01" name="balance" value="<?php echo h($job["balance"]); ?>" data-balance-amount readonly>
                            </div>
                            <div>
                                <label>Status of Payment</label>
                                <select name="payment_status" data-payment-status>
                                    <?php $currentPayStatus = jobsNormalizePaymentStatus($job["payment_status"] ?? ""); ?>
                                    <?php foreach (jobsPaymentDropdownOptions($PAYMENT_STATUS_OPTIONS) as $payStatus): if ($payStatus === "NO CHARGE / WARRANTY") continue; ?>
                                        <option value="<?php echo h($payStatus); ?>" <?php echo $currentPayStatus === $payStatus ? "selected" : ""; ?>><?php echo h(jobsPaymentStatusLabel($payStatus)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="field-helper">Partial Payment, Fully Paid, or Cancelled. No Charge is confirmed from the dedicated No Charge review card.</small>
                            </div>
                            <div>
                                <label>Invoice</label>
                                <input type="text" name="invoice_no" value="<?php echo h($job["invoice_no"]); ?>">
                            </div>
                            <div class="smart-form-wide">
                                <label>Billing Remarks</label>
                                <input type="text" name="billing_remarks" placeholder="Optional remarks / payment note">
                            </div>
                            <button class="btn btn-primary smart-submit" type="submit">Save Billing Payment</button>
                        </form>
                    </div>
                <?php elseif ($billingAlreadyDone): ?>
                    <div class="smart-empty-card done">
                        <b>Billing already checked / settled.</b>
                        <p>Checked by <?php echo h(($job["billing_checked_by"] ?? "") ?: "-"); ?> on <?php echo h(jobsDate($job["billing_date"] ?? "")); ?>.</p>
                    </div>
                <?php else: ?>
                    <div class="smart-empty-card">
                        <b>No Billing action yet.</b>
                        <p>Fully Paid records appear immediately. Other records appear when their current payment stage requires Billing checking.</p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($is_billing && $billingSelectedApproval): ?>
                <div class="billing-reopen-card <?php echo $billingSelectedApprovalBlockedReason !== "" ? "blocked" : ""; ?>">
                    <div class="billing-reopen-copy">
                        <span class="smart-step"><?php echo jobsBillingApprovalIsQuickUndo($billingSelectedApproval) ? "Quick Undo" : "Reopen Review"; ?></span>
                        <h3>Need to correct this Billing approval?</h3>
                        <p><?php echo h(jobsBillingApprovalTypeLabel($billingSelectedApproval["approval_type"] ?? "")); ?> was approved on <?php echo h(jobsDate($billingSelectedApproval["approved_at"] ?? "")); ?>. The original approval stays in History.</p>
                    </div>
                    <?php if ($billingSelectedApprovalBlockedReason === ""): ?>
                        <form method="POST" class="billing-reopen-form">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="billing_undo_approval">
                            <input type="hidden" name="approval_id" value="<?php echo intval($billingSelectedApproval["id"] ?? 0); ?>">
                            <div>
                                <label>Reason for reopen</label>
                                <select name="undo_reason" required>
                                    <option value="">Select reason</option>
                                    <?php foreach ($billingUndoReasonOptions as $undoCode => $undoLabel): ?>
                                        <option value="<?php echo h($undoCode); ?>"><?php echo h($undoLabel); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label>Remark <span class="field-helper">(required for Other)</span></label>
                                <input type="text" name="undo_remarks" maxlength="500" placeholder="Add a short note if needed">
                            </div>
                            <button class="btn btn-light" type="submit"><?php echo jobsBillingApprovalIsQuickUndo($billingSelectedApproval) ? "Undo Approval" : "Reopen Billing Review"; ?></button>
                        </form>
                    <?php else: ?>
                        <div class="billing-reopen-blocked"><b>Cannot reopen</b><span><?php echo h($billingSelectedApprovalBlockedReason); ?></span></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php endif; ?>
        </details>


<?php if (count($logs) > 0): ?>
            <details class="job-section job-history-section">
                <summary>
                    <span>Recent Movements</span>
                    <small>Audit trail / logs</small>
                </summary>
            <?php foreach ($logs as $log): ?>
                <div class="response-card">
                    <b><?php echo h($log["action"]); ?></b>
                    <small><?php echo h(jobsDate($log["created_at"])); ?> • <?php echo h($log["user_email"]); ?></small>
                    <p><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?><br><?php echo nl2br(h($log["details"] ?: "")); ?></p>
                </div>
            <?php endforeach; ?>
            </details>
        <?php endif; ?>
    </div>
    <?php
}

function renderJobsReports($conn, $is_backjob_view) {
    $typeWhere = jobsTypeWhere($is_backjob_view);
    $branchRows = jobsRows($conn, "SELECT request_branch, COUNT(*) AS total_count FROM job_tickets WHERE $typeWhere GROUP BY request_branch ORDER BY total_count DESC");
    $catRows = jobsRows($conn, "SELECT item_category, COUNT(*) AS total_count FROM job_tickets WHERE $typeWhere AND item_category IS NOT NULL AND item_category <> '' GROUP BY item_category ORDER BY total_count DESC");
    ?>
    <div class="report-grid">
        <div class="panel">
            <h2>Branch Summary</h2>
            <div class="table-wrap"><table><thead><tr><th>Branch</th><th>Jobs</th></tr></thead><tbody>
                <?php foreach ($branchRows as $row): ?><tr><td><b><?php echo h(jobsBranchLabel($row["request_branch"])); ?></b></td><td><?php echo intval($row["total_count"]); ?></td></tr><?php endforeach; ?>
                <?php if (count($branchRows) === 0): ?><tr><td colspan="2" class="empty">No branch summary yet.</td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
        <div class="panel">
            <h2>Category Summary</h2>
            <div class="table-wrap"><table><thead><tr><th>Category</th><th>Jobs</th></tr></thead><tbody>
                <?php foreach ($catRows as $row): ?><tr><td><b><?php echo h($row["item_category"]); ?></b></td><td><?php echo intval($row["total_count"]); ?></td></tr><?php endforeach; ?>
                <?php if (count($catRows) === 0): ?><tr><td colspan="2" class="empty">No category summary yet.</td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
    </div>
    <?php
}

function renderJobsHistory($historyRows) {
    ?>
    <div class="panel">
        <h2>Jobs Ticketing History</h2>
        <p class="panel-sub">Important movements only.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Job No.</th><th>Action</th><th>Status</th><th>Details</th><th>User</th></tr></thead>
                <tbody>
                    <?php foreach ($historyRows as $log): ?>
                        <tr>
                            <td><?php echo h(jobsDate($log["created_at"])); ?></td>
                            <td><b><?php echo h($log["job_no"]); ?></b></td>
                            <td><span class="pill gray"><?php echo h($log["action"]); ?></span></td>
                            <td><?php echo h(($log["old_status"] ?: "-") . " → " . ($log["new_status"] ?: "-")); ?></td>
                            <td><?php echo h($log["details"]); ?></td>
                            <td><?php echo h($log["user_email"]); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($historyRows) === 0): ?><tr><td colspan="6" class="empty">No jobs history yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}


/* PATCH V2 390: approved Stock Control Jobs Ticketing reference UI. */
function jobsStockUiIcon($name) {
    $icons = [
        "queue" => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        "warning" => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.3 2.9 1.8 17a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 2.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>',
        "document" => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h8"/></svg>',
        "check" => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg>',
        "calendar" => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>',
        "gear" => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 .6 1.7 1.7 0 0 0-.4 1.1V21h-4v-.1A1.7 1.7 0 0 0 8.6 19.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-.6-1 1.7 1.7 0 0 0-1.1-.4H3v-4h.1A1.7 1.7 0 0 0 4.6 8.6a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-.6 1.7 1.7 0 0 0 .4-1.1V3h4v.1A1.7 1.7 0 0 0 15.4 4a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 9c.13.36.34.7.6 1 .3.28.7.43 1.1.4h.1v4h-.1c-.4-.03-.8.12-1.1.4-.26.3-.47.64-.6 1Z"/></svg>',
        "return" => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 14-5-5 5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v5"/></svg>',
    ];
    return $icons[$name] ?? $icons["document"];
}

function jobsStockActiveSql($alias = "") {
    $p = $alias !== "" ? $alias . "." : "";
    return "UPPER(COALESCE({$p}status,'')) NOT IN ('COMPLETED','CANCELLED','REJECTED','QTN_CONVERTED','QTN_CLIENT_DECLINED','QTN_DECLINED')";
}

function jobsStockOverviewData($conn) {
    $active = jobsStockActiveSql();
    // PATCH V2 392: keep Overview's My Goldsmith Queue KPI synchronized with
    // the same real Goldsmith processing queue used by Work Queue.
    if (jobsTableExists($conn, 'goldsmith_accomplishments')) {
        $aggregateSql = jobsStockGoldsmithAggregateSql();
        $myWhere = jobsStockGoldsmithQueueWhere('my');
        $myQueue = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE $myWhere");
    } else {
        $myQueue = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION' AND UPPER(TRIM(COALESCE(process_goldsmith,'')))='OFJI' AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED')");
    }
    $needsMonitoring = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE (($active AND COALESCE(ticket_type,'JOB') <> 'QUOTATION' AND ((due_date IS NOT NULL AND due_date <= CURDATE()) OR status IN ('WAITING_FINAL_PAYMENT','FOR_BILLING','FOR_VERIFICATION','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE'))) OR (COALESCE(ticket_type,'JOB')='QUOTATION' AND status='QTN_SENT_TO_SM'))");
    $forwarded = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION' AND status IN ('FOR_BILLING','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')");
    $completed30 = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION' AND status='COMPLETED' AND COALESCE(branch_receive_at,updated_at) >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $attention = jobsRows($conn, "SELECT * FROM job_tickets WHERE (COALESCE(ticket_type,'JOB')='QUOTATION' AND status='QTN_SENT_TO_SM') OR (COALESCE(ticket_type,'JOB') <> 'QUOTATION' AND $active AND ((due_date IS NOT NULL AND due_date <= CURDATE()) OR status IN ('WAITING_FINAL_PAYMENT','FOR_BILLING','FOR_VERIFICATION','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE'))) ORDER BY CASE WHEN due_date IS NOT NULL AND due_date < CURDATE() THEN 0 WHEN status='QTN_SENT_TO_SM' THEN 1 WHEN status IN ('FOR_BILLING','FOR_VERIFICATION') THEN 2 ELSE 3 END, COALESCE(due_date,'9999-12-31') ASC, updated_at DESC LIMIT 4");
    return ["my_queue"=>$myQueue,"needs"=>$needsMonitoring,"forwarded"=>$forwarded,"completed30"=>$completed30,"attention"=>$attention];
}

function jobsStockGoldsmithAggregateSql() {
    return "SELECT job_id,
            COUNT(*) AS service_count,
            SUM(accomplishment_status = 'PENDING') AS pending_count,
            SUM(accomplishment_status = 'IN_PROGRESS') AS progress_count,
            SUM(accomplishment_status = 'COMPLETED') AS completed_count,
            SUM(accomplishment_status = 'UNABLE_TO_COMPLETE') AS unable_count,
            SUM(accomplishment_status = 'CANCELLED') AS cancelled_count,
            MAX(updated_at) AS accomplishment_updated_at,
            CASE
                WHEN SUM(accomplishment_status = 'CANCELLED') > 0 THEN 'CANCELLED'
                WHEN SUM(accomplishment_status = 'UNABLE_TO_COMPLETE') > 0 THEN 'UNABLE_TO_COMPLETE'
                WHEN COUNT(*) > 0 AND SUM(accomplishment_status = 'COMPLETED') = COUNT(*) THEN 'COMPLETED'
                WHEN SUM(accomplishment_status IN ('IN_PROGRESS','COMPLETED')) > 0 THEN 'IN_PROGRESS'
                ELSE 'PENDING'
            END AS ticket_status
        FROM goldsmith_accomplishments
        WHERE is_active = 1
        GROUP BY job_id";
}

function jobsStockGoldsmithQueueWhere($queueView) {
    $activeStages = "COALESCE(j.status,'') IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED')";
    /* PATCH V2 393:
       A Job is active in Work Queue only while Goldsmith processing is genuinely active.
       Old rows can keep stale due dates or active parent stages after completion, so use
       both accomplishment state and parent completion markers before showing them. */
    $notCompleted = "COALESCE(ga.ticket_status,'PENDING') NOT IN ('COMPLETED','CANCELLED')
        AND COALESCE(j.goldsmith_completion_date,'')=''
        AND UPPER(REPLACE(TRIM(COALESCE(j.jobs_status_goldsmith,'')),' ','_')) NOT IN ('COMPLETED','COMPLETE','CANCELLED')";
    $base = "COALESCE(j.ticket_type,'JOB') <> 'QUOTATION'
        AND UPPER(COALESCE(j.job_no,'')) NOT LIKE 'QTN-%'
        AND $activeStages
        AND $notCompleted";
    if ($queueView === 'my') {
        return $base . " AND UPPER(TRIM(COALESCE(j.process_goldsmith,'')))='OFJI'";
    }
    return $base . " AND UPPER(TRIM(COALESCE(j.process_goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')";
}

/* PATCH V2 968: Work Queue card/search filters apply to the listed rows only; the card counts stay unfiltered. */
function jobsStockQueueRowsWhere($conn, $where, $goldsmithWhere, $type, $urgency, $q, $p, $progressSql) {
    if ($urgency === 'overdue') $where = "($goldsmithWhere) AND {$p}due_date IS NOT NULL AND {$p}due_date < CURDATE()";
    elseif ($urgency === 'today') $where = "($goldsmithWhere) AND {$p}due_date = CURDATE()";
    elseif ($urgency === 'progress') $where = "($goldsmithWhere) AND $progressSql";
    $typeCol = "COALESCE({$p}ticket_type,'JOB')";
    if ($type === 'job') $where = "($where) AND $typeCol NOT IN ('BACKJOB','QUOTATION')";
    elseif ($type === 'quotation') $where = "($where) AND $typeCol = 'QUOTATION'";
    elseif ($type === 'backjob') $where = "($where) AND $typeCol = 'BACKJOB'";
    if ($q !== '') {
        $like = mysqli_real_escape_string($conn, addcslashes($q, '%_\\'));
        $where = "($where) AND ({$p}job_no LIKE '%$like%' OR {$p}customer_name LIKE '%$like%' OR {$p}rr_no LIKE '%$like%')";
    }
    return $where;
}

function jobsStockQueueData($conn, $queueView, $type = '', $urgency = '', $q = '') {
    $queueView = in_array($queueView, ['my','all','forwarded'], true) ? $queueView : 'my';
    $forwardedCounts = ['total'=>0,'billing'=>0,'branch'=>0,'receive'=>0];
    $quotationCount = 0;
    $backjobCount = 0;
    $jobCount = 0;

    if ($queueView === 'forwarded') {
        $where = "COALESCE(ticket_type,'JOB') <> 'QUOTATION'
            AND status IN ('FOR_BILLING','WAITING_FINAL_PAYMENT','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE')";
        $rowsWhere = jobsStockQueueRowsWhere($conn, $where, $where, '', '', $q, '', '1=1');
        $rows = jobsRows($conn, "SELECT * FROM job_tickets WHERE $rowsWhere
            ORDER BY CASE status
                WHEN 'FOR_BILLING' THEN 1
                WHEN 'WAITING_FINAL_PAYMENT' THEN 2
                WHEN 'FOR_BRANCH_RELEASE' THEN 3
                WHEN 'FOR_BRANCH_RECEIVE' THEN 4
                ELSE 5 END,
                updated_at DESC, id DESC LIMIT 30");
        $forwardedCounts['total'] = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $where");
        $forwardedCounts['billing'] = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $where AND status IN ('FOR_BILLING','WAITING_FINAL_PAYMENT')");
        $forwardedCounts['branch'] = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $where AND status='FOR_BRANCH_RELEASE'");
        $forwardedCounts['receive'] = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $where AND status='FOR_BRANCH_RECEIVE'");
        $queueTotal = $forwardedCounts['total'];
        $overdue = 0;
        $today = 0;
        $progress = 0;
    } elseif (jobsTableExists($conn, 'goldsmith_accomplishments')) {
        $aggregateSql = jobsStockGoldsmithAggregateSql();
        $goldsmithWhere = jobsStockGoldsmithQueueWhere($queueView === 'all' ? 'all' : 'my');
        $quotationWhere = "COALESCE(j.ticket_type,'JOB')='QUOTATION'
            AND COALESCE(j.status,'') IN ('QTN_SENT_TO_SM','QTN_CATEGORY_CORRECTION','QTN_APPROVED','QTN_CLIENT_APPROVED')";
        $where = $queueView === 'my' ? "(($goldsmithWhere) OR ($quotationWhere))" : $goldsmithWhere;
        $rowsWhere = jobsStockQueueRowsWhere($conn, $where, $goldsmithWhere, $type, $urgency, $q, 'j.', "COALESCE(ga.ticket_status,'PENDING')='IN_PROGRESS'");
        $select = "SELECT j.*, ga.ticket_status AS goldsmith_ticket_status,
                ga.service_count AS goldsmith_service_count,
                ga.pending_count AS goldsmith_pending_count,
                ga.progress_count AS goldsmith_progress_count,
                ga.accomplishment_updated_at
            FROM job_tickets j
            LEFT JOIN ($aggregateSql) ga ON ga.job_id = j.id
            WHERE $rowsWhere";
        $rows = jobsRows($conn, $select . " ORDER BY j.created_at DESC, j.id DESC LIMIT 50");
        $countBase = "FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE $where";
        $queueTotal = jobsCount($conn, "SELECT COUNT(*) AS total $countBase");
        $overdue = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE ($goldsmithWhere) AND j.due_date IS NOT NULL AND j.due_date < CURDATE()");
        $today = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE ($goldsmithWhere) AND j.due_date=CURDATE()");
        $progress = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE ($goldsmithWhere) AND COALESCE(ga.ticket_status,'PENDING')='IN_PROGRESS'");
        if ($queueView === 'my') {
            $quotationCount = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j WHERE $quotationWhere");
            $backjobCount = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE ($goldsmithWhere) AND COALESCE(j.ticket_type,'JOB')='BACKJOB'");
            $jobCount = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE ($goldsmithWhere) AND COALESCE(j.ticket_type,'JOB') NOT IN ('BACKJOB','QUOTATION')");
        }
    } else {
        $baseWhere = "COALESCE(ticket_type,'JOB') <> 'QUOTATION'
            AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED')
            AND COALESCE(goldsmith_completion_date,'')=''
            AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')),' ','_')) NOT IN ('COMPLETED','COMPLETE','CANCELLED')";
        if ($queueView === 'all') {
            $goldsmithWhere = $baseWhere . " AND UPPER(TRIM(COALESCE(process_goldsmith,''))) IN ('OFAR','OMOA','OBIC','OFJI','SWASIA')";
            $where = $goldsmithWhere;
        } else {
            $goldsmithWhere = $baseWhere . " AND UPPER(TRIM(COALESCE(process_goldsmith,'')))='OFJI'";
            $quotationWhere = "COALESCE(ticket_type,'JOB')='QUOTATION'
                AND COALESCE(status,'') IN ('QTN_SENT_TO_SM','QTN_CATEGORY_CORRECTION','QTN_APPROVED','QTN_CLIENT_APPROVED')";
            $where = "(($goldsmithWhere) OR ($quotationWhere))";
        }
        $rowsWhere = jobsStockQueueRowsWhere($conn, $where, $goldsmithWhere, $type, $urgency, $q, '', "status IN ('IN_GOLDSMITH_PROCESS','IN_PROGRESS')");
        $rows = jobsRows($conn, "SELECT * FROM job_tickets WHERE $rowsWhere ORDER BY created_at DESC, id DESC LIMIT 50");
        $queueTotal = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $where");
        $overdue = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE ($goldsmithWhere) AND due_date IS NOT NULL AND due_date < CURDATE()");
        $today = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE ($goldsmithWhere) AND due_date=CURDATE()");
        $progress = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE ($goldsmithWhere) AND status IN ('IN_GOLDSMITH_PROCESS','IN_PROGRESS')");
        if ($queueView === 'my') {
            $quotationCount = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE $quotationWhere");
            $backjobCount = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE ($goldsmithWhere) AND COALESCE(ticket_type,'JOB')='BACKJOB'");
            $jobCount = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets WHERE ($goldsmithWhere) AND COALESCE(ticket_type,'JOB') NOT IN ('BACKJOB','QUOTATION')");
        }
    }

    if ($queueView === 'my') {
        $my = $queueTotal;
    } elseif (jobsTableExists($conn, 'goldsmith_accomplishments')) {
        $aggregateSql = jobsStockGoldsmithAggregateSql();
        $myWhere = jobsStockGoldsmithQueueWhere('my');
        $my = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets j LEFT JOIN ($aggregateSql) ga ON ga.job_id=j.id WHERE $myWhere");
    } else {
        $my = jobsCount($conn, "SELECT COUNT(*) AS total FROM job_tickets
            WHERE COALESCE(ticket_type,'JOB') <> 'QUOTATION'
              AND UPPER(TRIM(COALESCE(process_goldsmith,'')))='OFJI'
              AND status IN ('FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED')
              AND COALESCE(goldsmith_completion_date,'')=''
              AND UPPER(REPLACE(TRIM(COALESCE(jobs_status_goldsmith,'')),' ','_')) NOT IN ('COMPLETED','COMPLETE','CANCELLED')");
    }

    return [
        'rows'=>$rows,
        'my'=>$my,
        'total'=>$queueTotal,
        'overdue'=>$overdue,
        'today'=>$today,
        'progress'=>$progress,
        'jobs'=>$jobCount,
        'quotations'=>$quotationCount,
        'backjobs'=>$backjobCount,
        'forwarded'=>$forwardedCounts,
    ];
}

function jobsStockUiStatus($row, $queueView = '') {
    $status = strtoupper(trim((string)($row["status"] ?? "")));
    $goldsmithStatus = strtoupper(trim((string)($row['goldsmith_ticket_status'] ?? '')));
    $due = trim((string)($row["due_date"] ?? ""));
    $goldsmithDone = !empty($row['goldsmith_completion_date'] ?? null)
        || in_array(strtoupper(str_replace(' ', '_', trim((string)($row['jobs_status_goldsmith'] ?? '')))), ['COMPLETED','COMPLETE'], true)
        || $goldsmithStatus === 'COMPLETED';

    if ($queueView === 'forwarded' || $goldsmithDone) {
        if ($status === 'FOR_BILLING') return ['For Billing','info'];
        if ($status === 'WAITING_FINAL_PAYMENT') return ['Final Payment','warning'];
        if ($status === 'FOR_BRANCH_RELEASE') return ['For Branch Release','info'];
        if ($status === 'FOR_BRANCH_RECEIVE') return ['For Branch Receive','info'];
        if ($status === 'COMPLETED') return ['Completed','success'];
        if ($status === 'CANCELLED') return ['Cancelled','muted'];
        if ($goldsmithDone) return ['Goldsmith Completed','success'];
    }

    if ($goldsmithStatus !== '') {
        if ($due !== "" && strtotime($due) < strtotime(date('Y-m-d')) && in_array($goldsmithStatus, ['PENDING','IN_PROGRESS','UNABLE_TO_COMPLETE'], true)) return ["Overdue","danger"];
        if ($goldsmithStatus === 'IN_PROGRESS') return ['In Progress','success'];
        if ($goldsmithStatus === 'PENDING') return ['Pending','info'];
        if ($goldsmithStatus === 'UNABLE_TO_COMPLETE') return ['Needs Attention','warning'];
        if ($goldsmithStatus === 'COMPLETED') return ['Completed','success'];
        if ($goldsmithStatus === 'CANCELLED') return ['Cancelled','muted'];
    }

    if ($due !== "" && strtotime($due) < strtotime(date('Y-m-d'))
        && in_array($status, ['FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED'], true)) {
        return ["Overdue","danger"];
    }
    if ($status === 'QTN_SENT_TO_SM') return ["For Approval","warning"];
    if ($status === 'QTN_CATEGORY_CORRECTION') return ["Returned for Correction","warning"];
    if (in_array($status, ['QTN_APPROVED','QTN_CLIENT_APPROVED'], true)) return ["Approved","success"];
    if (in_array($status, ['QTN_DECLINED','QTN_CLIENT_DECLINED'], true)) return ["Declined","danger"];
    if ($status === 'FOR_BILLING') return ["For Billing","info"];
    if ($status === 'WAITING_FINAL_PAYMENT') return ["Final Payment","warning"];
    if ($status === 'FOR_BRANCH_RELEASE') return ["For Branch Release","info"];
    if ($status === 'FOR_BRANCH_RECEIVE') return ["For Branch Receive","info"];
    if ($status === 'COMPLETED') return ["Completed","success"];
    if ($status === 'CANCELLED') return ["Cancelled","muted"];
    if (in_array($status, ['IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED','FOR_GOLDSMITH'], true)) return ["In Progress","success"];
    return [jobsDisplayStatus($status), "info"];
}

function jobsStockCompactServices($row, $limit = 2) {
    $parts = jobsServiceSummaryParts(($row["items_description"] ?? "") ?: ($row["jobs_description"] ?? ""));
    if (empty($parts)) return '<span class="jobs-v390-service muted">-</span>';
    $html = '';
    foreach (array_slice($parts, 0, $limit) as $part) $html .= '<span class="jobs-v390-service">' . h($part) . '</span>';
    $more = count($parts) - min(count($parts), $limit);
    if ($more > 0) $html .= '<span class="jobs-v390-service-more">+' . intval($more) . '</span>';
    return $html;
}

function jobsStockItemLabel($row) {
    $category = trim((string)(($row["item_category"] ?? "") ?: "-"));
    $qty = trim((string)(($row["item_quantity"] ?? "") ?: ""));
    return $category . ($qty !== "" ? " ×" . $qty : "");
}

function jobsStockRenderPageHeader($title, $subtitle) {
    echo '<div class="jobs-v390-page-head"><div><h1>' . h($title) . '</h1><p>' . h($subtitle) . '</p></div></div>';
}

function jobsStockRenderKpi($icon, $label, $value, $support, $tone = "blue", $href = "", $active = false, $arrow = true) {
    $tag = $href !== "" ? 'a' : 'div';
    echo '<' . $tag . ($href !== "" ? ' href="' . h($href) . '"' : '') . ' class="jobs-v390-kpi' . ($active ? ' is-active' : '') . '"' . ($active ? ' aria-current="true"' : '') . '>';
    echo '<span class="jobs-v390-icon tone-' . h($tone) . '">' . jobsStockUiIcon($icon) . '</span>';
    echo '<span class="jobs-v390-kpi-copy"><small>' . h($label) . '</small><strong>' . intval($value) . '</strong>' . ($support !== '' ? '<em>' . h($support) . '</em>' : '') . '</span>';
    if ($href !== "" && $arrow) echo '<span class="jobs-v390-kpi-arrow">›</span>';
    echo '</' . $tag . '>';
}

function jobsStockRenderOverview($conn) {
    $data = jobsStockOverviewData($conn);
    jobsStockRenderPageHeader("Jobs Overview", "Your job tickets at a glance. Manage, monitor and take action.");
    echo '<div class="jobs-v390-kpis">';
    jobsStockRenderKpi('queue','My Goldsmith Queue',$data['my_queue'],'Jobs assigned to you','blue','jobs_ticketing.php?workspace=work_queue&queue=my');
    jobsStockRenderKpi('warning','Needs Monitoring',$data['needs'],'Require follow-up','amber','jobs_ticketing.php?workspace=monitoring&view=all');
    jobsStockRenderKpi('document','For Billing / Branch',$data['forwarded'],'Ready for billing','blue','jobs_ticketing.php?workspace=work_queue&queue=forwarded');
    jobsStockRenderKpi('check','Completed',$data['completed30'],'In the last 30 days','green','jobs_ticketing.php?workspace=monitoring&view=completed');
    echo '</div>';
    echo '<div class="jobs-v390-overview-grid">';
    echo '<section class="jobs-v390-panel"><div class="jobs-v390-panel-head"><div><h2>Needs Your Attention</h2><p>Items require your action today.</p></div><a href="jobs_ticketing.php?workspace=work_queue&queue=all">View All</a></div><div class="jobs-v390-attention">';
    if (empty($data['attention'])) echo '<div class="jobs-v390-empty">No urgent Jobs need attention right now.</div>';
    foreach ($data['attention'] as $row) {
        [$label,$tone] = jobsStockUiStatus($row);
        $ticketType = jobsIsQuotationType($row['ticket_type'] ?? '') ? 'quotation' : (jobsIsBackJobType($row['ticket_type'] ?? '') ? 'backjob' : 'job');
        $href = 'jobs_ticketing.php?workspace=monitoring&view=' . ($ticketType === 'quotation' ? 'quotations' : ($ticketType === 'backjob' ? 'backjobs' : 'all')) . '&mode=dashboard&ticket_type=' . $ticketType . '&job_id=' . intval($row['id']);
        $due = !empty($row['due_date']) ? date('M d', strtotime($row['due_date'])) : '-';
        echo '<a class="jobs-v390-attention-row" href="' . h($href) . '"><span class="jobs-v390-att-main"><b>' . h($row['job_no'] ?? '-') . '</b><small>' . h(($row['customer_name'] ?? '') ?: '-') . '</small></span><span class="jobs-v390-badge ' . h($tone) . '">' . h($label) . '</span><span class="jobs-v390-due">Due ' . h($due) . '</span></a>';
    }
    echo '</div></section>';
    echo '<section class="jobs-v390-panel"><div class="jobs-v390-panel-head"><div><h2>Quick Actions</h2><p>Create new tickets and requests.</p></div></div><div class="jobs-v390-quick-list">';
    $actions = [
        ['document','New Job Ticket','Create a new job for repair or service','jobs_ticketing.php?workspace=create_submit&mode=submit&ticket_type=job'],
        ['document','Create Quotation','Prepare a quotation for customer approval','jobs_ticketing.php?workspace=create_submit&mode=submit&ticket_type=quotation'],
        ['return','Submit BackJob','Submit a back job for processing','jobs_ticketing.php?workspace=create_submit&mode=submit&ticket_type=backjob'],
    ];
    foreach ($actions as $a) echo '<a class="jobs-v390-quick" href="' . h($a[3]) . '"><span class="jobs-v390-icon tone-blue">' . jobsStockUiIcon($a[0]) . '</span><span><b>' . h($a[1]) . '</b><small>' . h($a[2]) . '</small></span><i>›</i></a>';
    echo '</div></section></div>';
}


function jobsStockGoldsmithSnapshot($conn, $jobId) {
    if ($jobId <= 0 || !jobsTableExists($conn, 'goldsmith_accomplishments')) return [];
    $rows = jobsRowsPrepared($conn, "SELECT
            COUNT(*) AS service_count,
            SUM(accomplishment_status='PENDING') AS pending_count,
            SUM(accomplishment_status='IN_PROGRESS') AS progress_count,
            SUM(accomplishment_status='COMPLETED') AS completed_count,
            SUM(accomplishment_status='UNABLE_TO_COMPLETE') AS unable_count,
            SUM(accomplishment_status='CANCELLED') AS cancelled_count,
            MAX(NULLIF(goldsmith_name,'')) AS actual_goldsmith,
            MIN(started_at) AS started_at,
            MAX(completed_at) AS completed_at,
            MAX(NULLIF(accomplishment_remarks,'')) AS accomplishment_remarks,
            MAX(updated_at) AS accomplishment_updated_at,
            CASE
                WHEN SUM(accomplishment_status='CANCELLED') > 0 THEN 'CANCELLED'
                WHEN SUM(accomplishment_status='UNABLE_TO_COMPLETE') > 0 THEN 'UNABLE_TO_COMPLETE'
                WHEN COUNT(*) > 0 AND SUM(accomplishment_status='COMPLETED')=COUNT(*) THEN 'COMPLETED'
                WHEN SUM(accomplishment_status IN ('IN_PROGRESS','COMPLETED')) > 0 THEN 'IN_PROGRESS'
                ELSE 'PENDING'
            END AS ticket_status
        FROM goldsmith_accomplishments
        WHERE job_id=? AND is_active=1
        GROUP BY job_id", "i", $jobId);
    return $rows[0] ?? [];
}

function jobsStockQueueDetailUrl($jobId, $queueView) {
    $queueView = in_array($queueView, ['my','all','forwarded'], true) ? $queueView : 'my';
    return 'jobs_ticketing.php?workspace=work_queue&queue=' . rawurlencode($queueView)
        . '&mode=dashboard&ticket_type=job&job_id=' . intval($jobId) . '&queue_detail=1';
}

function jobsStockQueueRouteLabel($status) {
    $status = strtoupper(trim((string)$status));
    $map = [
        'FOR_GOLDSMITH' => 'For Goldsmith',
        'IN_GOLDSMITH_PROCESS' => 'Goldsmith Processing',
        'IN_PROGRESS' => 'Goldsmith Processing',
        'SM_RECEIVED' => 'Stock Control Received',
        'JOBS_RECEIVED' => 'Jobs Received',
        'FOR_BILLING' => 'For Billing',
        'WAITING_FINAL_PAYMENT' => 'Waiting Final Payment',
        'FOR_BRANCH_RELEASE' => 'For Branch Release',
        'FOR_BRANCH_RECEIVE' => 'For Branch Receive',
        'COMPLETED' => 'Completed',
        'CANCELLED' => 'Cancelled',
    ];
    return $map[$status] ?? jobsDisplayStatus($status);
}

function jobsStockRenderWorkQueueDetail($conn, $job, $queueView) {
    if (!$job) {
        jobsStockRenderPageHeader("Work Queue", "The selected Job could not be found.");
        echo '<div class="jobs-v393-detail-empty"><a href="jobs_ticketing.php?workspace=work_queue&queue=' . h($queueView) . '">← Back to Work Queue</a><p>This Job may have moved to another workflow stage.</p></div>';
        return;
    }

    $jobId = intval($job['id'] ?? 0);
    $snapshot = jobsStockGoldsmithSnapshot($conn, $jobId);
    $goldsmithStatus = strtoupper(trim((string)($snapshot['ticket_status'] ?? '')));
    $parentStatus = strtoupper(trim((string)($job['status'] ?? '')));
    $workspace = jobsNormalizeGoldsmith($job['process_goldsmith'] ?? $job['goldsmith'] ?? '');
    $goldsmithDone = !empty($job['goldsmith_completion_date'] ?? null)
        || in_array(strtoupper(str_replace(' ', '_', trim((string)($job['jobs_status_goldsmith'] ?? '')))), ['COMPLETED','COMPLETE'], true)
        || $goldsmithStatus === 'COMPLETED';
    $activeParent = in_array($parentStatus, ['FOR_GOLDSMITH','IN_GOLDSMITH_PROCESS','IN_PROGRESS','SM_RECEIVED','JOBS_RECEIVED'], true);
    $canProcessHere = ($workspace === 'OFJI') && $activeParent && !$goldsmithDone && !in_array($goldsmithStatus, ['COMPLETED','CANCELLED'], true);

    $statusRow = $job;
    $statusRow['goldsmith_ticket_status'] = $goldsmithStatus;
    [$statusLabel,$tone] = jobsStockUiStatus($statusRow, $queueView);

    $due = !empty($job['due_date']) ? date('M d, Y', strtotime($job['due_date'])) : '-';
    $updated = !empty($job['updated_at']) ? date('M d, Y h:i A', strtotime($job['updated_at'])) : '-';
    $created = !empty($job['created_at']) ? date('M d, Y h:i A', strtotime($job['created_at'])) : '-';

    echo '<div class="jobs-v393-detail">';
    echo '<a class="jobs-v393-back" href="jobs_ticketing.php?workspace=work_queue&queue=' . h($queueView) . '">← Back to Work Queue</a>';
    echo '<div class="jobs-v393-detail-head"><div><h1>' . h($job['job_no'] ?? '-') . '</h1><p>' . h(($job['customer_name'] ?? '') ?: '-') . ' • ' . h(jobsBranchLabel(($job['request_branch'] ?? '') ?: '-')) . '</p></div><span class="jobs-v390-badge ' . h($tone) . '">' . h($statusLabel) . '</span></div>';

    echo '<section class="jobs-v393-summary-grid">';
    $summary = [
        ['LWF / Ref', ($job['rr_no'] ?? '') ?: '-'],
        ['Item', jobsStockItemLabel($job)],
        ['Goldsmith Workspace', jobsGoldsmithProcessorLabel($workspace)],
        ['Goldsmith Status', $goldsmithStatus !== '' ? ucwords(strtolower(str_replace('_',' ',$goldsmithStatus))) : '-'],
        ['Due Date', $due],
        ['Route Status', jobsStockQueueRouteLabel($parentStatus)],
        ['Created', $created],
        ['Updated', $updated],
    ];
    foreach ($summary as $item) {
        echo '<div class="jobs-v393-summary-item"><small>' . h($item[0]) . '</small><b>' . h($item[1]) . '</b></div>';
    }
    echo '</section>';

    $attachmentPath = trim((string)($job['attachment_path'] ?? ''));
    $attachmentName = trim((string)($job['attachment_name'] ?? ''));
    echo '<section class="jobs-v390-panel jobs-v393-attachment"><div class="jobs-v390-panel-head"><div><h2>Branch Attachment</h2><p>Supporting file submitted with this Job Ticket.</p></div></div>';
    if ($attachmentPath !== '') {
        echo '<div class="jobs-v393-attachment-row"><div><span>File</span><b>' . h($attachmentName !== '' ? $attachmentName : 'Job attachment') . '</b></div><a class="btn btn-light" href="' . h($attachmentPath) . '" target="_blank" rel="noopener">Open Attachment</a></div>';
    } else {
        echo '<div class="jobs-v393-detail-empty"><p>No attachment was recorded for this older Job Ticket.</p></div>';
    }
    echo '</section>';

    echo '<div class="jobs-v393-detail-grid">';
    echo '<section class="jobs-v390-panel"><div class="jobs-v390-panel-head"><div><h2>Job Services</h2><p>Services remain grouped under the same Job record.</p></div></div>';
    echo '<div class="jobs-v393-service-box">' . jobsStockCompactServices($job, 8) . '</div></section>';

    echo '<section class="jobs-v390-panel"><div class="jobs-v390-panel-head"><div><h2>Current Workflow</h2><p>One source of truth for Goldsmith and downstream routing.</p></div></div>';
    echo '<div class="jobs-v393-route">';
    echo '<div><span>Current workspace</span><b>' . h(jobsGoldsmithProcessorLabel($workspace)) . '</b></div>';
    echo '<div><span>Goldsmith result</span><b>' . h($goldsmithStatus !== '' ? ucwords(strtolower(str_replace('_',' ',$goldsmithStatus))) : '-') . '</b></div>';
    echo '<div><span>Next route</span><b>' . h(jobsStockQueueRouteLabel($parentStatus)) . '</b></div>';
    echo '</div></section>';
    echo '</div>';

    if ($canProcessHere) {
        $actualOptions = function_exists('ordesk_goldsmith_actual_names') ? ordesk_goldsmith_actual_names('OFJI') : ['Edgar','Out Source','SW PRODUCTION'];
        $statusOptions = function_exists('ordesk_goldsmith_status_options') ? ordesk_goldsmith_status_options() : [
            'PENDING'=>'Pending','IN_PROGRESS'=>'In Progress','COMPLETED'=>'Completed','UNABLE_TO_COMPLETE'=>'Unable to Complete','CANCELLED'=>'Cancelled'
        ];
        echo '<section class="jobs-v390-panel jobs-v393-processing"><div class="jobs-v390-panel-head"><div><h2>Goldsmith Processing</h2><p>Process this OFJI Job here without leaving the Jobs Ticketing workspace.</p></div></div>';
        echo '<form method="POST" action="goldsmith_accomplishments.php" class="jobs-v393-process-form">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="update_ticket_processing">';
        echo '<input type="hidden" name="job_id" value="' . $jobId . '">';
        echo '<input type="hidden" name="return_target" value="jobs_work_queue">';
        echo '<input type="hidden" name="return_queue" value="' . h($queueView) . '">';
        echo '<div><label>Actual Goldsmith *</label><select name="actual_goldsmith" required><option value="">Select Goldsmith</option>';
        foreach ($actualOptions as $name) {
            $selected = strcasecmp((string)($snapshot['actual_goldsmith'] ?? ''), (string)$name) === 0 ? ' selected' : '';
            echo '<option value="' . h($name) . '"' . $selected . '>' . h($name) . '</option>';
        }
        echo '</select></div>';
        echo '<div><label>Goldsmith Status *</label><select name="goldsmith_status" required>';
        foreach ($statusOptions as $value=>$label) {
            $selected = strtoupper($value) === ($goldsmithStatus !== '' ? $goldsmithStatus : 'PENDING') ? ' selected' : '';
            echo '<option value="' . h($value) . '"' . $selected . '>' . h($label) . '</option>';
        }
        echo '</select></div>';
        echo '<div><label>Release Raw Material</label><input type="text" name="release_raw_material" value="' . h($job['release_raw_material'] ?? '') . '" placeholder="Optional"></div>';
        echo '<div class="wide"><label>Stock Control Remarks</label><textarea name="workspace_remarks" placeholder="Optional note">' . h(($job['sm_remarks'] ?? '') ?: ($snapshot['accomplishment_remarks'] ?? '')) . '</textarea></div>';
        echo '<div class="wide jobs-v393-process-actions"><button class="btn btn-primary" type="submit">Save Goldsmith Processing</button></div>';
        echo '</form>';

        echo '<details class="jobs-v393-forward"><summary>Forward to another Goldsmith workspace</summary>';
        echo '<form method="POST" action="goldsmith_accomplishments.php" class="jobs-v393-process-form">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="forward_goldsmith_job"><input type="hidden" name="job_id" value="' . $jobId . '">';
        echo '<input type="hidden" name="return_target" value="jobs_work_queue"><input type="hidden" name="return_queue" value="' . h($queueView) . '">';
        echo '<div><label>Forward To *</label><select name="forward_to" required><option value="">Select workspace</option>';
        foreach (ordesk_goldsmith_workspaces() as $target) {
            if ($target === 'OFJI') continue;
            echo '<option value="' . h($target) . '">' . h(jobsGoldsmithProcessorLabel($target)) . '</option>';
        }
        echo '</select></div>';
        echo '<div><label>Reason *</label><select name="forward_reason" required><option value="">Select reason</option>';
        $reasons = [
            'WORKLOAD_CAPACITY'=>'Workload / Capacity',
            'REQUIRED_EXPERTISE'=>'Required Goldsmith Expertise',
            'EQUIPMENT_FACILITY'=>'Equipment / Facility Needed',
            'MANAGEMENT_INSTRUCTION'=>'Management Instruction',
            'OTHER'=>'Other',
        ];
        foreach ($reasons as $value=>$label) echo '<option value="' . h($value) . '">' . h($label) . '</option>';
        echo '</select></div>';
        echo '<div class="wide"><label>Remark</label><textarea name="forward_remarks" maxlength="500" placeholder="Short note for receiving workspace"></textarea></div>';
        echo '<div class="wide jobs-v393-process-actions"><button class="btn btn-light" type="submit">Forward Job</button></div></form></details>';
        echo '</section>';
    } else {
        echo '<section class="jobs-v390-panel jobs-v393-readonly"><div class="jobs-v390-panel-head"><div><h2>' . ($goldsmithDone ? 'Goldsmith Work Completed' : 'Read-only Monitoring') . '</h2><p>';
        if ($goldsmithDone) {
            echo 'Goldsmith processing is complete. This record is now following the route shown above; an old due date no longer makes it overdue.';
        } elseif ($workspace !== 'OFJI') {
            echo 'This Job belongs to ' . h(jobsGoldsmithProcessorLabel($workspace)) . '. Stock Control has shadow visibility only.';
        } else {
            echo 'This Job is no longer in an editable Goldsmith stage.';
        }
        echo '</p></div></div></section>';
    }

    if (jobsTableExists($conn, 'job_goldsmith_transfers')) {
        $transfers = jobsRowsPrepared($conn, "SELECT * FROM job_goldsmith_transfers WHERE job_id=? ORDER BY id DESC LIMIT 8", "i", $jobId);
        if (!empty($transfers)) {
            echo '<section class="jobs-v390-panel"><div class="jobs-v390-panel-head"><div><h2>Forward History</h2><p>Previous Goldsmith workspace transfers for this Job.</p></div></div><div class="jobs-v393-history">';
            foreach ($transfers as $tr) {
                echo '<div><b>' . h(jobsGoldsmithProcessorLabel($tr['from_workspace'] ?? '')) . ' → ' . h(jobsGoldsmithProcessorLabel($tr['to_workspace'] ?? '')) . '</b><small>' . h(($tr['reason_label'] ?? '') ?: '-') . ' • ' . h(!empty($tr['forwarded_at']) ? date('M d, Y h:i A', strtotime($tr['forwarded_at'])) : '-') . '</small></div>';
            }
            echo '</div></section>';
        }
    }

    echo '</div>';
}

function jobsStockRequestType($row) {
    $type = strtoupper(trim((string)($row['ticket_type'] ?? 'JOB')));
    if ($type === 'QUOTATION') return ['Quotation','quotation'];
    if ($type === 'BACKJOB') return ['BackJob','backjob'];
    return ['Job','job'];
}

function jobsStockWorkQueueRowUrl($row, $queueView) {
    $jobId = intval($row['id'] ?? 0);
    [$typeLabel,$typeKey] = jobsStockRequestType($row);
    if ($typeKey === 'quotation') {
        return 'jobs_ticketing.php?workspace=monitoring&view=quotations&mode=dashboard&ticket_type=quotation&job_id=' . $jobId;
    }
    return jobsStockQueueDetailUrl($jobId, $queueView);
}

/* PATCH V2 968: "With" = whose queue the row sits in (All Active: Goldsmith workspace, Forwarded: Billing / Branch). */
function jobsStockWithCell($row, $queueView) {
    if ($queueView === 'forwarded') {
        $status = strtoupper(trim((string)($row['status'] ?? '')));
        if (in_array($status, ['FOR_BILLING','WAITING_FINAL_PAYMENT'], true)) return '<span class="jobs-v390-with bi"><i></i>Billing</span>';
        return '<span class="jobs-v390-with br"><i></i>Branch</span>';
    }
    $ws = jobsNormalizeGoldsmith($row['process_goldsmith'] ?? '');
    if ($ws === 'OFJI') return '<span class="jobs-v390-with me">Stock Control<small>Your queue</small></span>';
    return '<span class="jobs-v390-with">' . h(jobsGoldsmithProcessorLabel($ws)) . '<small>Goldsmith workspace</small></span>';
}

function jobsStockDueCell($row, $queueView, $typeKey) {
    if (empty($row['due_date'])) return '<b class="jobs-v390-primary">-</b>';
    $dueTs = strtotime($row['due_date']);
    $label = date('M d', $dueTs);
    if ($queueView !== 'forwarded' && $typeKey !== 'quotation') {
        $days = intval(floor((strtotime(date('Y-m-d')) - $dueTs) / 86400));
        if ($days === 0) return '<span class="jobs-v390-due-chip today">Today</span>';
        if ($days > 0) return '<span class="jobs-v390-due-chip late">Overdue ' . $days . 'd</span><small>' . h($label) . '</small>';
    }
    return '<b class="jobs-v390-primary">' . h($label) . '</b>';
}

function jobsStockRenderQueueTable($rows, $queueView) {
    $withCol = $queueView !== 'my';
    echo '<div class="jobs-v390-table-wrap"><table class="jobs-v390-table' . ($withCol ? ' with-col' : '') . '"><thead><tr><th>Request / Ref</th><th>Customer / Branch</th><th>Item</th><th>Services</th><th>Status</th>' . ($withCol ? '<th>With</th>' : '') . '<th>Due</th><th>Action</th></tr></thead><tbody>';
    if (empty($rows)) echo '<tr><td colspan="' . ($withCol ? 8 : 7) . '" class="jobs-v390-empty">No requests found here.</td></tr>';
    foreach ($rows as $row) {
        [$statusLabel,$tone] = jobsStockUiStatus($row, $queueView);
        [$typeLabel,$typeKey] = jobsStockRequestType($row);
        $submitted = !empty($row['created_at']) ? date('M d, h:i A', strtotime($row['created_at'])) : '-';
        $href = jobsStockWorkQueueRowUrl($row, $queueView);
        $typeBadge = '<span class="jobs-v394-type jobs-v394-type-' . h($typeKey) . '">' . h($typeLabel) . '</span>';
        echo '<tr><td data-label="Request / Ref"><div class="jobs-v390-job-line"><b class="jobs-v390-primary">' . h($row['job_no'] ?? '-') . '</b>' . $typeBadge . '</div><small>LWF #: ' . h(($row['rr_no'] ?? '') ?: '-') . '</small><small class="jobs-v390-submitted">Submitted ' . h($submitted) . '</small></td>';
        echo '<td data-label="Customer / Branch"><b class="jobs-v390-primary">' . h(($row['customer_name'] ?? '') ?: '-') . '</b><small>' . h(jobsBranchLabel(($row['request_branch'] ?? '') ?: '-')) . '</small></td>';
        echo '<td data-label="Item"><b class="jobs-v390-primary">' . h(jobsStockItemLabel($row)) . '</b></td>';
        echo '<td data-label="Services"><div class="jobs-v390-services">' . jobsStockCompactServices($row) . '</div></td>';
        echo '<td data-label="Status"><span class="jobs-v390-badge ' . h($tone) . '">' . h($statusLabel) . '</span></td>';
        if ($withCol) echo '<td data-label="With">' . jobsStockWithCell($row, $queueView) . '</td>';
        echo '<td data-label="Due">' . jobsStockDueCell($row, $queueView, $typeKey) . '</td>';
        echo '<td data-label="Action"><a class="jobs-v390-view" href="' . h($href) . '">' . ($typeKey === 'quotation' ? 'Review' : 'View') . '</a></td></tr>';
    }
    echo '</tbody></table></div>';
}

function jobsStockRenderWorkQueue($conn, $queueView, $selectedJob = null) {
    if ($selectedJob && intval($_GET['queue_detail'] ?? 0) === 1) {
        jobsStockRenderWorkQueueDetail($conn, $selectedJob, $queueView);
        return;
    }

    /* PATCH V2 968: cards are filters (type / urgency), search by job no., customer or LWF #; counts stay unfiltered. */
    $fType = strtolower(trim((string)($_GET['type'] ?? '')));
    if ($queueView !== 'my' || !in_array($fType, ['job','quotation','backjob'], true)) $fType = '';
    $fUrg = strtolower(trim((string)($_GET['urgency'] ?? '')));
    if ($queueView === 'forwarded' || !in_array($fUrg, ['overdue','today','progress'], true)) $fUrg = '';
    $fQ = trim((string)($_GET['q'] ?? ''));
    if (function_exists('mb_substr')) $fQ = mb_substr($fQ, 0, 80);
    $data = jobsStockQueueData($conn, $queueView, $fType, $fUrg, $fQ);
    $qUrl = function ($t, $u) use ($queueView, $fQ) {
        return 'jobs_ticketing.php?workspace=work_queue&queue=' . $queueView . ($t !== '' ? '&type=' . $t : '') . ($u !== '' ? '&urgency=' . $u : '') . ($fQ !== '' ? '&q=' . rawurlencode($fQ) : '');
    };
    $urgUrl = function ($u) use ($qUrl, $fType, $fUrg) { return $qUrl($fType, $fUrg === $u ? '' : $u); };
    jobsStockRenderPageHeader("Work Queue", "Your overall Stock Control inbox for Jobs, Quotations, and BackJobs.");
    echo '<div class="jobs-v390-wq-top"><nav class="jobs-v390-tabs">';
    foreach (["my"=>"My Queue","all"=>"All Active","forwarded"=>"Forwarded"] as $key=>$label) echo '<a class="' . ($queueView===$key?'active':'') . '" href="jobs_ticketing.php?workspace=work_queue&queue=' . h($key) . '">' . h($label) . '</a>';
    echo '</nav><form method="GET" action="jobs_ticketing.php" class="jobs-v390-wq-search"><input type="hidden" name="workspace" value="work_queue"><input type="hidden" name="queue" value="' . h($queueView) . '">';
    if ($fType !== '') echo '<input type="hidden" name="type" value="' . h($fType) . '">';
    if ($fUrg !== '') echo '<input type="hidden" name="urgency" value="' . h($fUrg) . '">';
    echo '<input type="search" name="q" value="' . h($fQ) . '" maxlength="80" placeholder="Search job no., customer, LWF #..." aria-label="Search Work Queue"></form></div>';

    if ($queueView === 'forwarded') {
        echo '<div class="jobs-v390-kpis">';
        jobsStockRenderKpi('document','Forwarded',$data['forwarded']['total'],'Moved beyond Goldsmith','blue');
        jobsStockRenderKpi('document','For Billing',$data['forwarded']['billing'],'Billing / payment action','blue');
        jobsStockRenderKpi('check','For Branch Release',$data['forwarded']['branch'],'Ready for Branch release','green');
        jobsStockRenderKpi('queue','For Branch Receive',$data['forwarded']['receive'],'Awaiting Branch receive','blue');
        echo '</div>';
    } elseif ($queueView === 'all') {
        echo '<div class="jobs-v390-kpis">';
        jobsStockRenderKpi('queue','All active',$data['total'],'','blue',$qUrl('',''),$fUrg==='',false);
        jobsStockRenderKpi('warning','Overdue',$data['overdue'],'','red',$urgUrl('overdue'),$fUrg==='overdue',false);
        jobsStockRenderKpi('calendar','Due today',$data['today'],'','amber',$urgUrl('today'),$fUrg==='today',false);
        jobsStockRenderKpi('gear','In progress',$data['progress'],'','green',$urgUrl('progress'),$fUrg==='progress',false);
        echo '</div>';
    } else {
        echo '<div class="jobs-v390-kgroups"><div><div class="jobs-v390-kgroup-label">Request type</div><div class="jobs-v390-kpis">';
        jobsStockRenderKpi('queue','All requests',$data['my'],'','blue',$qUrl('',$fUrg),$fType==='',false);
        jobsStockRenderKpi('document','Jobs',$data['jobs'],'','blue',$qUrl('job',$fUrg),$fType==='job',false);
        jobsStockRenderKpi('document','Quotations',$data['quotations'],'','amber',$qUrl('quotation',$fUrg),$fType==='quotation',false);
        jobsStockRenderKpi('document','BackJobs',$data['backjobs'],'','blue',$qUrl('backjob',$fUrg),$fType==='backjob',false);
        echo '</div></div><div><div class="jobs-v390-kgroup-label">Urgency</div><div class="jobs-v390-kpis">';
        jobsStockRenderKpi('warning','Overdue',$data['overdue'],'','red',$urgUrl('overdue'),$fUrg==='overdue',false);
        jobsStockRenderKpi('calendar','Due today',$data['today'],'','amber',$urgUrl('today'),$fUrg==='today',false);
        jobsStockRenderKpi('gear','In progress',$data['progress'],'','green',$urgUrl('progress'),$fUrg==='progress',false);
        echo '</div></div></div>';
    }

    echo '<section class="jobs-v390-panel jobs-v390-queue-panel">';
    jobsStockRenderQueueTable($data['rows'],$queueView);
    echo '</section>';
}

function jobsStockRenderMonitoringFilters($state, $BRANCHES, $JOB_STATUSES, $isQuotation, $mode, $isBackJob, $view) {
    $statusOptions = jobsSmartStatusOptions($JOB_STATUSES, $isQuotation);
    $type = $isQuotation ? 'quotation' : ($isBackJob ? 'backjob' : 'job');
    ?>
    <form method="GET" action="jobs_ticketing.php" class="jobs-smart-filter jobs-v390-filter" data-jobs-smart-filter autocomplete="off">
        <input type="hidden" name="workspace" value="monitoring">
        <input type="hidden" name="view" value="<?php echo h($view); ?>">
        <input type="hidden" name="mode" value="<?php echo h($mode); ?>">
        <input type="hidden" name="ticket_type" value="<?php echo h($type); ?>">
        <div class="jobs-smart-search" data-jobs-smart-search>
            <span class="jobs-smart-search-icon" aria-hidden="true">⌕</span>
            <input type="search" name="q" value="<?php echo h($state['q']); ?>" placeholder="Search job no., client name, reference..." aria-label="Search Jobs" data-jobs-search-input>
            <button type="button" class="jobs-smart-clear" data-jobs-search-clear aria-label="Clear search" <?php echo $state['q']===''?'hidden':''; ?>>×</button>
            <div class="jobs-smart-suggestions" data-jobs-suggestions hidden></div>
        </div>
        <select name="branch_filter" aria-label="All Branches" data-jobs-auto-filter><option value="">All Branches</option><?php foreach($BRANCHES as $b): ?><option value="<?php echo h($b); ?>" <?php echo $state['branch']===$b?'selected':''; ?>><?php echo h(jobsBranchLabel($b)); ?></option><?php endforeach; ?></select>
        <select name="status_filter" aria-label="All Statuses" data-jobs-auto-filter><option value="">All Statuses</option><?php foreach($statusOptions as $key=>$label): ?><option value="<?php echo h($key); ?>" <?php echo $state['status']===$key?'selected':''; ?>><?php echo h($label); ?></option><?php endforeach; ?></select>
        <input type="date" name="date_from" value="<?php echo h($state['date_from'] ?? ''); ?>" aria-label="Submitted From Date" title="Filter by ticket submitted date — From" data-jobs-auto-filter>
        <input type="date" name="date_to" value="<?php echo h($state['date_to'] ?? ''); ?>" aria-label="Submitted To Date" title="Filter by ticket submitted date — To" data-jobs-auto-filter>
    </form>
    <?php
}

function jobsStockRenderMonitoring($jobRows, $pageInfo, $state, $BRANCHES, $JOB_STATUSES, $isQuotation, $isBackJob, $mode, $view, $isBilling) {
    if ($isQuotation) {
        jobsStockRenderPageHeader("Quotations", "View and track Stock Control quotation requests from all branches.");
    } elseif ($isBackJob) {
        jobsStockRenderPageHeader("BackJobs", "View and track BackJob requests in the Stock Control workspace.");
    } else {
        jobsStockRenderPageHeader("OFJI Jobs Monitoring", "Only normal Jobs assigned to OFJI / Stock Control are shown here.");
        echo '<nav class="jobs-v390-tabs jobs-v390-monitor-tabs">';
        foreach (["all"=>"All OFJI Jobs","completed"=>"Completed","cancelled"=>"Cancelled"] as $key=>$label) {
            echo '<a class="' . ($view===$key?'active':'') . '" href="jobs_ticketing.php?workspace=monitoring&view=' . h($key) . '">' . h($label) . '</a>';
        }
        echo '</nav>';
    }
    echo '<section class="jobs-v390-panel jobs-v390-monitor-panel">';
    jobsStockRenderMonitoringFilters($state,$BRANCHES,$JOB_STATUSES,$isQuotation,$mode,$isBackJob,$view);
    renderJobsSmartMeta($pageInfo);
    renderJobsTable($jobRows,false,$isBackJob,$isQuotation,$isBilling,true);
    renderJobsSmartPagination($pageInfo);
    echo '</section>';
}

function jobsStockRenderCreateSubmit($isBranch, $branch, $BRANCHES, $JOB_CATEGORIES, $JOB_SOURCES, $OCAMPOS_ITEM_CATEGORIES, $GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS, $JOB_SERVICE_OPTIONS, $isBackJob, $isQuotation, $mode) {
    if ($mode === 'submit') {
        $title = $isQuotation ? 'Create Quotation' : ($isBackJob ? 'Submit BackJob' : 'Submit Job Ticket');
        jobsStockRenderPageHeader($title, 'Complete the required details. The existing ORDESK workflow and validations are preserved.');
        echo '<div class="jobs-v390-form-back"><a href="jobs_ticketing.php?workspace=create_submit">← Back to Create / Submit</a></div>';
        renderJobForm($isBranch,$branch,$BRANCHES,$JOB_CATEGORIES,$JOB_SOURCES,$OCAMPOS_ITEM_CATEGORIES,$GOLDSMITH_OPTIONS,$PAYMENT_STATUS_OPTIONS,$JOB_SERVICE_OPTIONS,$isBackJob,$isQuotation);
        return;
    }
    jobsStockRenderPageHeader("Create / Submit", "Choose what you want to create. Start a new request from here.");
    echo '<div class="jobs-v390-create-grid">';
    $cards = [
        ['document','Submit Job Ticket','Create a new job ticket for repair or service request.','job'],
        ['document','Create Quotation','Prepare a quotation for customer approval.','quotation'],
        ['return','Submit BackJob','Submit a back job for processing.','backjob'],
    ];
    foreach($cards as $c) echo '<a class="jobs-v390-create-card" href="jobs_ticketing.php?workspace=create_submit&mode=submit&ticket_type=' . h($c[3]) . '"><span class="jobs-v390-create-icon">' . jobsStockUiIcon($c[0]) . '</span><h2>' . h($c[1]) . '</h2><p>' . h($c[2]) . '</p><span class="jobs-v390-create-arrow">→</span></a>';
    echo '</div><div class="jobs-v390-info"><span>i</span><p>All requests will be saved under your workspace and can be tracked in Monitoring.</p></div>';
}

function renderJobsStockWorkspace($conn, $workspace, $queueView, $monitorView, $mode, $jobRows, $pageInfo, $state, $BRANCHES, $JOB_STATUSES, $isQuotation, $isBackJob, $isBilling, $isBranch, $branch, $JOB_CATEGORIES, $JOB_SOURCES, $OCAMPOS_ITEM_CATEGORIES, $GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS, $JOB_SERVICE_OPTIONS, $success, $error, $selectedJob = null) {
    echo '<div class="jobs-v390-shell">';
    if ($success) echo '<div class="message">' . h($success) . '</div>';
    if ($error) echo '<div class="error">' . h($error) . '</div>';
    if ($workspace === 'work_queue') jobsStockRenderWorkQueue($conn,$queueView,$selectedJob);
    elseif ($workspace === 'monitoring') jobsStockRenderMonitoring($jobRows,$pageInfo,$state,$BRANCHES,$JOB_STATUSES,$isQuotation,$isBackJob,$mode,$monitorView,$isBilling);
    elseif ($workspace === 'create_submit') jobsStockRenderCreateSubmit($isBranch,$branch,$BRANCHES,$JOB_CATEGORIES,$JOB_SOURCES,$OCAMPOS_ITEM_CATEGORIES,$GOLDSMITH_OPTIONS,$PAYMENT_STATUS_OPTIONS,$JOB_SERVICE_OPTIONS,$isBackJob,$isQuotation,$mode);
    else jobsStockRenderOverview($conn);
    echo '</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- ORDESK favicon and browser branding -->
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
    <link rel="manifest" href="assets/site.webmanifest?v=20260608">
    <meta name="theme-color" content="#075BCF">

<meta charset="UTF-8">
<title>Jobs Ticketing | ORDESK</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>
*{box-sizing:border-box;font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif!important;letter-spacing:normal!important}:root{--blue:#244a95;--muted:#667085;--line:#e1e8f7}body{margin:0;background:linear-gradient(135deg,#f8fbff 0%,#eef4ff 100%);color:#17233c}.main{margin-left:260px;padding:30px}.topbar{background:#fff;border:1px solid var(--line);border-radius:22px;padding:26px 28px;box-shadow:0 10px 30px rgba(0,0,0,.06);margin-bottom:18px;display:flex;justify-content:space-between;align-items:flex-start;gap:18px;flex-wrap:wrap}.topbar h1{margin:0;color:var(--blue);font-size:28px;font-weight:700}.topbar p{margin:9px 0 0;color:var(--muted);font-weight:600;line-height:1.45}.topbar-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:18px}.stat-card,.panel,.form-card{background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 8px 25px rgba(0,0,0,.06)}.stat-card{padding:18px;min-height:110px}.stat-card h3{margin:0 0 12px;color:#344054;font-size:13px;font-weight:700}.stat-card p{margin:0;color:var(--blue);font-size:26px;font-weight:800}.stat-card small{display:block;margin-top:8px;color:var(--muted);font-size:11px;font-weight:600}.tabs{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:18px}.tab{padding:12px 16px;border-radius:14px;text-decoration:none;border:1px solid #dce7fa;background:#fff;color:var(--blue);font-weight:800;box-shadow:0 5px 15px rgba(0,0,0,.04)}.tab.active{background:linear-gradient(135deg,#2e5dbd,#244a95);color:#fff;border-color:transparent}.panel{padding:24px;margin-bottom:18px}.panel h2{margin:0;color:var(--blue);font-size:22px;font-weight:700}.panel h3,.form-card h3{color:var(--blue);margin:0 0 12px}.panel-sub{margin:8px 0 18px;color:var(--muted);font-weight:600;font-size:13px;line-height:1.4}.message,.error{border-radius:16px;padding:14px 18px;margin-bottom:16px;font-weight:800;border:1px solid transparent}.message{background:#e8f8ed;color:#147a32;border-color:#bfe8ca}.error{background:#ffe5e5;color:#b00020;border-color:#ffcaca}.pill{display:inline-flex;align-items:center;justify-content:center;padding:7px 12px;border-radius:999px;font-size:12px;font-weight:800;border:1px solid transparent;line-height:1.15;white-space:nowrap;word-break:keep-all;overflow-wrap:normal;text-align:center;min-width:max-content;max-width:none}.blue{background:#edf3ff;color:#244a95;border-color:#dce7fa}.green{background:#e8f8ed;color:#147a32;border-color:#bfe8ca}.red{background:#ffe9e9;color:#9b1c1c;border-color:#ffd1d1}.gray{background:#eef1f6;color:#334155;border-color:#dbe3ef}label{display:block;color:#344054;font-size:12px;font-weight:800;margin:14px 0 7px}input,select,textarea{width:100%;border:1px solid #d5dce8;border-radius:12px;padding:12px 13px;outline:none;background:#fff;color:#111827}textarea{min-height:90px;resize:vertical}input:focus,select:focus,textarea:focus{border-color:#2e5dbd;box-shadow:0 0 0 3px rgba(46,93,189,.12)}.form-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.span-2{grid-column:span 2}.button-row,.actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:14px}.btn{border:none;border-radius:12px;padding:11px 15px;cursor:pointer;font-weight:800;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap;font-size:13px}.btn-primary{background:linear-gradient(135deg,#2e5dbd,#244a95);color:#fff}.btn-light{background:#eef3fb;color:#244a95}.table-wrap{overflow-x:auto;border:1px solid #edf2ff;border-radius:16px}table{width:100%;min-width:1220px;border-collapse:collapse}th{background:#edf3ff;color:var(--blue);text-align:left;padding:14px;font-size:12px;text-transform:uppercase;font-weight:800}td{padding:14px;border-bottom:1px solid #eef1f5;color:#334155;font-size:13px;font-weight:600;vertical-align:top}tr:nth-child(even) td{background:#fbfdff}
table th:nth-child(2),table td:nth-child(2){min-width:150px;width:150px;white-space:nowrap}
table td:nth-child(2){vertical-align:middle}
table td:nth-child(2) .pill{width:auto;max-width:none}
.panel-head>.pill{flex:0 0 auto;margin-left:auto}
@media(max-width:900px){table th:nth-child(2),table td:nth-child(2){min-width:150px;width:150px}.panel-head>.pill{margin-left:0}}
.jobs-list-wrap{overflow:auto}
.jobs-list-table{min-width:1580px;table-layout:auto}
.jobs-list-table th,.jobs-list-table td{vertical-align:top}
.jobs-list-table .col-job{min-width:310px;width:310px}
.jobs-list-table .col-status{min-width:140px}
.jobs-list-table .col-branch{min-width:100px}
.jobs-list-table .col-customer{min-width:180px}
.jobs-list-table .col-category{min-width:130px}
.jobs-list-table .col-qty{min-width:70px;text-align:center}
.jobs-list-table .col-services{min-width:240px}
.jobs-list-table .col-billing,.jobs-list-table .col-audit{min-width:120px}
.jobs-list-table .col-due,.jobs-list-table .col-updated{min-width:110px}
.jobs-list-table .col-action{min-width:120px}
.jobs-list-table td.col-qty{font-weight:800}
.job-id-cell,.customer-cell{display:flex;flex-direction:column;gap:4px}
.job-id-main{font-size:16px;font-weight:800;color:var(--blue);line-height:1.3;white-space:nowrap;word-break:normal;overflow-wrap:normal}
.job-id-meta{font-size:12px;color:#52607a;font-weight:700;line-height:1.35}
.cell-strong{font-weight:800;color:#22314f;line-height:1.35;word-break:break-word}
.cell-sub{font-size:12px;color:#667085;font-weight:700;line-height:1.35;word-break:break-word}
.qty-badge{display:inline-flex;align-items:center;justify-content:center;min-width:38px;padding:6px 10px;border-radius:999px;background:#edf3ff;color:#244a95;border:1px solid #dce7fa;font-weight:800}
.services-stack{display:flex;flex-wrap:wrap;gap:6px;align-items:flex-start}
.service-tag{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;background:#f5f8ff;border:1px solid #dce7fa;color:#244a95;font-size:12px;font-weight:800;line-height:1.2;white-space:normal;word-break:break-word;max-width:100%}
.muted-tag{background:#f8fafc;border-color:#e5e7eb;color:#64748b}
.status-pill-wrap{white-space:normal;word-break:break-word;line-height:1.2;text-align:center;max-width:150px;padding:8px 12px}
.date-cell{font-weight:700;color:#334155;line-height:1.4;white-space:normal;word-break:break-word}
.compact-actions{margin-top:0;justify-content:center}
.action-cell{white-space:nowrap}
.action-cell .btn{min-width:94px}
@media(max-width:1100px){.jobs-list-table{min-width:1500px}.service-tag{font-size:11px}}

.empty{text-align:center;padding:28px;color:var(--muted);font-weight:800}.panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:18px}.panel-head p{margin:6px 0 0;color:var(--muted);font-weight:700}.details-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:14px}.detail-box{border:1px solid #e1e8f7;border-radius:14px;background:#fbfdff;padding:14px}.detail-box label{margin:0 0 6px;color:#667085;text-transform:uppercase}.detail-box b{color:#0b2453}.note-box{border:1px solid #e1e8f7;border-radius:14px;background:#fbfdff;padding:14px;margin-top:12px}.note-box b{color:var(--blue)}.note-box p{color:#334155;font-weight:600;line-height:1.45;margin:8px 0 0}.goldsmith-route-card{border:1px solid #dbe6f8;background:#fbfdff;border-radius:14px;padding:13px 14px;margin-bottom:14px}.goldsmith-route-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px}.goldsmith-route-head b{color:#244a95}.goldsmith-route-head span{color:#667085;font-size:11px;font-weight:700}.goldsmith-route-strip{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.goldsmith-route-node{display:inline-flex;align-items:center;min-height:30px;padding:6px 9px;border-radius:9px;background:#edf4ff;border:1px solid #d5e3fb;color:#244a95;font-size:10px;font-weight:900;white-space:nowrap}.goldsmith-route-node.current{background:#eafbf0;border-color:#c8ecd6;color:#13723d}.goldsmith-route-arrow{color:#8091ad;font-weight:900}.goldsmith-transfer-list{display:grid;gap:8px;margin-top:11px}.goldsmith-transfer-row{border-top:1px solid #e6edf7;padding-top:9px}.goldsmith-transfer-row b{display:block;color:#0b2453;font-size:11px}.goldsmith-transfer-row span{display:block;color:#667085;font-size:10px;font-weight:700;line-height:1.4;margin-top:3px}.form-card{padding:18px;margin-top:16px}.action-form{display:grid;grid-template-columns:210px 180px 180px 160px 1fr auto;gap:12px;align-items:end}.release-only-form{grid-template-columns:260px 1fr auto}.billing-form,.audit-form{grid-template-columns:180px 160px 160px 160px 1fr auto}.checkline{display:flex!important;align-items:center;gap:8px;margin-top:34px}.checkline input{width:auto}.response-card{border:1px solid #e1e8f7;border-radius:14px;background:#fbfdff;padding:14px;margin-top:10px}.response-card small{display:block;color:#667085;font-weight:700;margin-top:4px}.response-card p{color:#334155;line-height:1.45;font-weight:600}.subheading{margin-top:18px!important}.report-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px}
.job-quick-strip{
display:grid;
grid-template-columns:repeat(6,1fr);
gap:10px;
margin:0 0 14px;
}
.job-quick-strip div{
background:#f8fbff;
border:1px solid #e1e8f7;
border-radius:14px;
padding:12px 14px;
min-height:66px;
}
.job-quick-strip label{
margin:0 0 6px;
font-size:11px;
font-weight:900;
color:#667085;
text-transform:uppercase;
}
.job-quick-strip b{
display:block;
font-size:14px;
color:#0b2453;
line-height:1.25;
word-break:break-word;
}
.job-section{
background:#fff;
border:1px solid #e1e8f7;
border-radius:18px;
margin:12px 0;
box-shadow:0 8px 20px rgba(15,35,80,.04);
overflow:hidden;
}
.job-section summary{
list-style:none;
cursor:pointer;
padding:15px 18px;
display:flex;
align-items:center;
justify-content:space-between;
gap:14px;
background:#f8fbff;
color:#244a95;
font-weight:900;
}
.job-section summary::-webkit-details-marker{display:none}
.job-section summary span{
font-size:16px;
}
.job-section summary small{
color:#667085;
font-size:12px;
font-weight:800;
text-align:right;
}
.job-section summary::after{
content:"⌄";
width:28px;
height:28px;
border-radius:999px;
background:#edf3ff;
color:#244a95;
display:inline-flex;
align-items:center;
justify-content:center;
font-weight:900;
flex:0 0 28px;
}
.job-section[open] summary::after{
content:"⌃";
}
.job-section > .details-grid,
.job-section > .note-box,
.job-section > .form-card,
.job-section > .response-card{
margin-left:16px;
margin-right:16px;
}
.job-section > .details-grid:first-of-type{
margin-top:14px;
}
.job-section > .note-box:last-child,
.job-section > .form-card:last-child,
.job-section > .response-card:last-child{
margin-bottom:16px;
}
.job-action-section summary{
background:#eef5ff;
}
.job-action-section .panel-sub{
margin:8px 16px 12px;
}
.job-history-section .response-card{
margin-left:16px;
margin-right:16px;
}
.detail-box{min-height:72px}
.note-box{padding:12px 14px}
.note-box p{margin-top:6px}
.smart-action-card{
margin:16px;
padding:16px;
border:1px solid #dbe7ff;
border-radius:18px;
background:linear-gradient(180deg,#ffffff 0%,#f8fbff 100%);
box-shadow:0 8px 18px rgba(15,35,80,.04);
display:grid;
grid-template-columns:300px 1fr;
gap:18px;
align-items:start;
}
.smart-action-card.final-action{
border-color:#cfe4d6;
background:linear-gradient(180deg,#ffffff 0%,#f7fff9 100%);
}
.smart-action-copy{
background:#eef5ff;
border:1px solid #dbe7ff;
border-radius:16px;
padding:14px;
min-height:100%;
}
.smart-action-copy h3{
margin:6px 0 8px!important;
color:#123c80!important;
font-size:18px!important;
}
.smart-action-copy p{
margin:0;
color:#667085;
font-size:13px;
font-weight:700;
line-height:1.45;
}
.smart-step{
display:inline-flex;
align-items:center;
gap:6px;
background:#244a95;
color:#fff;
border-radius:999px;
padding:7px 10px;
font-size:11px;
font-weight:900;
letter-spacing:.02em;
}
.smart-action-form{
margin:0;
}
.smart-action-form.one-button{
display:flex;
align-items:center;
justify-content:flex-end;
min-height:92px;
}
.smart-grid-form{
display:grid;
grid-template-columns:repeat(2,minmax(0,1fr));
gap:12px;
align-items:end;
}
.smart-inline-form{
display:grid;
grid-template-columns:repeat(3,minmax(0,1fr)) auto;
gap:12px;
align-items:end;
}
.smart-action-form label{
margin-top:0;
}
.smart-form-wide{
grid-column:1 / -1;
}
.smart-submit{
grid-column:1 / -1;
justify-self:start;
}
.smart-empty-card{
margin:16px;
padding:15px 16px;
border:1px solid #dbe7ff;
border-radius:16px;
background:#f8fbff;
color:#334155;
}
.smart-empty-card b{
display:block;
color:#244a95;
font-size:15px;
margin-bottom:6px;
}
.smart-empty-card p{
margin:0;
font-size:13px;
font-weight:700;
color:#667085;
line-height:1.45;
}
.smart-empty-card.done{
border-color:#bfe8ca;
background:#f7fff9;
}



/* PATCH 197: compact zero-typing Branch release drawer */
.release-review-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;align-self:stretch}
.release-review-grid div,.release-drawer-details div{border:1px solid #e1e8f7;border-radius:12px;background:#fff;padding:11px 12px;min-width:0}
.release-review-grid span,.release-drawer-details span{display:block;color:#667085;font-size:11px;font-weight:900;text-transform:uppercase;margin-bottom:5px}
.release-review-grid b,.release-drawer-details b{display:block;color:#0b2453;font-size:13px;line-height:1.35;overflow-wrap:anywhere}
.release-confirm-form{grid-column:1/-1;display:flex;justify-content:flex-end}
.job-release-overlay{position:fixed;inset:0;background:rgba(8,25,58,.42);z-index:998}
.job-release-overlay[hidden]{display:none}
.job-release-drawer{position:fixed;top:0;right:0;width:min(440px,100%);height:100%;background:#fff;z-index:999;box-shadow:-18px 0 44px rgba(8,25,58,.18);padding:22px;transform:translateX(102%);transition:transform .22s ease;overflow:auto;display:flex;flex-direction:column;gap:16px}
.job-release-drawer.open{transform:translateX(0)}
.release-drawer-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;border-bottom:1px solid #e1e8f7;padding-bottom:14px}
.release-drawer-head h2{margin:9px 0 0;color:#123c80;font-size:22px}
.release-drawer-close{border:0;background:#eef3fb;color:#244a95;width:38px;height:38px;border-radius:12px;font-size:25px;line-height:1;cursor:pointer}
.release-drawer-note{margin:0;color:#667085;font-size:13px;font-weight:700;line-height:1.5}
.release-drawer-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.release-ready-callout{border:1px solid #bfe8ca;background:#f0fff4;border-radius:14px;padding:13px 14px;color:#116b31;display:flex;flex-direction:column;gap:4px}
.release-ready-callout span{font-size:12px;font-weight:700}
.release-drawer-form{margin-top:auto;display:grid;grid-template-columns:1fr 1fr;gap:10px;border-top:1px solid #e1e8f7;padding-top:16px}
.qtn-client-actions{display:flex!important;gap:10px;justify-content:flex-end;flex-wrap:wrap}
body.release-drawer-open{overflow:hidden}
@media(max-width:760px){.release-review-grid,.release-drawer-details{grid-template-columns:1fr}.job-release-drawer{top:auto;bottom:0;height:auto;max-height:88%;width:100%;border-radius:20px 20px 0 0;transform:translateY(102%)}.job-release-drawer.open{transform:translateY(0)}.release-drawer-form{position:sticky;bottom:-22px;background:#fff;padding-bottom:22px}.jobs-list-table{min-width:980px}}

.orange{background:#fff4e6;color:#9a4d00;border-color:#ffd7a8}
.workspace-switch{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 14px}
.workspace-pill{display:inline-flex;align-items:center;gap:6px;text-decoration:none;border:1px solid #dce7fa;background:#fff;color:#244a95;border-radius:999px;padding:10px 14px;font-size:13px;font-weight:900;box-shadow:0 5px 14px rgba(15,35,80,.04)}
.workspace-pill.active{background:linear-gradient(135deg,#2e5dbd,#244a95);color:#fff;border-color:transparent}
.quotation-form-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap}
.quotation-note{display:none;margin:12px 0 18px;border:1px solid #ffd7a8;background:#fffaf2;color:#7a3d00;border-radius:16px;padding:13px 15px;font-size:13px;font-weight:800;line-height:1.4}
.quotation-note b{display:block;color:#9a4d00;margin-bottom:3px}
/* PATCH 161: legacy main category field guard; category now belongs only per service row. */
.jobs-form-panel form .form-grid > div.legacy-main-category-field{display:none!important}
.jobs-form-panel.is-quotation [data-hide-for-quotation]{display:none!important}
.jobs-form-panel.is-quotation [data-quotation-note]{display:block}
.jobs-form-panel.is-quotation [data-normal-submit-row]{display:none!important}
.jobs-form-panel:not(.is-quotation) [data-quotation-submit-row]{display:none!important}

.backjob-charge-wide{grid-column:span 2}
.backjob-charge-choices{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.backjob-charge-choice{margin:0;cursor:pointer}
.backjob-charge-choice input{position:absolute;opacity:0;pointer-events:none}
.backjob-charge-choice span{display:flex;flex-direction:column;gap:4px;min-height:72px;padding:14px;border:1px solid #d5dce8;border-radius:14px;background:#fff;transition:.18s ease}
.backjob-charge-choice b{font-size:14px;color:#244a95}
.backjob-charge-choice small{font-size:11px;color:#667085;line-height:1.35}
.backjob-charge-choice input:checked + span{border-color:#2e5dbd;background:#edf3ff;box-shadow:0 0 0 3px rgba(46,93,189,.10)}
.auto-status-pill{display:flex;align-items:center;min-height:42px;padding:10px 13px;border-radius:12px;background:#f4f7fc;border:1px solid #dce7fa;color:#244a95;font-size:13px;font-weight:900}
[data-backjob-no-charge][hidden],[data-backjob-no-charge-note][hidden],[data-backjob-payment-proof][hidden]{display:none!important}
.quotation-actions{align-items:center;background:#fffaf2;border:1px dashed #ffd7a8;border-radius:16px;padding:12px}
.quotation-validation-note{margin:10px 0 0;border:1px solid #ffd1d1;background:#fff7f7;color:#9b1c1c;border-radius:12px;padding:10px 12px;font-size:13px;font-weight:800;line-height:1.4}
.qtn-action-card{border-color:#ffd7a8;background:linear-gradient(180deg,#ffffff 0%,#fffaf2 100%)}
.qtn-action-card .smart-action-copy{background:#fff4e6;border-color:#ffd7a8}
.billing-summary-strip{display:grid;grid-template-columns:repeat(5,minmax(150px,1fr));gap:12px;margin:0 0 14px}
.billing-mini-card{background:linear-gradient(180deg,#fff 0%,#f8fbff 100%);border:1px solid #e1e8f7;border-radius:16px;padding:14px;box-shadow:0 6px 18px rgba(15,35,80,.04)}
.billing-mini-card span{display:block;color:#667085;font-size:11px;font-weight:800;text-transform:uppercase;margin-bottom:7px}
.billing-mini-card b{color:#0b2453;font-size:15px;font-weight:900}
.billing-focus-card{border-color:#bfe8ca;background:linear-gradient(180deg,#fff 0%,#f3fff6 100%)}
.billing-workflow-strip{display:grid;grid-template-columns:repeat(3,minmax(0,1fr)) auto;gap:10px;align-items:center;margin:0 0 18px;padding:12px;border:1px solid #dbe7ff;border-radius:18px;background:#fff;box-shadow:0 8px 20px rgba(15,35,80,.04)}
.billing-workflow-strip div{padding:10px 12px;border-radius:13px;background:#f8fbff;border:1px solid #e1e8f7}
.billing-workflow-strip b{display:block;color:#244a95;font-size:12px;margin-bottom:4px}
.billing-workflow-strip span{display:block;color:#667085;font-size:11px;font-weight:700;line-height:1.35}
.billing-full-paid-alert{border-color:#bfe8ca;background:linear-gradient(180deg,#fff 0%,#f3fff6 100%)}
.billing-review-card{grid-template-columns:minmax(220px,.75fr) minmax(360px,1.25fr);border-color:#bfe8ca;background:linear-gradient(180deg,#fff 0%,#f7fff9 100%)}
.billing-review-copy{background:#f0fff4;border-color:#bfe8ca}
.billing-check-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}
.billing-check-summary div{border:1px solid #e1e8f7;border-radius:12px;background:#fff;padding:10px 11px;min-width:0}
.billing-check-summary span{display:block;color:#667085;font-size:10px;font-weight:900;text-transform:uppercase;margin-bottom:4px}
.billing-check-summary b{display:block;color:#0b2453;font-size:13px;overflow-wrap:anywhere}
.billing-decision-form{grid-column:1/-1;display:grid;grid-template-columns:1fr auto;gap:10px;align-items:end;border-top:1px solid #dbe7ff;padding-top:12px}
.billing-decision-form label{margin:0 0 7px}
.billing-decision-form .button-row{margin:0}
.btn-decline{background:#fff;color:#b42318;border:1px solid #f0b7b7}
.btn-decline:hover{background:#fff5f5;border-color:#dc6b6b}
.decision-choice-error{display:block;margin-top:7px;color:#b42318;font-size:12px;font-weight:900}
.dual-status-line{display:flex;gap:7px;flex-wrap:wrap;margin-top:12px}
.dual-status-line span{display:inline-flex;padding:6px 9px;border-radius:999px;background:#fff;border:1px solid #bfe8ca;color:#147a32;font-size:11px;font-weight:900}
.payment-fix-card{border-color:#ffd1d1;background:linear-gradient(180deg,#fff 0%,#fff8f8 100%)}
.payment-fix-alert{border-color:#ffd1d1;background:linear-gradient(180deg,#fff 0%,#fff8f8 100%)}
/* PATCH V2 319: make every visible Fix Payment control a real, full-area link above incidental layers. */
.payment-fix-link{position:relative;z-index:4;pointer-events:auto!important;cursor:pointer;touch-action:manipulation;isolation:isolate}
.payment-fix-link:hover{filter:brightness(1.04);transform:translateY(-1px)}
.payment-fix-link:focus-visible{outline:3px solid rgba(36,74,149,.22);outline-offset:3px}
.payment-correction-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:12px}
.payment-correction-summary>div{min-width:0;border:1px solid #e4eaf4;border-radius:11px;background:#fff;padding:9px 10px}
.payment-correction-summary span{display:block;color:#667085;font-size:9px;text-transform:uppercase;letter-spacing:.04em;font-weight:900;margin-bottom:4px}
.payment-correction-summary b{display:block;color:#123c80;font-size:12px;overflow-wrap:anywhere}
.payment-correction-focus{animation:paymentCorrectionPulse 1.25s ease 1}
@keyframes paymentCorrectionPulse{0%,100%{box-shadow:0 8px 22px rgba(15,35,80,.06)}45%{box-shadow:0 0 0 5px rgba(220,38,38,.10),0 12px 30px rgba(15,35,80,.12)}}
@media(max-width:760px){.payment-correction-summary{grid-template-columns:1fr}.payment-fix-link{width:100%;min-height:44px}}
.payment-fix-card .smart-action-copy{background:#fff3f3;border-color:#ffd1d1}
@media(max-width:900px){.billing-workflow-strip{grid-template-columns:1fr}.billing-review-card{grid-template-columns:1fr}.billing-check-summary{grid-template-columns:repeat(2,minmax(0,1fr))}.billing-decision-form{grid-template-columns:1fr}}
.billing-payment-form{border-color:#dce7fa;background:linear-gradient(180deg,#ffffff 0%,#f8fbff 100%)}
.qtn-link-note{color:#9a4d00!important}
.qtn-trace-box{border-color:#ffd7a8;background:#fffaf2}
.payment-help-strip{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:0 0 16px}
.payment-help-strip div{border:1px solid #dbe7ff;background:#f8fbff;border-radius:16px;padding:13px 14px}
.payment-help-strip b{display:block;color:#244a95;font-size:13px;margin-bottom:5px}
.payment-help-strip span{display:block;color:#667085;font-size:12px;font-weight:800;line-height:1.35}
.payment-update-wrap{overflow:auto}
.payment-update-table{min-width:1180px;table-layout:auto}
.payment-update-table th,.payment-update-table td{vertical-align:top}
.money-strong{color:#0b2453;font-size:16px;white-space:nowrap}
.payment-detail-stack{display:flex;flex-direction:column;gap:5px;color:#334155;font-size:12px;font-weight:800;line-height:1.35}
.payment-history-box{border:1px solid #dbe7ff;background:#f8fbff;border-radius:16px;padding:14px;margin:12px 16px}
.payment-history-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}
.payment-history-head b{color:#244a95;font-size:15px}
.payment-history-list{display:grid;gap:10px}
.payment-history-item{display:grid;grid-template-columns:1fr 220px;gap:12px;background:#fff;border:1px solid #e1e8f7;border-radius:14px;padding:12px}
.payment-history-item strong{display:block;color:#0b2453;font-size:16px;margin-bottom:4px}
.payment-history-item small{display:block;color:#667085;font-size:12px;font-weight:800;line-height:1.35;margin-top:2px}
.payment-history-item p{margin:7px 0 0;color:#334155;font-size:12px;font-weight:700;line-height:1.4}
.payment-history-status{display:flex;flex-direction:column;gap:5px;align-items:flex-start}
.payment-history-empty{margin:0;color:#667085;font-weight:800;font-size:13px}
.mini-link{display:inline-flex;margin-top:7px;color:#244a95;font-weight:900;font-size:12px;text-decoration:none}
.branch-payment-alert{display:flex;align-items:center;justify-content:space-between;gap:16px;border:1px solid #ffd7a8;background:linear-gradient(180deg,#ffffff 0%,#fffaf2 100%);border-radius:18px;padding:16px 18px;margin:0 0 18px;box-shadow:0 8px 20px rgba(15,35,80,.05)}
.branch-payment-alert h3{margin:8px 0 5px;color:#123c80;font-size:18px}
.branch-payment-alert p{margin:0;color:#667085;font-size:13px;font-weight:800;line-height:1.45}
.branch-payment-alert .btn{white-space:nowrap}
.branch-receive-alert{border-color:#bbf7d0;background:linear-gradient(180deg,#ffffff 0%,#f0fdf4 100%)}
.branch-receive-card{border-color:#bbf7d0;background:linear-gradient(135deg,#f0fdf4,#ffffff)}
.branch-receive-card .smart-step{background:#dcfce7;color:#166534}
.branch-payment-card{border-color:#ffd7a8;background:linear-gradient(180deg,#ffffff 0%,#fffaf2 100%)}
.branch-payment-card .smart-action-copy{background:#fff4e6;border-color:#ffd7a8}
.branch-payment-card:target{box-shadow:0 0 0 4px rgba(255, 183, 77, .24), 0 14px 30px rgba(15,35,80,.08)}
.partial-payment-copy h3{font-size:24px!important;margin-bottom:10px!important}
.partial-payment-summary{display:flex;gap:8px;flex-wrap:wrap}.partial-payment-summary span{background:#fff;border:1px solid #ffd7a8;border-radius:999px;padding:7px 10px;color:#7a3d00;font-size:12px;font-weight:900}
.partial-payment-form{align-content:start}.receipt-upload-field small{display:block;margin-top:6px;color:#667085;font-size:12px;font-weight:800}.payment-return-note{margin-top:12px;border:1px solid #fecaca;background:#fff7f7;border-radius:12px;padding:10px 11px;color:#991b1b}.payment-return-note b,.payment-return-note span{display:block}.payment-return-note span{margin-top:3px;font-size:12px;font-weight:800;line-height:1.35}
.pending-payment-card{border-color:#ffd7a8;background:#fffaf2}
.payment-confirm-card{border-color:#ffd7a8;background:linear-gradient(180deg,#ffffff 0%,#fffaf2 100%)}
.payment-confirm-card .smart-action-copy{background:#fff4e6;border-color:#ffd7a8}
.payment-confirm-list{display:grid;gap:12px}
.payment-confirm-item{border:1px solid #e1e8f7;border-radius:16px;background:#fff;padding:14px;margin:0}
.payment-confirm-summary{display:grid;gap:5px;margin-bottom:12px;color:#334155;font-size:13px;font-weight:800}
.payment-confirm-summary strong{color:#0b2453;font-size:20px}
.payment-confirm-summary small{color:#667085;font-weight:800}
.payment-confirm-actions{justify-content:flex-start;margin-top:12px}
@media(max-width:900px){.payment-help-strip,.payment-history-item{grid-template-columns:1fr}.payment-history-status{align-items:flex-start}.branch-payment-alert{align-items:flex-start;flex-direction:column}.branch-payment-alert .btn{width:100%;justify-content:center}}

/* Patch 90: remove browser saved-input/autofill highlight on Jobs forms. */
input:-webkit-autofill,
input:-webkit-autofill:hover,
input:-webkit-autofill:focus,
select:-webkit-autofill,
select:-webkit-autofill:hover,
select:-webkit-autofill:focus,
textarea:-webkit-autofill,
textarea:-webkit-autofill:hover,
textarea:-webkit-autofill:focus {
    -webkit-box-shadow: 0 0 0 1000px #ffffff inset !important;
    box-shadow: 0 0 0 1000px #ffffff inset !important;
    -webkit-text-fill-color: #111827 !important;
    caret-color: #111827 !important;
    transition: background-color 9999s ease-out 0s !important;
}
input[readonly]:-webkit-autofill,
input[readonly]:-webkit-autofill:hover,
input[readonly]:-webkit-autofill:focus {
    -webkit-box-shadow: 0 0 0 1000px #ffffff inset !important;
    box-shadow: 0 0 0 1000px #ffffff inset !important;
}



.job-service-builder {
    border: 1px solid #dce7fa;
    border-radius: 14px;
    background: #fbfdff;
    padding: 12px;
    min-width: 0;
    max-width: 100%;
}
.job-services-field {
    grid-column: 1 / -1;
    min-width: 0;
}
.job-service-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 10px;
}
.job-service-head strong {
    color: #244a95;
    font-size: 13px;
}
.job-service-rows {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr));
    gap: 12px;
    align-items: start;
}
.job-service-row {
    border: 1px solid #dfe8f6;
    border-radius: 14px;
    background: #fff;
    padding: 12px;
    min-width: 0;
    max-width: 100%;
    box-shadow: 0 4px 14px rgba(36,74,149,.05);
}
.job-service-item-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 10px;
}
.job-service-row label {
    margin: 0;
    color: #244a95;
    font-size: 12px;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: .03em;
}
.job-service-item-count {
    color: #667085;
    font-size: 11px;
    font-weight: 800;
}
.job-service-category {
    width: 100%;
    min-width: 0;
    max-width: 100%;
    margin-bottom: 9px;
}
.job-service-list {
    display: grid;
    gap: 8px;
}
.job-service-entry {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 7px;
    align-items: center;
    min-width: 0;
}
.job-service-entry select {
    width: 100%;
    min-width: 0;
    max-width: 100%;
    text-overflow: ellipsis;
}
.job-service-remove {
    width: 38px;
    height: 38px;
    border: 1px solid #f0c9c9;
    border-radius: 10px;
    background: #fff7f7;
    color: #b42318;
    font-size: 18px;
    font-weight: 900;
    cursor: pointer;
}
.job-service-remove:disabled {
    opacity: .35;
    cursor: not-allowed;
}
.job-service-add {
    width: 100%;
    margin-top: 9px;
    min-height: 38px;
    border: 1px dashed #9db4dc;
    border-radius: 10px;
    background: #f7faff;
    color: #244a95;
    font-size: 12px;
    font-weight: 900;
    cursor: pointer;
}
.job-service-add:hover { background: #eef5ff; }
@media(max-width:900px){.job-service-rows{grid-template-columns:1fr}}
.job-service-builder small {
    display: block;
    margin-top: 10px;
    color: #667085;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.45;
}

.field-helper {
    color: #64748b;
    font-size: 12px;
    font-weight: 800;
    margin-left: 4px;
}


/* PATCH 201: branch-friendly Jobs navigation and compact seven-column list. */
.branch-view-bar{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;background:#fff;border:1px solid #e1e8f7;border-radius:18px;padding:10px 12px;margin-bottom:18px;box-shadow:0 8px 20px rgba(15,35,80,.05)}
.branch-friendly-tabs{display:flex;gap:6px;flex-wrap:wrap}
.branch-friendly-tab{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:10px 15px;border-radius:12px;text-decoration:none;color:#244a95;font-size:13px;font-weight:900;border:1px solid transparent}
.branch-friendly-tab:hover{background:#f1f5ff}
.branch-friendly-tab.active{background:linear-gradient(135deg,#2e5dbd,#244a95);color:#fff;box-shadow:0 8px 18px rgba(36,74,149,.18)}
.branch-view-actions{display:flex;gap:8px;flex-wrap:wrap}
.branch-jobs-table{min-width:980px;table-layout:auto}
.branch-jobs-table th,.branch-jobs-table td{vertical-align:middle}
.branch-jobs-table th:first-child{min-width:250px}.branch-jobs-table th:nth-child(2){min-width:180px}.branch-jobs-table th:nth-child(4){min-width:150px}.branch-jobs-table th:nth-child(5){min-width:180px}.branch-jobs-table th:last-child{min-width:120px}
@media(max-width:760px){
  .branch-view-bar,.branch-view-actions{align-items:stretch}.branch-view-actions{width:100%}.branch-view-actions .btn{flex:1}
  .branch-friendly-tabs{display:grid;grid-template-columns:repeat(3,1fr);width:100%;gap:5px}.branch-friendly-tab{padding:9px 7px;font-size:12px;text-align:center}
  .branch-jobs-wrap{border:0;overflow:visible}.branch-jobs-table{min-width:0}.branch-jobs-table thead{display:none}.branch-jobs-table,.branch-jobs-table tbody,.branch-jobs-table tr,.branch-jobs-table td{display:block;width:100%}
  .branch-jobs-table tr{background:#fff;border:1px solid #e1e8f7;border-radius:16px;padding:14px;margin-bottom:12px;box-shadow:0 7px 18px rgba(15,35,80,.05)}
  .branch-jobs-table tr:nth-child(even) td,.branch-jobs-table td{background:transparent;border:0;padding:7px 0;display:grid;grid-template-columns:110px minmax(0,1fr);gap:10px;align-items:center}
  .branch-jobs-table td::before{content:attr(data-label);font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:#667085;font-weight:900}
  .branch-jobs-table td.action-cell{display:block;padding-top:12px}.branch-jobs-table td.action-cell::before{display:none}.branch-jobs-table td.action-cell .btn{width:100%}
}

@media(max-width:1300px){.cards,.form-grid,.details-grid,.report-grid,.billing-summary-strip{grid-template-columns:repeat(2,1fr)}.action-form,.release-only-form,.billing-form,.audit-form{grid-template-columns:1fr}.span-2{grid-column:span 1}}@media(max-width:760px){.main{margin-left:0;padding:18px}.cards,.form-grid,.details-grid,.report-grid,.billing-summary-strip,.backjob-charge-choices{grid-template-columns:1fr}.backjob-charge-wide{grid-column:span 1}.topbar h1{font-size:27px}}

@media(max-width:1300px){
.smart-action-card{grid-template-columns:1fr}
.smart-inline-form{grid-template-columns:1fr}
.smart-grid-form{grid-template-columns:repeat(2,minmax(0,1fr))}
.smart-action-form.one-button{justify-content:flex-start;min-height:auto}
}
@media(max-width:760px){
.smart-grid-form{grid-template-columns:1fr}
.smart-action-card,.smart-empty-card{margin-left:12px;margin-right:12px}
.smart-submit{width:100%;justify-self:stretch}
}
.required-mark{color:#dc2626;font-weight:800;margin-left:2px}

.btn-danger{background:#b42318;color:#fff}.btn-danger:hover{background:#912018}.btn-danger-outline{background:#fff;color:#b42318;border:1px solid #f0b7b2}.btn-danger-outline:hover{background:#fff5f4;border-color:#df8f88}
.qtn-primary-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:2px}
.qtn-primary-actions .btn{min-width:122px}
.qtn-visible-cancel-action{margin:14px 16px 16px;padding:13px 14px;border:1px solid #f1d0cd;border-radius:14px;background:#fffafa;display:flex;align-items:center;justify-content:space-between;gap:14px}
.qtn-visible-cancel-action>div{display:grid;gap:3px}.qtn-visible-cancel-action b{color:#7a271a;font-size:13px}.qtn-visible-cancel-action small{color:#667085;font-weight:700}
.qtn-cancel-modal[hidden]{display:none!important}.qtn-cancel-modal{position:fixed;inset:0;z-index:120000;display:flex;align-items:center;justify-content:center;padding:18px}
.qtn-cancel-backdrop{position:absolute;inset:0;border:0;background:rgba(15,23,42,.48);cursor:default}
.qtn-cancel-dialog{position:relative;z-index:1;width:min(520px,100%);background:#fff;border:1px solid #f0d5d2;border-radius:20px;box-shadow:0 24px 70px rgba(15,23,42,.24);padding:22px}
.qtn-cancel-x{position:absolute;right:14px;top:12px;width:36px;height:36px;border:0;border-radius:10px;background:#f8fafc;color:#667085;font-size:24px;line-height:1;cursor:pointer}
.qtn-cancel-copy{display:grid;gap:6px;padding-right:38px;margin-bottom:16px}.qtn-cancel-copy h3{margin:0;color:#7a271a;font-size:20px}.qtn-cancel-copy p{margin:0;color:#667085;font-size:13px;line-height:1.5;font-weight:650}.smart-step.danger{background:#fff0ee;color:#b42318;border-color:#f7c8c3;width:max-content}
.qtn-cancel-form{display:grid;grid-template-columns:1fr;gap:12px}.qtn-cancel-form>div{display:grid;gap:6px}.qtn-cancel-form label{margin:0}.qtn-cancel-buttons{display:flex!important;grid-template-columns:none!important;justify-content:flex-end;gap:9px!important;margin-top:4px}
.qtn-cancelled-card{border-color:#fecaca;background:#fff7f7}.qtn-cancelled-card small{display:block;margin-top:6px;color:#64748b}.qtn-restore-form{margin-top:12px}
body.qtn-cancel-open{overflow:hidden}
@media(max-width:760px){.qtn-primary-actions{display:grid;grid-template-columns:1fr;width:100%}.qtn-primary-actions .btn,.qtn-visible-cancel-action .btn{width:100%}.qtn-visible-cancel-action{align-items:stretch;flex-direction:column}.qtn-cancel-dialog{padding:18px 16px}.qtn-cancel-buttons{display:grid!important;grid-template-columns:1fr 1fr!important}.qtn-cancel-buttons .btn{width:100%}}



/* PATCH 249: Billing Action Center — same ORDESK skin, fewer clicks, no desktop side-scroll. */
.billing-stat-link{display:block;text-decoration:none;color:inherit;transition:transform .15s ease,box-shadow .15s ease,border-color .15s ease}
.billing-stat-link:hover{transform:translateY(-1px);box-shadow:0 12px 28px rgba(36,74,149,.10);border-color:#cbdaf6}
.second-payment-focus-card{border-color:#ffd7a8;background:linear-gradient(180deg,#fff 0%,#fffaf2 100%)}
.billing-view-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 18px}
.billing-view-tab{display:inline-flex;align-items:center;justify-content:center;padding:10px 15px;border:1px solid #dce7fa;border-radius:12px;background:#fff;color:#244a95;text-decoration:none;font-size:13px;font-weight:900;box-shadow:0 5px 15px rgba(15,35,80,.04)}
.billing-view-tab.active{color:#fff;background:linear-gradient(135deg,#2e5dbd,#244a95);border-color:transparent}
.billing-filter-note{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 14px;margin:-4px 0 14px;border:1px solid #dbe7ff;border-radius:14px;background:#f8fbff;color:#52607a;font-size:12px;font-weight:800}
.billing-filter-note a{color:#244a95;text-decoration:none;font-weight:900}
.billing-action-center{display:grid;grid-template-columns:minmax(330px,.82fr) minmax(0,1.55fr);gap:16px;align-items:start;margin-bottom:18px}
.billing-focus-pulse{animation:billingFocusPulse 1.15s ease-out}
@keyframes billingFocusPulse{0%{box-shadow:0 0 0 0 rgba(46,93,189,.22)}55%{box-shadow:0 0 0 7px rgba(46,93,189,.08)}100%{box-shadow:0 0 0 0 rgba(46,93,189,0)}}
.billing-queue-panel{padding:0;overflow:hidden;margin:0;min-width:0;position:sticky;top:16px}
.billing-queue-head{display:grid;gap:12px;padding:18px 18px 14px;border-bottom:1px solid #edf2ff}
.billing-queue-head h2{display:flex;align-items:center;gap:8px;font-size:20px}
.billing-queue-head p{margin:5px 0 0;color:#667085;font-size:12px;font-weight:700;line-height:1.35}
.billing-queue-count{display:inline-flex;align-items:center;justify-content:center;min-width:28px;height:28px;padding:0 8px;border-radius:999px;background:#edf3ff;color:#244a95;font-size:12px;font-weight:900}
.billing-queue-search{margin:0;padding:10px 12px;border-radius:11px;font-size:12px}
.billing-queue-list{max-height:calc(100vh - 325px);min-height:260px;overflow-y:auto;overscroll-behavior:contain}
.billing-queue-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:center;padding:14px 16px;border-bottom:1px solid #edf2ff;text-decoration:none;color:inherit;background:#fff;transition:background .14s ease,border-color .14s ease,box-shadow .14s ease}
.billing-queue-item:hover{background:#f8fbff}
.billing-queue-item.active{background:#f3f7ff;box-shadow:inset 4px 0 0 #2e5dbd}
.billing-queue-main{min-width:0;display:grid;gap:4px}
.billing-queue-main strong{color:#244a95;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.billing-queue-main span{color:#334155;font-size:12px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.billing-queue-main small{color:#667085;font-size:11px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.billing-queue-main b{color:#98a2b3}
.billing-queue-side{display:grid;justify-items:end;gap:5px;position:relative;padding-right:14px}
.billing-queue-side .pill{font-size:10px;padding:5px 8px}
.billing-queue-side small{font-size:10px;color:#667085;font-weight:800;max-width:110px;text-align:right}
.billing-queue-arrow{position:absolute;right:0;top:50%;transform:translateY(-50%);color:#244a95;font-size:24px;font-weight:400}
.billing-queue-empty,.billing-queue-no-match{padding:28px 18px;text-align:center;color:#667085;font-size:13px;font-weight:800}
.billing-detail-shell{min-width:0}
.billing-detail-shell>.panel{margin:0}
.billing-detail-panel{display:flex;flex-direction:column;min-width:0;padding:20px}
.billing-detail-panel>.billing-detail-head{order:0;margin-bottom:12px}
.billing-detail-panel>.billing-direct-note{order:1}
.billing-detail-panel>.job-quick-strip{order:2}
.billing-detail-panel>.billing-proof-card{order:3}
.billing-detail-panel>.job-action-section{order:4}
.billing-detail-panel>.billing-history-section{order:5}
.billing-detail-panel>.billing-secondary-section{order:6}
.billing-detail-panel>.job-history-section{order:7}
.billing-direct-note{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:9px 11px;margin-bottom:12px;border:1px solid #dbe7ff;border-radius:12px;background:#f8fbff;color:#667085;font-size:11px;font-weight:750}
.billing-direct-note b{color:#244a95}
.billing-detail-panel .job-quick-strip{grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:10px}
.billing-detail-panel .job-quick-strip div{min-height:58px;padding:10px 11px}
.billing-detail-panel .job-quick-strip label{font-size:9px;margin-bottom:4px}
.billing-detail-panel .job-quick-strip b{font-size:12px;white-space:normal;overflow-wrap:anywhere}
.billing-proof-card{display:grid;grid-template-columns:minmax(0,1fr) 150px;gap:12px;align-items:center;padding:12px;margin:0 0 10px;border:1px solid #dbe7ff;border-radius:14px;background:#fbfdff}
.billing-proof-copy{display:grid;gap:4px;min-width:0}
.billing-proof-copy span{font-size:10px;text-transform:uppercase;color:#667085;font-weight:900}
.billing-proof-copy b{font-size:12px;color:#0b2453;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.billing-proof-thumb{height:84px;border:1px solid #e1e8f7;border-radius:10px;overflow:hidden;background:#fff;display:block}
.billing-proof-thumb img{width:100%;height:100%;object-fit:contain;display:block}
.billing-detail-panel .job-section{margin:8px 0;box-shadow:none}
.billing-detail-panel .job-section summary{padding:12px 14px}
.billing-detail-panel .job-section summary span{font-size:14px}
.billing-detail-panel .job-section summary small{font-size:10px}
.billing-detail-panel .job-action-section{border-color:#cbdaf6;box-shadow:0 8px 22px rgba(36,74,149,.06)}
.billing-detail-panel .job-action-section>summary{background:#f3f7ff}
.billing-detail-panel .details-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.billing-detail-panel .detail-box{padding:10px}
.billing-detail-panel .smart-action-card{margin:10px 12px 14px;gap:10px;padding:12px}
.billing-detail-panel .smart-action-copy{padding:12px}
.billing-detail-panel .smart-action-copy h3{font-size:18px;margin:6px 0}
.billing-detail-panel .smart-action-copy p{font-size:12px;line-height:1.4}
.billing-detail-panel .billing-check-summary{gap:7px}
.billing-detail-panel .billing-check-summary div{padding:8px 9px}
.billing-detail-panel .billing-decision-form{gap:8px;padding-top:10px}
.billing-detail-panel .billing-decision-form .button-row{position:sticky;bottom:8px;z-index:5;padding:8px;margin:0;border:1px solid #dbe7ff;border-radius:12px;background:rgba(255,255,255,.96);box-shadow:0 8px 22px rgba(15,35,80,.10);backdrop-filter:blur(6px)}
.billing-detail-panel .billing-decision-form .button-row .btn{min-width:125px}
.billing-empty-detail{min-height:260px;display:grid;place-content:center;text-align:center}
.billing-empty-detail p{color:#667085;font-weight:700}
.billing-compact-wrap{overflow:visible}
.billing-compact-table{min-width:0!important;table-layout:fixed}
.billing-compact-table th,.billing-compact-table td{padding:12px 10px;vertical-align:middle;min-width:0!important;width:auto!important;white-space:normal!important}
.billing-compact-table th:nth-child(1){width:20%}.billing-compact-table th:nth-child(2){width:22%}.billing-compact-table th:nth-child(3){width:18%}.billing-compact-table th:nth-child(4){width:18%}.billing-compact-table th:nth-child(5){width:14%}.billing-compact-table th:nth-child(6){width:8%}
.billing-compact-table .pill{max-width:100%;white-space:nowrap}
.billing-compact-table .job-id-main{font-size:13px;white-space:normal;overflow-wrap:anywhere}
.billing-compact-table .job-id-meta,.billing-compact-table .cell-sub{font-size:10px}
@media(max-width:1180px){.billing-action-center{grid-template-columns:1fr}.billing-queue-panel{position:relative;top:auto}.billing-queue-list{max-height:390px}.billing-detail-panel .billing-decision-form .button-row{position:static}}
@media(max-width:760px){.billing-detail-panel{padding:14px}.billing-detail-panel .job-quick-strip,.billing-detail-panel .details-grid,.billing-check-summary{grid-template-columns:1fr}.billing-proof-card{grid-template-columns:1fr}.billing-proof-thumb{height:140px}.billing-compact-wrap{overflow:visible}.billing-compact-table{display:block}.billing-compact-table thead{display:none}.billing-compact-table tbody,.billing-compact-table tr,.billing-compact-table td{display:block;width:100%!important}.billing-compact-table tr{border:1px solid #e1e8f7;border-radius:14px;margin-bottom:10px;padding:10px;background:#fff}.billing-compact-table td{border:0;padding:6px 4px}.billing-compact-table td.action-cell .btn{width:100%}}


/* PATCH 250: Billing UI polish — clean hierarchy, compact status/payment cells, and stable action forms. */
.billing-compact-table th:nth-child(1){width:20%}
.billing-compact-table th:nth-child(2){width:21%}
.billing-compact-table th:nth-child(3){width:17%}
.billing-compact-table th:nth-child(4){width:19%}
.billing-compact-table th:nth-child(5){width:15%}
.billing-compact-table th:nth-child(6){width:8%}
.billing-compact-table td.billing-payment-cell,.billing-compact-table td.billing-status-cell,.billing-compact-table td.billing-updated-cell{vertical-align:middle}
.billing-payment-cell{display:table-cell}
.billing-payment-cell .pill,.billing-status-cell .pill{min-width:0;max-width:100%;white-space:nowrap}
.billing-payment-subtext{margin-top:5px;color:#667085;font-size:10px;line-height:1.25;white-space:nowrap}
.billing-status-pill{padding:7px 10px;font-size:11px}
.billing-date-main{font-size:12px;line-height:1.25;white-space:nowrap}
.billing-time-sub{margin-top:3px;font-size:10px;white-space:nowrap;color:#667085}
.decision-choice-error[hidden]{display:none!important}
.billing-detail-panel .payment-confirm-card{grid-template-columns:minmax(220px,.72fr) minmax(0,1.28fr);align-items:stretch}
.payment-confirm-list{align-content:start}
.payment-confirm-item.billing-decision-form{display:grid;grid-template-columns:1fr;gap:9px;padding:14px;border-color:#dbe7ff;background:#fff;align-items:stretch}
.payment-confirm-item.billing-decision-form .payment-confirm-summary{margin:0;padding:0 0 10px;border-bottom:1px solid #edf2ff}
.payment-confirm-item.billing-decision-form .billing-remarks-field{display:grid;gap:6px;min-width:0}
.payment-confirm-item.billing-decision-form .billing-remarks-field label{margin:0;color:#344054;font-size:11px}
.payment-confirm-item.billing-decision-form .billing-remarks-field input{margin:0;min-height:42px}
.billing-detail-panel .payment-confirm-item.billing-decision-form .button-row{position:static;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px;padding:0;margin:2px 0 0;border:0;border-radius:0;background:transparent;box-shadow:none;backdrop-filter:none}
.billing-detail-panel .payment-confirm-item.billing-decision-form .button-row .btn{width:100%;min-width:0;min-height:42px}
.billing-detail-panel .billing-review-card .billing-decision-form{grid-template-columns:minmax(0,1fr) auto;gap:10px}
.billing-detail-panel .billing-review-card .billing-decision-form>label{grid-column:1/-1;margin:0}
.billing-detail-panel .billing-review-card .billing-decision-form>input{grid-column:1/2;min-height:42px}
.billing-detail-panel .billing-review-card .billing-decision-form>.button-row{grid-column:2/3;align-self:end;display:flex;flex-wrap:nowrap}
.billing-detail-panel .billing-review-card .billing-decision-form>.decision-choice-error{grid-column:1/-1;margin:0}
@media(max-width:1180px){
  .billing-detail-panel .payment-confirm-card{grid-template-columns:1fr}
  .billing-detail-panel .billing-review-card .billing-decision-form{grid-template-columns:1fr}
  .billing-detail-panel .billing-review-card .billing-decision-form>label,.billing-detail-panel .billing-review-card .billing-decision-form>input,.billing-detail-panel .billing-review-card .billing-decision-form>.button-row,.billing-detail-panel .billing-review-card .billing-decision-form>.decision-choice-error{grid-column:1}
  .billing-detail-panel .billing-review-card .billing-decision-form>.button-row{position:static;justify-content:flex-start}
}
@media(max-width:760px){
  .billing-payment-subtext,.billing-date-main,.billing-time-sub{white-space:normal}
  .billing-detail-panel .payment-confirm-item.billing-decision-form .button-row{grid-template-columns:1fr}
}



/* PATCH 251: Billing approval Undo / Reopen Review — compact, audit-first, no extra page. */
.billing-undo-banner{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:0 0 16px;padding:12px 14px;border:1px solid #bfd8c8;border-radius:14px;background:#f3fbf5;box-shadow:0 6px 18px rgba(20,122,50,.06)}
.billing-undo-banner.blocked{border-color:#e4e7ec;background:#f8fafc}
.billing-undo-copy{display:flex;align-items:center;gap:10px;min-width:0}
.billing-undo-copy>div{display:grid;gap:3px;min-width:0}
.billing-undo-copy b{color:#175c2b;font-size:13px}
.billing-undo-copy small{color:#667085;font-size:10px;font-weight:700;line-height:1.35}
.billing-undo-check{width:28px;height:28px;flex:0 0 28px;border-radius:50%;display:grid;place-items:center;background:#dff4e5;color:#147a32;font-weight:900}
.billing-undo-details{position:relative;flex:0 0 auto}
.billing-undo-details>summary{list-style:none;cursor:pointer;border:1px solid #cbdaf6;border-radius:10px;padding:8px 12px;background:#fff;color:#244a95;font-size:11px;font-weight:900;white-space:nowrap}
.billing-undo-details>summary::-webkit-details-marker{display:none}
.billing-undo-details[open]{flex:1 1 560px;max-width:720px}
.billing-undo-details[open]>summary{display:none}
.billing-undo-form{display:grid;grid-template-columns:minmax(170px,.9fr) minmax(210px,1.2fr) auto;gap:8px;align-items:end;width:100%}
.billing-undo-form>div{min-width:0}
.billing-undo-form label,.billing-reopen-form label{margin:0 0 5px;font-size:10px}
.billing-undo-form select,.billing-undo-form input,.billing-reopen-form select,.billing-reopen-form input{min-height:38px;padding:9px 10px;font-size:11px}
.billing-undo-submit{min-height:38px}
.billing-undo-blocked{color:#667085;font-size:10px;font-weight:800;line-height:1.35;text-align:right;max-width:360px}
.billing-reopen-card{margin:10px 12px 14px;padding:13px;border:1px solid #dbe7ff;border-radius:14px;background:#fbfdff;display:grid;grid-template-columns:minmax(210px,.8fr) minmax(0,1.2fr);gap:12px;align-items:center}
.billing-reopen-card.blocked{grid-template-columns:minmax(210px,.9fr) minmax(0,1.1fr);border-color:#e4e7ec;background:#f8fafc}
.billing-reopen-copy{min-width:0}
.billing-reopen-copy h3{margin:5px 0 4px;color:#244a95;font-size:15px}
.billing-reopen-copy p{margin:0;color:#667085;font-size:10px;line-height:1.4;font-weight:700}
.billing-reopen-form{display:grid;grid-template-columns:minmax(150px,.85fr) minmax(190px,1.15fr) auto;gap:8px;align-items:end;min-width:0}
.billing-reopen-form>div{min-width:0}
.billing-reopen-form .btn{min-height:38px}
.billing-reopen-blocked{display:grid;gap:3px;padding:10px 12px;border:1px solid #e4e7ec;border-radius:11px;background:#fff}
.billing-reopen-blocked b{font-size:11px;color:#344054}
.billing-reopen-blocked span{font-size:10px;color:#667085;font-weight:700;line-height:1.35}
@media(max-width:1180px){.billing-undo-banner{align-items:flex-start;flex-direction:column}.billing-undo-details,.billing-undo-details[open]{width:100%;max-width:none}.billing-undo-form,.billing-reopen-form{grid-template-columns:1fr 1fr}.billing-undo-form .btn,.billing-reopen-form .btn{grid-column:1/-1;width:max-content}.billing-reopen-card,.billing-reopen-card.blocked{grid-template-columns:1fr}}
@media(max-width:760px){.billing-undo-form,.billing-reopen-form{grid-template-columns:1fr}.billing-undo-form .btn,.billing-reopen-form .btn{grid-column:1;width:100%}.billing-undo-blocked{text-align:left;max-width:none}.billing-reopen-card{margin:8px 0 12px}}

/* PATCH V2 309: Manager oversight tables fit the workspace without horizontal scrolling. */
.manager-readonly{font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
.manager-jobs-wrap{width:100%;overflow:visible;border:1px solid #e4eaf4;border-radius:16px;background:#fff}
.manager-jobs-table{width:100%;min-width:0!important;table-layout:fixed;border-collapse:collapse}
.manager-jobs-table th,.manager-jobs-table td{min-width:0;padding:12px 10px;vertical-align:middle;white-space:normal;overflow-wrap:anywhere;word-break:normal}
.manager-jobs-table th{font-size:10px;letter-spacing:.025em;line-height:1.2}
.manager-jobs-table td{font-size:12px;line-height:1.35}
.manager-jobs-table .mjob-ticket{width:17%}.manager-jobs-table .mjob-status{width:10%}.manager-jobs-table .mjob-branch{width:8%}.manager-jobs-table .mjob-customer{width:15%}.manager-jobs-table .mjob-item{width:10%}.manager-jobs-table .mjob-service{width:17%}.manager-jobs-table .mjob-payment{width:10%}.manager-jobs-table .mjob-due{width:7%}.manager-jobs-table .mjob-action{width:6%}
.manager-job-code{font-size:13px!important;white-space:normal!important;overflow-wrap:anywhere!important}
.manager-service-stack{gap:4px}.manager-service-stack .service-tag{padding:5px 8px;font-size:10px}
.manager-jobs-table .pill{font-size:10px;padding:6px 8px;white-space:normal;min-width:0;max-width:100%}
.manager-jobs-table .action-cell .btn{min-width:0;width:100%;padding:9px 8px;font-size:11px}
@media(max-width:980px){.manager-jobs-wrap{border:0;background:transparent}.manager-jobs-table,.manager-jobs-table tbody,.manager-jobs-table tr,.manager-jobs-table td{display:block;width:100%!important}.manager-jobs-table thead{display:none}.manager-jobs-table tr{background:#fff;border:1px solid #e1e8f7;border-radius:16px;padding:12px 14px;margin-bottom:12px;box-shadow:0 6px 18px rgba(15,35,80,.05)}.manager-jobs-table td{display:grid;grid-template-columns:105px minmax(0,1fr);gap:10px;border:0;padding:6px 0;background:transparent!important}.manager-jobs-table td::before{content:attr(data-label);font-size:9px;text-transform:uppercase;letter-spacing:.05em;color:#667085;font-weight:900}.manager-jobs-table td.mjob-action{display:block;padding-top:10px}.manager-jobs-table td.mjob-action::before{display:none}.manager-jobs-table .action-cell .btn{width:100%}}
.manager-readonly form[method="POST"]{display:none!important}
.manager-readonly .manager-readonly-badge{display:inline-flex;align-items:center;gap:6px;padding:8px 12px;border-radius:999px;background:#eef4ff;color:#2454a6;font-size:11px;font-weight:900;border:1px solid #d8e6ff}


/* PATCH 372: Jobs Smart Search + Universal Pagination pilot. */
.jobs-smart-filter{
    display:grid;
    grid-template-columns:minmax(280px,1.7fr) minmax(150px,.75fr) minmax(160px,.8fr) minmax(150px,.75fr) minmax(150px,.75fr) auto;
    gap:10px;
    align-items:center;
    padding:12px;
    margin:0 0 12px;
    background:#f8fbff;
    border:1px solid #dfe8f7;
    border-radius:14px;
}
.jobs-smart-filter input,.jobs-smart-filter select{height:44px;margin:0;padding:10px 12px;border-radius:10px;background:#fff;font-size:13px;font-weight:700;color:#22314f}
.jobs-smart-search{position:relative;min-width:0}
.jobs-smart-search input{padding-left:38px;padding-right:38px}
.jobs-smart-search-icon{position:absolute;left:13px;top:50%;transform:translateY(-50%);z-index:2;color:#315fae;font-size:22px;font-weight:900;line-height:1;pointer-events:none}
.jobs-smart-clear{position:absolute;right:9px;top:50%;transform:translateY(-50%);z-index:3;width:28px;height:28px;border:0;border-radius:8px;background:transparent;color:#64748b;font-size:21px;line-height:1;cursor:pointer}
.jobs-smart-clear:hover,.jobs-smart-clear:focus{background:#eef4ff;color:#244a95;outline:none}
.jobs-smart-suggestions{position:absolute;left:0;right:0;top:calc(100% + 6px);z-index:80;background:#fff;border:1px solid #d9e4f5;border-radius:12px;box-shadow:0 16px 34px rgba(15,35,80,.16);overflow:hidden;max-height:360px;overflow-y:auto}
.jobs-smart-suggestion{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;padding:11px 13px;text-decoration:none;border-bottom:1px solid #edf2f8;color:#17233c;background:#fff}
.jobs-smart-suggestion:last-child{border-bottom:0}.jobs-smart-suggestion:hover,.jobs-smart-suggestion.active{background:#f2f7ff}
.jobs-smart-suggestion-main{min-width:0}.jobs-smart-suggestion-title{display:block;color:#244a95;font-size:13px;font-weight:900;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-smart-suggestion-meta{display:block;margin-top:3px;color:#667085;font-size:11px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-smart-suggestion-side{text-align:right;align-self:center}.jobs-smart-suggestion-status{display:block;color:#344054;font-size:10px;font-weight:900}.jobs-smart-suggestion-date{display:block;margin-top:3px;color:#98a2b3;font-size:10px;font-weight:700}
.jobs-smart-suggestion mark{background:#dceaff;color:inherit;border-radius:3px;padding:0 1px}
.jobs-smart-suggestion-empty{padding:14px;color:#667085;font-size:12px;font-weight:700;text-align:center}
.jobs-smart-filter-actions{display:flex;align-items:center;justify-content:flex-end;min-width:max-content}.jobs-smart-reset{color:#2563c8;font-size:12px;font-weight:900;text-decoration:none;white-space:nowrap}.jobs-smart-reset:hover{text-decoration:underline}
.jobs-list-meta{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:2px 0 10px;padding:0 2px}.jobs-result-count{color:#52607a;font-size:12px;font-weight:800}.jobs-per-page-form{display:flex;align-items:center;gap:7px;color:#52607a;font-size:12px;font-weight:800}.jobs-per-page-form select{width:66px;height:36px;padding:6px 8px;border-radius:9px;margin:0}
.jobs-pagination{display:flex;align-items:center;justify-content:center;gap:10px;margin-top:14px;padding-top:14px;border-top:1px solid #edf2f8}.jobs-page-numbers{display:flex;align-items:center;gap:6px}.jobs-page-btn,.jobs-page-number{display:inline-flex;align-items:center;justify-content:center;min-height:38px;border:1px solid #dbe5f4;border-radius:9px;background:#fff;color:#244a95;text-decoration:none;font-size:12px;font-weight:900;padding:8px 12px}.jobs-page-number{min-width:38px;padding:8px}.jobs-page-number.active{background:#2465ca;border-color:#2465ca;color:#fff;box-shadow:0 5px 13px rgba(36,101,202,.18)}.jobs-page-btn:hover,.jobs-page-number:hover{background:#f1f6ff}.jobs-page-btn.disabled{color:#a0aec0;background:#f8fafc;pointer-events:none}.jobs-page-ellipsis{color:#98a2b3;font-weight:900;padding:0 2px}.jobs-mobile-page{display:none;color:#52607a;font-size:12px;font-weight:900}
.jobs-smart-loading .jobs-smart-search-icon{animation:jobsSmartPulse .8s ease-in-out infinite alternate}@keyframes jobsSmartPulse{from{opacity:.35}to{opacity:1}}
@media(max-width:1300px){.jobs-smart-filter{grid-template-columns:minmax(260px,1.5fr) repeat(2,minmax(150px,.75fr));}.jobs-smart-filter-actions{justify-content:flex-start}}
@media(max-width:760px){
  .jobs-smart-filter{grid-template-columns:1fr;gap:8px;padding:10px}.jobs-smart-filter input,.jobs-smart-filter select{height:43px}.jobs-smart-filter-actions{justify-content:flex-start}
  .jobs-list-meta{align-items:flex-start;flex-direction:column}.jobs-per-page-form{width:100%;justify-content:flex-end}
  .jobs-page-numbers{display:none}.jobs-pagination{justify-content:space-between}.jobs-page-btn{flex:0 0 auto}.jobs-mobile-page{display:inline-flex;order:2}.jobs-page-btn:first-child{order:1}.jobs-page-btn:nth-last-child(2){order:3}
}


/* PATCH V2 374: Jobs list no-horizontal-scroll + typography cleanup.
   Universal ORDESK direction: desktop lists should fit the workspace; smaller screens switch to stacked records instead of sideways scrolling. */
.jobs-list-wrap{
    overflow-x:visible!important;
    border-color:#e5ecf6;
}
.jobs-list-table{
    width:100%!important;
    min-width:0!important;
    table-layout:fixed!important;
}
.jobs-list-table th,
.jobs-list-table td{
    min-width:0!important;
    width:auto;
    white-space:normal!important;
    overflow-wrap:anywhere;
    word-break:normal;
    vertical-align:middle;
}
.jobs-list-table th{
    padding:11px 9px;
    font-size:10.5px;
    line-height:1.25;
    font-weight:800;
    letter-spacing:.015em;
}
.jobs-list-table td{
    padding:12px 9px;
    font-size:12px;
    line-height:1.38;
    font-weight:600;
}
.jobs-list-table .col-job{width:18%!important;min-width:0!important}
.jobs-list-table .col-status{width:8%!important;min-width:0!important}
.jobs-list-table .col-branch{width:6%!important;min-width:0!important}
.jobs-list-table .col-customer{width:12%!important;min-width:0!important}
.jobs-list-table .col-category{width:9%!important;min-width:0!important}
.jobs-list-table .col-qty{width:4%!important;min-width:0!important}
.jobs-list-table .col-services{width:15%!important;min-width:0!important}
.jobs-list-table .col-billing{width:8%!important;min-width:0!important}
.jobs-list-table .col-audit{width:6%!important;min-width:0!important}
.jobs-list-table .col-due{width:6%!important;min-width:0!important}
.jobs-list-table .col-updated{width:6%!important;min-width:0!important}
.jobs-list-table .col-action{width:6%!important;min-width:0!important}
.jobs-list-table .job-id-main{
    font-size:13px!important;
    line-height:1.3;
    font-weight:800!important;
    white-space:normal!important;
    overflow-wrap:anywhere;
}
.jobs-list-table .job-id-meta,
.jobs-list-table .cell-sub{
    margin-top:3px;
    font-size:10.5px!important;
    line-height:1.3;
    font-weight:600!important;
    color:#667085;
}
.jobs-list-table .cell-strong{
    font-size:12px;
    line-height:1.35;
    font-weight:700;
    overflow-wrap:anywhere;
}
.jobs-list-table .pill,
.jobs-list-table .service-tag{
    min-width:0!important;
    max-width:100%;
    white-space:normal!important;
    line-height:1.25;
}
.jobs-list-table .pill{
    padding:6px 8px;
    font-size:10.5px;
    font-weight:800;
}
.jobs-list-table .services-stack{gap:4px}
.jobs-list-table .service-tag{
    padding:5px 7px;
    font-size:10.5px;
    font-weight:700;
}
.jobs-list-table .qty-badge{
    min-width:30px;
    width:auto;
    height:auto;
    padding:6px 7px;
    font-size:11px;
    font-weight:800;
}
.jobs-list-table .date-cell{
    font-size:11px;
    line-height:1.35;
    font-weight:650;
    white-space:normal;
}
.jobs-list-table .compact-actions{margin-top:0;gap:6px}
.jobs-list-table .action-cell .btn{
    width:100%;
    min-width:0;
    padding:8px 7px;
    border-radius:9px;
    font-size:11px;
    font-weight:800;
}

/* Once the workspace is too narrow, show readable stacked records instead of a horizontal scrollbar. */
@media(max-width:1080px){
    .jobs-list-wrap{border:0;background:transparent;overflow:visible!important}
    .jobs-list-table,.jobs-list-table tbody,.jobs-list-table tr,.jobs-list-table td{display:block;width:100%!important}
    .jobs-list-table thead{display:none}
    .jobs-list-table tr{background:#fff;border:1px solid #e1e8f7;border-radius:14px;padding:11px 13px;margin-bottom:10px;box-shadow:0 5px 16px rgba(15,35,80,.045)}
    .jobs-list-table tr:nth-child(even) td,.jobs-list-table td{background:transparent}
    .jobs-list-table td{display:grid;grid-template-columns:115px minmax(0,1fr);gap:10px;align-items:start;border:0;padding:6px 0;font-size:12px}
    .jobs-list-table td::before{content:attr(data-label);font-size:9.5px;text-transform:uppercase;letter-spacing:.045em;color:#667085;font-weight:800;line-height:1.35}
    .jobs-list-table td.col-qty{text-align:left}
    .jobs-list-table td.action-cell{display:block;padding-top:10px;margin-top:4px;border-top:1px solid #eef2f7}
    .jobs-list-table td.action-cell::before{display:none}
    .jobs-list-table .action-cell .btn{width:100%;min-height:40px}
}

/* PATCH V2 375: Universal ORDESK one-line dense-table pattern.
   Desktop operational tables stay single-line and compact; overflow is ellipsized with the full value available via native hover title. */
.ordesk-one-line{
    display:block;
    min-width:0;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap!important;
}
.job-primary-line,.customer-cell.ordesk-one-line{
    display:flex;
    align-items:center;
    gap:5px;
    min-width:0;
}
.job-primary-line .job-id-main,.customer-cell.ordesk-one-line .cell-strong{
    min-width:0;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap!important;
}
.job-inline-meta{
    flex:0 0 auto;
    color:#7b879b;
    font-size:10px;
    font-weight:650;
    white-space:nowrap;
}
.jobs-list-table th,
.jobs-list-table td{
    white-space:nowrap!important;
    overflow:hidden;
    text-overflow:ellipsis;
}
.jobs-list-table td{
    padding:11px 8px;
    line-height:1.2;
}
.jobs-list-table .cell-strong,
.jobs-list-table .date-cell{
    display:block;
    min-width:0;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap!important;
    line-height:1.2;
}
.jobs-list-table .pill,
.jobs-list-table .status-pill-wrap{
    display:inline-flex;
    max-width:100%;
    min-width:0!important;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap!important;
    word-break:normal;
    padding:6px 7px;
}
.jobs-list-table .services-stack.services-one-line{
    display:flex;
    flex-wrap:nowrap;
    align-items:center;
    gap:4px;
    min-width:0;
    overflow:hidden;
}
.jobs-list-table .services-one-line .service-tag{
    flex:0 1 auto;
    min-width:0!important;
    max-width:82px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap!important;
}
.jobs-list-table .service-more{
    flex:0 0 auto;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:26px;
    height:24px;
    padding:0 6px;
    border-radius:999px;
    border:1px solid #dce7fa;
    background:#edf3ff;
    color:#244a95;
    font-size:10px;
    font-weight:800;
    white-space:nowrap;
}
.jobs-list-table .action-cell,
.jobs-list-table .compact-actions{
    overflow:visible;
}
.jobs-list-table .action-cell .btn{
    width:auto;
    min-width:48px;
    padding:7px 9px;
    white-space:nowrap;
}
/* Dense desktop widths: important fields get room without forcing a horizontal scrollbar. */
.jobs-list-table .col-job{width:19%!important}
.jobs-list-table .col-status{width:8%!important}
.jobs-list-table .col-branch{width:6%!important}
.jobs-list-table .col-customer{width:11%!important}
.jobs-list-table .col-category{width:9%!important}
.jobs-list-table .col-qty{width:4%!important}
.jobs-list-table .col-services{width:14%!important}
.jobs-list-table .col-billing{width:8%!important}
.jobs-list-table .col-audit{width:6%!important}
.jobs-list-table .col-due{width:7%!important}
.jobs-list-table .col-updated{width:9%!important}
.jobs-list-table .col-action{width:6%!important}

/* Mobile/tablet cards prioritize readability over truncation. */
@media(max-width:1080px){
    .jobs-list-table td{white-space:normal!important;overflow:visible;text-overflow:clip}
    .jobs-list-table .ordesk-one-line,
    .jobs-list-table .cell-strong,
    .jobs-list-table .date-cell{white-space:normal!important;overflow:visible;text-overflow:clip}
    .job-primary-line,.customer-cell.ordesk-one-line{display:block}
    .job-inline-meta{display:block;margin-top:2px;white-space:normal}
    .jobs-list-table .services-stack.services-one-line{flex-wrap:wrap;overflow:visible}
    .jobs-list-table .services-one-line .service-tag{max-width:100%;white-space:normal!important}
    .jobs-list-table .pill,.jobs-list-table .status-pill-wrap{white-space:nowrap!important}
}

/* PATCH V2 376: ORDESK universal list -> dedicated detail pattern. */
.jobs-dedicated-nav{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin:2px 0 14px;
}
.jobs-dedicated-back{
    display:inline-flex;
    align-items:center;
    gap:7px;
    min-height:36px;
    padding:7px 10px;
    border-radius:9px;
    color:#2455a6;
    font-size:13px;
    font-weight:800;
    text-decoration:none;
}
.jobs-dedicated-back:hover{background:#edf4ff;color:#173f85}
.jobs-dedicated-back:focus-visible{outline:3px solid rgba(37,99,235,.18);outline-offset:2px}
.jobs-dedicated-detail>.panel{margin-top:0}
@media(max-width:700px){
    .jobs-dedicated-nav{margin-bottom:10px}
    .jobs-dedicated-back{padding-left:4px}
}


/* PATCH V2 377: Adaptive Compact Jobs Table UX.
   ORDESK list rule: group related information, keep each value on one line,
   reserve the complete record for the dedicated detail page, and avoid horizontal scrolling. */
.jobs-adaptive-compact-table{
    width:100%!important;
    min-width:0!important;
    table-layout:fixed!important;
}
.jobs-adaptive-compact-table th{
    padding:10px 10px!important;
    font-size:10.5px!important;
    line-height:1.2!important;
    font-weight:800!important;
    letter-spacing:.025em!important;
    color:#25457f!important;
    white-space:nowrap!important;
}
.jobs-adaptive-compact-table td{
    padding:10px 10px!important;
    vertical-align:middle!important;
    overflow:hidden!important;
    white-space:normal!important;
}
.jobs-adaptive-compact-table .col-job-group{width:20%!important}
.jobs-adaptive-compact-table .col-customer-group{width:17%!important}
.jobs-adaptive-compact-table .col-item-group{width:10%!important}
.jobs-adaptive-compact-table .col-services-group{width:17%!important}
.jobs-adaptive-compact-table .col-status-group{width:21%!important}
.jobs-adaptive-compact-table .col-dates-group{width:10%!important}
.jobs-adaptive-compact-table .col-action-group{width:5%!important}
.jobs-compact-primary,
.jobs-compact-date-primary,
.jobs-compact-secondary,
.jobs-compact-approval{
    display:block;
    min-width:0;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap!important;
}
.jobs-compact-primary{
    color:#173a78;
    font-size:11.5px;
    line-height:1.25;
    font-weight:800;
}
.jobs-compact-job-no{color:#1f56a7;font-size:11.8px}
.jobs-compact-secondary{
    margin-top:2px;
    color:#718096;
    font-size:10px;
    line-height:1.2;
    font-weight:650;
}
.jobs-compact-date-primary{
    color:#344054;
    font-size:10.8px;
    line-height:1.2;
    font-weight:800;
}
.jobs-compact-statuses{
    display:flex;
    flex-direction:column;
    align-items:flex-start;
    justify-content:center;
    gap:3px;
    min-width:0;
    overflow:visible;
}
.jobs-adaptive-compact-table .jobs-compact-statuses .pill{
    flex:0 0 auto;
    max-width:100%;
    min-width:0!important;
    padding:5px 8px!important;
    font-size:10px!important;
    line-height:1.15!important;
    white-space:nowrap!important;
    overflow:visible!important;
    text-overflow:clip!important;
}
.jobs-compact-approval{
    display:block;
    width:100%;
    min-width:0;
    color:#718096;
    font-size:9.5px;
    line-height:1.15;
    font-weight:700;
    white-space:nowrap!important;
    overflow:hidden;
    text-overflow:ellipsis;
}
.jobs-compact-services{
    display:flex!important;
    flex-wrap:nowrap!important;
    align-items:center!important;
    gap:4px!important;
    min-width:0!important;
    overflow:hidden!important;
}
.jobs-adaptive-compact-table .jobs-compact-services .service-tag{
    flex:0 1 auto;
    max-width:92px!important;
    min-width:0!important;
    padding:5px 7px!important;
    font-size:10px!important;
    line-height:1.15!important;
    overflow:hidden!important;
    text-overflow:ellipsis!important;
    white-space:nowrap!important;
}
.jobs-adaptive-compact-table .service-more{
    flex:0 0 auto;
    min-width:24px;
    height:23px;
    padding:0 6px;
    font-size:9.5px;
}
.jobs-adaptive-compact-table .action-cell{overflow:visible!important;text-align:center}
.jobs-adaptive-compact-table .action-cell .btn{
    width:auto!important;
    min-width:48px!important;
    padding:7px 8px!important;
    font-size:10.5px!important;
    line-height:1.1!important;
    white-space:nowrap!important;
}
.jobs-adaptive-compact-table tbody tr{height:52px}
.jobs-adaptive-compact-table tbody tr:hover{background:#f8fbff}

/* PATCH V2 395 — universal compact status-cell rule:
   list pages show one clear workflow badge plus concise secondary context.
   Full actor/email/audit details belong on the dedicated View page. */
.jobs-adaptive-compact-table td.col-status-group{overflow:visible!important}
.jobs-adaptive-compact-table td.col-status-group .status-pill-wrap{max-width:none!important;width:max-content!important}
.jobs-adaptive-compact-table td.col-status-group .jobs-compact-approval{max-width:100%}
.jobs-adaptive-compact-table td.col-status-group:hover .jobs-compact-approval{color:#52627f}

/* Below desktop width, reuse the ORDESK stacked-record behavior rather than introducing a horizontal scrollbar. */
@media(max-width:1080px){
    .jobs-adaptive-compact-table tbody tr{height:auto}
    .jobs-adaptive-compact-table td{overflow:visible!important}
    .jobs-adaptive-compact-table .jobs-compact-primary,
    .jobs-adaptive-compact-table .jobs-compact-date-primary,
    .jobs-adaptive-compact-table .jobs-compact-secondary,
    .jobs-adaptive-compact-table .jobs-compact-approval{white-space:normal!important;overflow:visible;text-overflow:clip}
    .jobs-adaptive-compact-table .jobs-compact-statuses{align-items:flex-start;overflow:visible}
    .jobs-adaptive-compact-table .jobs-compact-services{flex-wrap:wrap!important;overflow:visible!important}
    .jobs-adaptive-compact-table .jobs-compact-services .service-tag{max-width:100%!important}
    .jobs-adaptive-compact-table .action-cell{text-align:left}
    .jobs-adaptive-compact-table .action-cell .btn{width:100%!important}
}


/* PATCH V2 390 — approved Jobs Ticketing grouped-workspace UI */
.jobs-v390-stock .main{padding:24px 28px 34px;background:#f4f8ff;min-height:100vh}
.jobs-v390-shell{max-width:1460px;margin:0 auto;color:#17315f}
.jobs-v390-page-head{display:flex;justify-content:space-between;align-items:flex-start;margin:2px 0 16px}
.jobs-v390-page-head h1{margin:0;color:#123a82;font-size:25px;line-height:1.15;font-weight:800;letter-spacing:-.02em}
.jobs-v390-page-head p{margin:5px 0 0;color:#64748b;font-size:12.5px;font-weight:600}
.jobs-v390-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:12px;margin-bottom:14px}
.jobs-v390-kpi{position:relative;display:flex;align-items:center;gap:11px;min-height:88px;padding:14px;background:#fff;border:1px solid #dce7f7;border-radius:12px;text-decoration:none;color:inherit;box-shadow:0 4px 14px rgba(30,64,175,.04);overflow:hidden}
.jobs-v390-kpi:hover{border-color:#b9cff2;box-shadow:0 7px 18px rgba(30,64,175,.08)}
.jobs-v390-icon{width:38px;height:38px;border-radius:10px;display:grid;place-items:center;flex:0 0 38px;background:#edf4ff;color:#1261d7}
.jobs-v390-icon svg,.jobs-v390-create-icon svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.jobs-v390-icon.tone-amber{background:#fff6dd;color:#d88900}.jobs-v390-icon.tone-red{background:#ffeaea;color:#dc2f2f}.jobs-v390-icon.tone-green{background:#e8f8ef;color:#1f9d55}
.jobs-v390-kpi-copy{display:flex;min-width:0;flex:1;flex-direction:column}.jobs-v390-kpi-copy small{font-size:10px;font-weight:800;color:#60708f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-kpi-copy strong{font-size:24px;line-height:1.05;margin-top:3px;color:#173f8a}.jobs-v390-kpi-copy em{margin-top:4px;font-size:9.5px;color:#7b879f;font-style:normal;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-kpi-arrow{width:24px;height:24px;border-radius:50%;display:grid;place-items:center;background:#eef4ff;color:#2866c7;font-size:18px;font-weight:900}
.jobs-v390-overview-grid{display:grid;grid-template-columns:minmax(0,1.45fr) minmax(320px,.85fr);gap:14px}
.jobs-v390-panel{background:#fff;border:1px solid #dce7f7;border-radius:12px;padding:14px;box-shadow:0 4px 14px rgba(30,64,175,.035)}
.jobs-v390-panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:10px}.jobs-v390-panel-head h2{margin:0;color:#173f8a;font-size:16px;font-weight:800}.jobs-v390-panel-head p{margin:3px 0 0;color:#7b879f;font-size:10px;font-weight:600}.jobs-v390-panel-head>a{font-size:10px;color:#1964c7;font-weight:800;text-decoration:none;background:#eef5ff;padding:6px 9px;border-radius:999px}
.jobs-v390-attention{display:grid;gap:4px}.jobs-v390-attention-row{display:grid;grid-template-columns:minmax(0,1fr) auto 72px;align-items:center;gap:10px;padding:9px 6px;border-top:1px solid #edf2f8;text-decoration:none;color:inherit}.jobs-v390-attention-row:first-child{border-top:0}.jobs-v390-att-main{display:flex;min-width:0;flex-direction:column}.jobs-v390-att-main b{font-size:10.5px;color:#17448f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-att-main small{margin-top:2px;font-size:9px;color:#7a879c;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-due{font-size:9.5px;color:#5f6f8c;font-weight:700;text-align:right;white-space:nowrap}
.jobs-v390-badge{display:inline-flex;align-items:center;justify-content:center;max-width:100%;padding:4px 8px;border-radius:999px;font-size:9px;font-weight:800;white-space:nowrap}.jobs-v390-badge.danger{background:#ffe8e8;color:#c92a2a}.jobs-v390-badge.warning{background:#fff3d7;color:#a95d00}.jobs-v390-badge.info{background:#eaf2ff;color:#2563c7}.jobs-v390-badge.success{background:#e4f8ea;color:#1d8a43}.jobs-v390-badge.muted{background:#eef1f5;color:#596579}
.jobs-v390-quick-list{display:grid;gap:8px}.jobs-v390-quick{display:grid;grid-template-columns:38px minmax(0,1fr) 24px;align-items:center;gap:10px;padding:9px 10px;border:1px solid #e3ebf7;border-radius:10px;text-decoration:none;background:#fbfdff;color:inherit}.jobs-v390-quick:hover{background:#f4f8ff;border-color:#c8d8ef}.jobs-v390-quick span:nth-child(2){display:flex;min-width:0;flex-direction:column}.jobs-v390-quick b{font-size:10.5px;color:#183f86}.jobs-v390-quick small{margin-top:2px;font-size:9px;color:#7a879c;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-quick i{width:22px;height:22px;border-radius:50%;display:grid;place-items:center;background:#eef4ff;color:#2866c7;font-style:normal;font-weight:900}
.jobs-v390-tabs{display:flex;align-items:center;gap:7px;margin:0 0 14px;flex-wrap:wrap}.jobs-v390-tabs a{padding:7px 12px;border-radius:999px;background:#f3f6fb;border:1px solid #e1e8f3;color:#214c94;font-size:10px;font-weight:800;text-decoration:none}.jobs-v390-tabs a.active{background:#075bcf;color:#fff;border-color:#075bcf;box-shadow:0 4px 12px rgba(7,91,207,.18)}
.jobs-v390-queue-panel,.jobs-v390-monitor-panel{padding:12px}
.jobs-v390-table-wrap{overflow:hidden;border:1px solid #e3ebf6;border-radius:10px}.jobs-v390-table{width:100%;min-width:0!important;table-layout:fixed;border-collapse:collapse}.jobs-v390-table th{padding:8px 9px;background:#edf4ff;color:#19468d;font-size:9px;font-weight:900;white-space:nowrap}.jobs-v390-table td{padding:8px 9px;border-bottom:1px solid #edf2f7;font-size:10px;color:#334155;vertical-align:middle;overflow:hidden}.jobs-v390-table tr:last-child td{border-bottom:0}.jobs-v390-table th:nth-child(1){width:17%}.jobs-v390-table th:nth-child(2){width:17%}.jobs-v390-table th:nth-child(3){width:12%}.jobs-v390-table th:nth-child(4){width:20%}.jobs-v390-table th:nth-child(5){width:11%}.jobs-v390-table th:nth-child(6){width:12%}.jobs-v390-table th:nth-child(7){width:8%}.jobs-v390-table td>small{display:block;margin-top:2px;color:#7a879d;font-size:8.8px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-primary{display:block;color:#173f86;font-size:10px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-services{display:flex;gap:4px;align-items:center;min-width:0;overflow:hidden}.jobs-v390-service{display:inline-block;max-width:110px;padding:4px 7px;border:1px solid #dbe8fa;border-radius:999px;background:#f4f8ff;color:#245aa7;font-size:8.6px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jobs-v390-service.muted{color:#7b8798}.jobs-v390-service-more{flex:0 0 auto;display:grid;place-items:center;min-width:22px;height:22px;border-radius:999px;background:#eef4ff;color:#2a61b4;font-size:8.5px;font-weight:900}.jobs-v390-view{display:inline-flex;align-items:center;justify-content:center;padding:6px 9px;border-radius:8px;background:#edf4ff;color:#2156a4;text-decoration:none;font-size:9px;font-weight:800}
.jobs-v390-filter{grid-template-columns:minmax(260px,1.7fr) minmax(135px,.7fr) minmax(135px,.7fr) minmax(135px,.7fr) minmax(135px,.7fr)!important;padding:0!important;border:0!important;background:transparent!important;margin:0 0 10px!important;box-shadow:none!important}.jobs-v390-filter input,.jobs-v390-filter select{height:38px!important;padding:8px 10px!important;border-radius:9px!important;font-size:10px!important;font-weight:650!important}.jobs-v390-filter .jobs-smart-search input{padding-left:34px!important}.jobs-v390-monitor-tabs{margin-bottom:10px}.jobs-v390-monitor-panel .jobs-list-meta{margin:8px 0}.jobs-v390-monitor-panel .jobs-list-wrap{overflow:hidden!important}.jobs-v390-monitor-panel .jobs-adaptive-compact-table{min-width:0!important;width:100%!important;table-layout:fixed!important}.jobs-v390-monitor-panel .jobs-adaptive-compact-table th,.jobs-v390-monitor-panel .jobs-adaptive-compact-table td{font-size:9.4px!important;padding:8px 8px!important}.jobs-v390-monitor-panel .jobs-adaptive-compact-table tbody tr{height:58px!important}.jobs-v390-monitor-panel .jobs-compact-primary{font-size:9.7px!important}.jobs-v390-monitor-panel .jobs-compact-secondary{font-size:8.5px!important}.jobs-v390-monitor-panel .jobs-adaptive-compact-table .service-tag{font-size:8.4px!important;padding:4px 6px!important;max-width:100px!important}.jobs-v390-monitor-panel .jobs-adaptive-compact-table .pill{font-size:8.3px!important;padding:4px 6px!important}.jobs-v390-monitor-panel .jobs-adaptive-compact-table .action-cell .btn{font-size:9px!important;padding:6px 8px!important;border-radius:8px!important}.jobs-v390-monitor-panel .jobs-pagination{margin:12px 0 0}
.jobs-v390-create-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.jobs-v390-create-card{min-height:250px;padding:28px 20px 22px;border:1px solid #dce7f7;border-radius:12px;background:#fff;box-shadow:0 4px 14px rgba(30,64,175,.035);display:flex;flex-direction:column;align-items:center;text-align:center;text-decoration:none;color:inherit}.jobs-v390-create-card:hover{border-color:#b8cdf0;box-shadow:0 8px 22px rgba(30,64,175,.08)}.jobs-v390-create-icon{width:50px;height:50px;border-radius:50%;display:grid;place-items:center;background:#edf4ff;color:#075bcf}.jobs-v390-create-icon svg{width:24px;height:24px}.jobs-v390-create-card h2{margin:18px 0 6px;color:#173f86;font-size:16px}.jobs-v390-create-card p{max-width:230px;margin:0;color:#718096;font-size:11px;line-height:1.45;font-weight:600}.jobs-v390-create-arrow{margin-top:auto;width:34px;height:34px;border-radius:50%;display:grid;place-items:center;background:#075bcf;color:#fff;font-size:17px;font-weight:900}.jobs-v390-info{display:flex;align-items:center;gap:9px;margin-top:14px;padding:12px 14px;border:1px solid #d7e6fb;border-radius:10px;background:#edf5ff;color:#345477}.jobs-v390-info>span{width:22px;height:22px;border:1px solid #bcd3f4;border-radius:50%;display:grid;place-items:center;color:#075bcf;font-size:11px;font-weight:900}.jobs-v390-info p{margin:0;font-size:10px;font-weight:650}.jobs-v390-form-back{margin:-5px 0 12px}.jobs-v390-form-back a{font-size:11px;color:#2563c7;font-weight:800;text-decoration:none}.jobs-v390-stock .jobs-form-panel{border-radius:12px;box-shadow:0 4px 14px rgba(30,64,175,.04)}.jobs-v390-empty{padding:24px;text-align:center;color:#7b879d;font-size:11px;font-weight:650}
/* PATCH V2 968: Work Queue filter cards, search, With column, due chips */
.jobs-v390-wq-top{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:0 0 14px}.jobs-v390-wq-top .jobs-v390-tabs{margin:0}.jobs-v390-wq-search input{height:38px;width:300px;max-width:100%;padding:8px 12px;border:1px solid #d5dfef;border-radius:9px;font-size:10px;font-weight:650;box-sizing:border-box;background:#fff}
.jobs-v390-kgroups{display:grid;grid-template-columns:4fr 3fr;gap:16px;margin-bottom:14px}.jobs-v390-kgroups .jobs-v390-kpis{grid-template-columns:repeat(auto-fit,minmax(105px,1fr));margin-bottom:0}.jobs-v390-kgroups .jobs-v390-icon{display:none}.jobs-v390-kgroups .jobs-v390-kpi{padding:12px;min-height:72px}.jobs-v390-kgroup-label{margin:0 0 6px;font-size:9px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#60708f}
.jobs-v390-kpi.is-active{border-color:#075bcf;box-shadow:0 0 0 2px #dbe8ff}
.jobs-v390-table.with-col th:nth-child(1){width:16%}.jobs-v390-table.with-col th:nth-child(2){width:14%}.jobs-v390-table.with-col th:nth-child(3){width:9%}.jobs-v390-table.with-col th:nth-child(4){width:15%}.jobs-v390-table.with-col th:nth-child(5){width:11%}.jobs-v390-table.with-col th:nth-child(6){width:13%}.jobs-v390-table.with-col th:nth-child(7){width:10%}.jobs-v390-table.with-col th:nth-child(8){width:7%}
.jobs-v390-with{display:flex;flex-direction:column;font-size:10px;font-weight:800;color:#334155}.jobs-v390-with small{margin-top:2px;font-size:8.8px;font-weight:600;color:#7a879d}.jobs-v390-with.me{color:#1d4fa8}.jobs-v390-with.bi,.jobs-v390-with.br{flex-direction:row;align-items:center;gap:6px}.jobs-v390-with i{width:8px;height:8px;border-radius:50%;display:block}.jobs-v390-with.bi{color:#4b2a8a}.jobs-v390-with.bi i{background:#7a52c7}.jobs-v390-with.br{color:#0d5c56}.jobs-v390-with.br i{background:#1f8a82}
.jobs-v390-due-chip{display:inline-block;padding:3px 8px;border-radius:999px;font-size:9px;font-weight:800}.jobs-v390-due-chip.today{background:#fff3d7;color:#8a5a00}.jobs-v390-due-chip.late{background:#ffe8e8;color:#b42318}
@media(max-width:900px){.jobs-v390-kgroups{grid-template-columns:1fr}.jobs-v390-wq-search,.jobs-v390-wq-search input{width:100%}}
@media(max-width:1150px){.jobs-v390-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.jobs-v390-overview-grid{grid-template-columns:1fr}.jobs-v390-filter{grid-template-columns:1fr 1fr!important}.jobs-v390-create-grid{grid-template-columns:1fr 1fr}.jobs-v390-table-wrap{overflow-x:auto}.jobs-v390-table{min-width:900px!important}}
@media(max-width:760px){.jobs-v390-stock .main{margin-left:0;padding:18px 14px 26px}.jobs-v390-page-head h1{font-size:22px}.jobs-v390-kpis,.jobs-v390-create-grid{grid-template-columns:1fr}.jobs-v390-filter{grid-template-columns:1fr!important}.jobs-v390-overview-grid{grid-template-columns:1fr}.jobs-v390-attention-row{grid-template-columns:minmax(0,1fr) auto}.jobs-v390-due{grid-column:1/3;text-align:left;padding-left:0}.jobs-v390-table-wrap{overflow:visible;border:0}.jobs-v390-table,.jobs-v390-table tbody,.jobs-v390-table tr,.jobs-v390-table td{display:block;width:100%!important}.jobs-v390-table thead{display:none}.jobs-v390-table tr{margin-bottom:10px;padding:10px 12px;background:#fff;border:1px solid #dfe8f5;border-radius:10px}.jobs-v390-table td{display:grid;grid-template-columns:105px minmax(0,1fr);gap:8px;padding:5px 0;border:0;overflow:visible}.jobs-v390-table td::before{content:attr(data-label);font-size:8px;font-weight:900;color:#6b7890;text-transform:uppercase}.jobs-v390-create-card{min-height:210px}.jobs-v390-monitor-panel .jobs-adaptive-compact-table{display:block!important}.jobs-v390-monitor-panel .jobs-list-wrap{overflow:visible!important}}


/* PATCH V2 393: unified Work Queue detail/processing UI */
.jobs-v393-detail{display:grid;gap:14px}
.jobs-v393-back{display:inline-flex;align-items:center;width:max-content;color:#1f5fbd;font-size:11px;font-weight:800;text-decoration:none}
.jobs-v393-detail-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px}
.jobs-v393-detail-head h1{margin:0;color:#173f8a;font-size:24px;line-height:1.15}
.jobs-v393-detail-head p{margin:5px 0 0;color:#6c7890;font-size:11px;font-weight:700}
.jobs-v393-summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));background:#fff;border:1px solid #dce7f7;border-radius:12px;overflow:hidden}
.jobs-v393-summary-item{min-width:0;padding:12px 14px;border-right:1px solid #e7edf6;border-bottom:1px solid #e7edf6}
.jobs-v393-summary-item:nth-child(4n){border-right:0}
.jobs-v393-summary-item:nth-last-child(-n+4){border-bottom:0}
.jobs-v393-summary-item small{display:block;color:#7b879f;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.02em}
.jobs-v393-summary-item b{display:block;margin-top:4px;color:#173f8a;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.jobs-v393-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.jobs-v393-service-box{display:flex;flex-wrap:wrap;gap:7px;min-height:42px;align-items:flex-start}
.jobs-v393-route{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.jobs-v393-route>div{padding:10px;border-radius:10px;background:#f8fbff;border:1px solid #e5edf8}
.jobs-v393-route span{display:block;color:#7b879f;font-size:9px;font-weight:800;text-transform:uppercase}
.jobs-v393-route b{display:block;margin-top:4px;color:#173f8a;font-size:11px}
.jobs-v393-processing{padding:14px}
.jobs-v393-process-form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.jobs-v393-process-form .wide{grid-column:1/-1}
.jobs-v393-process-form label{margin:0 0 5px;color:#42516d;font-size:10px}
.jobs-v393-process-form input,.jobs-v393-process-form select,.jobs-v393-process-form textarea{border-radius:9px;padding:10px 11px;font-size:12px}
.jobs-v393-process-form textarea{min-height:76px}
.jobs-v393-process-actions{display:flex;justify-content:flex-end}
.jobs-v393-forward{margin-top:12px;border-top:1px solid #edf2f8;padding-top:12px}
.jobs-v393-forward summary{cursor:pointer;color:#2456a6;font-size:11px;font-weight:800;margin-bottom:10px}
.jobs-v393-readonly{background:#fbfdff}
.jobs-v393-history{display:grid;gap:7px}
.jobs-v393-history>div{padding:10px 11px;border:1px solid #e4ebf6;border-radius:10px;background:#fbfdff}
.jobs-v393-history b{display:block;color:#173f8a;font-size:11px}
.jobs-v393-history small{display:block;margin-top:3px;color:#738096;font-size:9.5px;font-weight:700}
.jobs-v393-detail-empty{padding:16px;background:#fff;border:1px solid #dce7f7;border-radius:12px}
.jobs-v393-detail-empty a{color:#1f5fbd;font-weight:800;text-decoration:none;font-size:11px}
.jobs-v393-detail-empty p{margin:8px 0 0;color:#667085;font-size:11px}

/* PATCH V2 398: Billing Jobs dedicated list/detail UX. No split queue + detail screen. */
.billing-jobs-list{padding:0;overflow:hidden}
.billing-jobs-list-head{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;padding:18px;border-bottom:1px solid #e7edf6}
.billing-jobs-list-head h2{margin:0;color:#173f8a;font-size:20px;display:flex;align-items:center;gap:8px}
.billing-jobs-list-head p{margin:5px 0 0;color:#667085;font-size:11px;font-weight:700}
.billing-jobs-list-head .billing-queue-search{width:min(360px,100%);margin:0}
.billing-jobs-table-wrap{overflow:hidden}
.billing-jobs-table{width:100%;border-collapse:collapse;table-layout:fixed}
.billing-jobs-table th{background:#eef4ff;color:#21498d;font-size:9.5px;text-transform:uppercase;letter-spacing:.02em;text-align:left;padding:10px 11px;white-space:nowrap}
.billing-jobs-table td{padding:11px;border-bottom:1px solid #edf2f8;vertical-align:middle;font-size:11px;color:#22314d;min-width:0}
.billing-jobs-table tbody tr:hover{background:#fbfdff}
.billing-jobs-table th:nth-child(1){width:17%}.billing-jobs-table th:nth-child(2){width:17%}.billing-jobs-table th:nth-child(3){width:17%}.billing-jobs-table th:nth-child(4){width:13%}.billing-jobs-table th:nth-child(5){width:13%}.billing-jobs-table th:nth-child(6){width:15%}.billing-jobs-table th:nth-child(7){width:8%}
.billing-jobs-table td strong{display:block;color:#173f8a;font-size:11.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.billing-jobs-table td small{display:block;margin-top:3px;color:#7b879f;font-size:9.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.billing-row-one-line{white-space:nowrap!important;overflow:hidden!important;text-overflow:ellipsis!important}
.billing-task-pill{display:inline-flex;max-width:100%;white-space:nowrap}
.billing-review-btn{padding:7px 12px!important;font-size:10.5px!important;white-space:nowrap}
.jobs-dedicated-detail .job-details-panel,.jobs-dedicated-detail>.panel{max-width:none}
@media(max-width:1100px){.billing-jobs-list-head{align-items:stretch;flex-direction:column}.billing-jobs-list-head .billing-queue-search{width:100%}.billing-jobs-table-wrap{overflow-x:auto}.billing-jobs-table{min-width:900px}}

@media(max-width:980px){
  .jobs-v393-summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
  .jobs-v393-summary-item:nth-child(4n){border-right:1px solid #e7edf6}
  .jobs-v393-summary-item:nth-child(2n){border-right:0}
  .jobs-v393-summary-item:nth-last-child(-n+4){border-bottom:1px solid #e7edf6}
  .jobs-v393-summary-item:nth-last-child(-n+2){border-bottom:0}
  .jobs-v393-detail-grid{grid-template-columns:1fr}
  .jobs-v393-process-form{grid-template-columns:1fr}
  .jobs-v393-process-form .wide{grid-column:auto}
}

.jobs-v393-attachment{margin-top:14px}.jobs-v393-attachment-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px;border:1px solid #e1e8f3;border-radius:12px;background:#fbfdff}.jobs-v393-attachment-row span{display:block;color:#667085;font-size:12px;font-weight:800;margin-bottom:4px}.jobs-v393-attachment-row b{display:block;color:#173f83;font-size:14px;overflow-wrap:anywhere}.jobs-v390-queue-guide{display:flex;align-items:center;justify-content:space-between;gap:16px;margin:0 0 14px;padding:12px 15px;border:1px solid #d9e6fa;border-radius:12px;background:#f7faff}.jobs-v390-queue-guide div{display:flex;align-items:center;gap:10px;min-width:0}.jobs-v390-queue-guide b{color:#174f9e;font-size:12px;white-space:nowrap}.jobs-v390-queue-guide span{color:#60708c;font-size:11px;font-weight:700}.jobs-v390-sort-chip{display:inline-flex!important;align-items:center;justify-content:center;padding:6px 10px;border-radius:999px;background:#e8f1ff;color:#1768d7!important;font-size:10px!important;font-weight:900!important;white-space:nowrap}.jobs-v394-type{display:inline-flex;align-items:center;padding:3px 7px;border-radius:999px;font-size:8px;font-weight:900;white-space:nowrap}.jobs-v394-type-job{background:#eaf2ff;color:#1768d7}.jobs-v394-type-quotation{background:#fff2d8;color:#a85d00}.jobs-v394-type-backjob{background:#efeaff;color:#6842b8}
.jobs-v390-latest-row{background:#fbfdff}.jobs-v390-latest-row td:first-child{box-shadow:inset 3px 0 0 #1768d7}.jobs-v390-job-line{display:flex;align-items:center;gap:7px;flex-wrap:wrap}.jobs-v390-latest-tag{display:inline-flex;align-items:center;padding:3px 6px;border-radius:999px;background:#eaf2ff;color:#1768d7;font-size:8px;font-weight:900;letter-spacing:.2px}.jobs-v390-submitted{color:#1768d7!important;font-weight:800!important}.jobs-v390-route{color:#667085!important;font-weight:800!important}@media(max-width:760px){.jobs-v390-queue-guide{align-items:flex-start;flex-direction:column}.jobs-v390-queue-guide div{align-items:flex-start;flex-direction:column;gap:4px}}
.qtn-category-correction-row{padding:12px;border:1px solid #dbe7f7;border-radius:12px;background:#f8fbff}.qtn-category-correction-row select{width:100%}.smart-return-reason{margin-top:12px;padding:10px 12px;border:1px solid #f5c88d;border-radius:10px;background:#fff8ed;display:grid;gap:4px}.smart-return-reason b{font-size:12px;color:#7a4b00}.smart-return-reason span{font-size:12px;color:#526581;line-height:1.45}.qtn-correction-card{align-items:start}.qtn-correction-form{align-items:start}.qtn-correction-form>div{min-width:0}.qtn-correction-form input,.qtn-correction-form select,.qtn-correction-form textarea{width:100%;min-width:0}.qtn-correction-form textarea{min-height:96px}.qtn-correction-section-head{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;padding:0 0 9px;border-bottom:1px solid #e4ebf6;margin-top:3px}.qtn-correction-section-head strong{font-size:14px;color:#174a8b}.qtn-correction-section-head span{font-size:11px;color:#6b7a90;font-weight:700;text-align:right}.qtn-correction-items{display:grid;gap:12px}.qtn-correction-item{min-width:0;padding:15px;border:1px solid #dbe7f7;border-radius:13px;background:#f8fbff;overflow:hidden}.qtn-correction-item-head{display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:10px}.qtn-correction-item-head strong{color:#174a8b;font-size:14px}.qtn-correction-item-head span{font-size:11px;color:#6b7a90}.qtn-service-label{display:block;margin-top:12px!important}.qtn-correction-service-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:8px;margin-top:8px}.qtn-correction-service{display:flex;align-items:center;gap:8px;min-height:38px;padding:8px 10px;border:1px solid #e1e8f3;border-radius:9px;background:#fff;font-size:11px;font-weight:700;color:#344054;line-height:1.3;cursor:pointer;overflow-wrap:anywhere}.qtn-correction-service:hover{border-color:#b7cae8;background:#fbfdff}.qtn-correction-service:has(input:checked){border-color:#7da7e6;background:#edf5ff;color:#174a8b}.qtn-correction-service input{width:15px!important;height:15px;margin:0!important;flex:0 0 auto}.qtn-correction-form .smart-submit{margin-top:2px}.qtn-correction-card .smart-action-copy{position:sticky;top:12px}@media(max-width:1300px){.qtn-correction-card .smart-action-copy{position:static}.qtn-correction-section-head{align-items:flex-start;flex-direction:column}.qtn-correction-section-head span{text-align:left}}@media(max-width:720px){.qtn-correction-service-grid{grid-template-columns:1fr}}
</style>
</head>
<body class="<?php echo trim(($is_manager_oversight ? 'manager-readonly ' : '') . ($jobs_stock_workspace_user ? 'jobs-v390-stock' : '')); ?>">
<?php include "sidebar.php"; ?>
<div class="main">
    <?php if ($jobs_stock_workspace_user && !$jobsDedicatedDetail): ?>
        <?php renderJobsStockWorkspace($conn, $jobs_stock_workspace ?: "overview", $jobs_stock_queue_view ?: "my", $jobs_stock_monitor_view ?: "all", $mode, $jobRows, $jobsSmartPageInfo, $jobsSmartState, $BRANCHES, $JOB_STATUSES, $is_quotation_view, $is_backjob_view, $is_billing, $is_branch, $branch, $JOB_CATEGORIES, $JOB_SOURCES, $OCAMPOS_ITEM_CATEGORIES, $GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS, $JOB_SERVICE_OPTIONS, $success, $error, $selectedJob); ?>
    <?php elseif (!$jobsDedicatedDetail): ?>
    <div class="topbar">
        <div>
            <h1><?php echo $is_manager_oversight ? ($is_quotation_view ? "Quotation Monitoring" : ($is_backjob_view ? "BackJobs Monitoring" : "Jobs Monitoring")) : ($is_branch ? h(jobsBranchLabel($branch) . " " . $jobs_module_label) : ($is_quotation_view ? "Quotation Monitoring" : ($is_billing ? ($is_backjob_view ? "BackJobs Billing" : "Jobs Billing") : $jobs_module_label))); ?></h1>
            <p>
                <?php if ($is_quotation_view): ?>
                    Quotation flow: Draft → SM Review → Branch Client Confirmation → Convert to Job or Close.
                <?php elseif ($is_branch): ?>
                    <?php echo $is_backjob_view ? "Submit and monitor branch customer BackJobs." : "Submit and monitor branch customer jobs."; ?>
                <?php elseif ($is_billing): ?>
                    Check payment details and receipts from all branches.
                <?php elseif ($is_manager_oversight): ?>
                    Read-only management view across all branches, Goldsmith workspaces, statuses, payments, attachments, and activity history.
                <?php else: ?>
                    <?php echo $is_backjob_view ? "BackJobs workflow with Stock Management, Billing, and Branch client release." : "Jobs workflow with Stock Management, Billing, and Branch client release."; ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="topbar-actions">
            <?php if ($is_manager_oversight): ?><span class="manager-readonly-badge">MANAGER • READ ONLY</span><?php endif; ?>
            <?php if ($is_admin && $mode !== "findings"): ?><a class="btn btn-primary" href="jobs_ticketing.php?mode=findings">Branch Findings</a><?php endif; ?>
            <span class="pill blue"><?php echo $is_manager_oversight ? "MANAGER" : ($is_branch ? "BRANCH" : ($is_billing ? "BILLING" : "STOCK MANAGEMENT")); ?></span>
            <span class="pill <?php echo ($is_backjob_view || $is_quotation_view) ? "orange" : "gray"; ?>"><?php echo h($is_quotation_view ? "QUOTATIONS" : ($is_backjob_view ? "BACKJOBS" : "JOB TICKETS")); ?></span>
            <span class="pill gray"><?php echo h($is_branch ? jobsBranchLabel($branch) : ($full_name ?: $email)); ?></span>
        </div>
    </div>
    <?php else: ?>
        <div class="jobs-dedicated-nav">
            <a class="jobs-dedicated-back" href="<?php echo h($jobsDedicatedBackUrl); ?>">← <?php echo h($jobsDedicatedBackLabel); ?></a>
        </div>
    <?php endif; ?>

    <?php if ((!$jobs_stock_workspace_user || $jobsDedicatedDetail) && $success): ?><div class="message"><?php echo h($success); ?></div><?php endif; ?>
    <?php if ((!$jobs_stock_workspace_user || $jobsDedicatedDetail) && $error): ?><div class="error"><?php echo h($error); ?></div><?php endif; ?>

    <?php if (!$jobs_stock_workspace_user && !$jobsDedicatedDetail): ?>
    <?php if ($billingLastApproval): ?>
        <div class="billing-undo-banner <?php echo $billingLastApprovalBlockedReason !== "" ? "blocked" : ""; ?>">
            <div class="billing-undo-copy">
                <span class="billing-undo-check">✓</span>
                <div>
                    <b><?php echo h(jobsBillingApprovalTypeLabel($billingLastApproval["approval_type"] ?? "")); ?> saved</b>
                    <small><?php echo h(($billingLastApproval["job_no"] ?? "") ?: "Job"); ?> • Quick Undo is available for 5 minutes. Reason will be saved in History.</small>
                </div>
            </div>
            <?php if ($billingLastApprovalBlockedReason === ""): ?>
                <details class="billing-undo-details">
                    <summary>Undo</summary>
                    <form method="POST" class="billing-undo-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="billing_undo_approval">
                        <input type="hidden" name="approval_id" value="<?php echo intval($billingLastApproval["id"] ?? 0); ?>">
                        <div>
                            <label>Why are you undoing this approval?</label>
                            <select name="undo_reason" required>
                                <option value="">Select reason</option>
                                <?php foreach ($billingUndoReasonOptions as $undoCode => $undoLabel): ?>
                                    <option value="<?php echo h($undoCode); ?>"><?php echo h($undoLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label>Remark <span class="field-helper">(required for Other)</span></label>
                            <input type="text" name="undo_remarks" maxlength="500" placeholder="Short note, if needed">
                        </div>
                        <button class="btn btn-light billing-undo-submit" type="submit">Undo Approval</button>
                    </form>
                </details>
            <?php else: ?>
                <small class="billing-undo-blocked">Cannot reopen — <?php echo h($billingLastApprovalBlockedReason); ?></small>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="cards">
        <?php if ($is_branch && !$is_quotation_view): ?>
            <div class="stat-card"><h3>Ready for Release</h3><p><?php echo intval($branchReceiveActionCount); ?></p><small>Billing-cleared records</small></div>
            <div class="stat-card"><h3>Released Today</h3><p><?php echo intval($branchReleasedTodayCount); ?></p><small>Confirmed by your branch</small></div>
            <div class="stat-card"><h3>Payment Actions</h3><p><?php echo intval($branchPaymentActionCount + $branchFullPaymentFixCount + $branchNoChargeFixCount); ?></p><small>Payment or correction needed</small></div>
            <div class="stat-card"><h3>Completed This Month</h3><p><?php echo intval($branchCompletedMonthCount); ?></p><small>Released to clients</small></div>
        <?php else: ?>
            <?php if ($is_billing && !$is_quotation_view): ?>
                <a class="stat-card billing-stat-link billing-focus-card" href="<?php echo h(jobsModeUrl("billing", $is_backjob_view, "task=payment")); ?>"><h3>Payment Checks</h3><p><?php echo intval($regularPaymentPendingCount); ?></p><small>Needs Billing review</small></a>
                <a class="stat-card billing-stat-link second-payment-focus-card" href="<?php echo h(jobsModeUrl("billing", $is_backjob_view, "task=second")); ?>"><h3>Second Payments</h3><p><?php echo intval($secondPaymentPendingCount); ?></p><small>New branch payment proof</small></a>
                <a class="stat-card billing-stat-link no-charge-focus-card" href="<?php echo h(jobsModeUrl("billing", $is_backjob_view, "task=no_charge")); ?>"><h3>No Charge Checks</h3><p><?php echo intval($noChargePendingCount); ?></p><small>Confirm reason or decline</small></a>
                <a class="stat-card billing-stat-link" href="<?php echo h(jobsModeUrl("all_active", $is_backjob_view)); ?>"><h3>For Branch Release</h3><p><?php echo intval($forReceiveJobs); ?></p><small>Billing-cleared jobs</small></a>
                <a class="stat-card billing-stat-link" href="<?php echo h(jobsModeUrl("billing_done", $is_backjob_view)); ?>"><h3>Completed</h3><p><?php echo intval($completedJobs); ?></p><small>Released to client</small></a>
            <?php else: ?>
                <div class="stat-card"><h3><?php echo $is_quotation_view ? "Total Quotations" : ($is_backjob_view ? "Total BackJobs" : "Total Jobs"); ?></h3><p><?php echo intval($totalJobs); ?></p><small><?php echo $is_branch ? "Your branch" : "All branches"; ?></small></div>
                <div class="stat-card"><h3><?php echo $is_quotation_view ? "Draft" : "Goldsmith Progress"; ?></h3><p><?php echo intval($pendingJobs); ?></p><small><?php echo $is_quotation_view ? "Saved, not yet sent" : "Selected Goldsmith queue"; ?></small></div>
                <div class="stat-card"><h3><?php echo $is_quotation_view ? "Quotation Review" : "Billing Check"; ?></h3><p><?php echo intval($is_quotation_view ? $billingJobs : $billingJobs); ?></p><small><?php echo $is_quotation_view ? "Stock Control action" : "Needs billing check"; ?></small></div>
                <div class="stat-card"><h3><?php echo $is_quotation_view ? "Quotation Declined" : "For Branch Release"; ?></h3><p><?php echo intval($is_quotation_view ? $auditJobs : $forReceiveJobs); ?></p><small><?php echo $is_quotation_view ? "Needs branch update" : "Billing-cleared jobs"; ?></small></div>
                <div class="stat-card"><h3><?php echo $is_quotation_view ? "Ready to Convert" : "Completed"; ?></h3><p><?php echo intval($is_quotation_view ? $forReceiveJobs : $completedJobs); ?></p><small><?php echo $is_quotation_view ? "Branch action" : "Released to client"; ?></small></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php renderJobsTabs($mode, $is_branch, $is_billing, $is_audit, $is_sm, $is_admin, $is_backjob_view, $backjob_status_filter, $backjobStatusOptions, $is_quotation_view); ?>

    <?php if ($is_billing && !$is_admin && !$is_sm && !$is_quotation_view && $mode === "billing" && $billingTaskFilter !== ""): ?>
        <?php $billingFilterLabels = ["payment" => "Payment Checks", "second" => "Second Payments", "no_charge" => "No Charge Checks"]; ?>
        <div class="billing-filter-note"><span>Showing: <b><?php echo h($billingFilterLabels[$billingTaskFilter] ?? "Needs Action"); ?></b></span><a href="<?php echo h(jobsModeUrl("billing", $is_backjob_view)); ?>">Show all pending</a></div>
    <?php endif; ?>

    <?php if ($is_branch && !$is_quotation_view && $branchPaymentActionCount > 0): ?>
        <div class="branch-payment-alert">
            <div>
                <span class="pill orange">Payment Action Needed</span>
                <h3><?php echo intval($branchPaymentActionCount); ?> <?php echo $is_backjob_view ? "BackJob" : "Job"; ?><?php echo intval($branchPaymentActionCount) === 1 ? "" : "s"; ?> waiting for remaining payment</h3>
                <p>Open the Job, collect the remaining balance from the client, then use <b>Add Payment Update</b>. Billing must confirm the payment before the next release step.</p>
            </div>
            <a class="btn btn-primary" href="<?php echo h(jobsModeUrl("my_jobs", $is_backjob_view)); ?>">View <?php echo $is_backjob_view ? "BackJobs" : "Jobs"; ?></a>
        </div>
    <?php endif; ?>


    <?php if ($is_branch && !$is_quotation_view && $branchFullPaymentFixCount > 0): ?>
        <div class="branch-payment-alert payment-fix-alert">
            <div>
                <span class="pill red">Payment Needs Fix</span>
                <h3><?php echo intval($branchFullPaymentFixCount); ?> Fully Paid record<?php echo intval($branchFullPaymentFixCount) === 1 ? "" : "s"; ?> returned by Billing</h3>
                <p>Open the record, replace the invoice or receipt, then resend. Other Job details stay unchanged.</p>
            </div>
            <a class="btn btn-primary payment-fix-link" href="<?php echo h($branchFullPaymentFixUrl); ?>">Fix Payment</a>
        </div>
    <?php endif; ?>

    <?php if ($is_branch && !$is_quotation_view && $branchReceiveActionCount > 0): ?>
        <div class="branch-payment-alert branch-receive-alert">
            <div>
                <span class="pill green">For Client Release</span>
                <h3><?php echo intval($branchReceiveActionCount); ?> <?php echo $is_backjob_view ? "BackJob" : "Job"; ?><?php echo intval($branchReceiveActionCount) === 1 ? "" : "s"; ?> ready for client release</h3>
                <p>Billing is complete and the balance is clear. Review the auto-filled details, then confirm release.</p>
            </div>
            <a class="btn btn-primary" href="<?php echo h(jobsModeUrl("for_receive", $is_backjob_view)); ?>">Open Client Release</a>
        </div>
    <?php endif; ?>

    <?php if ($mode === "findings" && $findingsData): ?>
        <?php renderJobsFindings($findingsData); ?>
    <?php elseif ($mode === "submit"): ?>
        <?php renderJobForm($is_branch, $branch, $BRANCHES, $JOB_CATEGORIES, $JOB_SOURCES, $OCAMPOS_ITEM_CATEGORIES, $GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS, $JOB_SERVICE_OPTIONS, $is_backjob_view, $is_quotation_view); ?>
    <?php elseif ($mode === "reports"): ?>
        <?php renderJobsReports($conn, $is_backjob_view); ?>
    <?php elseif ($mode === "history"): ?>
        <?php renderJobsHistory($historyRows); ?>
    <?php elseif ($mode === "payment_updates"): ?>
        <?php renderPaymentUpdatesTable($paymentUpdateRows, $is_backjob_view); ?>
    <?php elseif ($is_billing && !$is_admin && !$is_sm && !$is_quotation_view && $mode === "billing"): ?>
        <?php renderBillingActionQueue($jobRows, 0, $is_backjob_view, $is_quotation_view); ?>
    <?php else: ?>
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2><?php
                        if ($is_quotation_view && $mode === "pending") echo "Quotation Review";
                        elseif ($is_quotation_view && $mode === "in_progress") echo "Approved Quotations";
                        elseif ($is_quotation_view && $mode === "completed") echo "Closed / Converted Quotations";
                        elseif ($is_quotation_view && $mode === "for_receive") echo "Ready to Convert";
                        elseif ($is_quotation_view && $mode === "my_jobs") echo "Active Quotations";
                        elseif ($is_quotation_view) echo "Quotation Queue";
                        elseif ($mode === "all_active") echo ($is_backjob_view ? "All Active BackJobs" : "All Active Jobs");
                        elseif ($mode === "pending") echo ($is_backjob_view ? "BackJobs for Goldsmith" : "Jobs for Goldsmith");
                        elseif ($mode === "in_progress") echo ($is_backjob_view ? "BackJobs Goldsmith Progress" : "Goldsmith Progress");
                        elseif ($mode === "billing_flow" || $mode === "billing") echo "Payments to Check";
                        elseif ($mode === "billing_done") echo "Billing Done";
                        elseif ($mode === "for_branch_receive") echo "Billing / Branch Release";
                        elseif ($mode === "for_receive") echo "Ready for Client Release";
                        elseif ($mode === "completed") echo ($is_backjob_view ? "Completed BackJobs" : "Completed Jobs");
                        elseif ($mode === "cancelled") echo ($is_backjob_view ? "Cancelled BackJobs" : "Cancelled Jobs");
                        elseif ($mode === "my_jobs") echo ($is_backjob_view ? "Active BackJobs" : "Active Jobs");
                        elseif ($mode === "dashboard" && $is_manager_oversight) echo ($is_backjob_view ? "All BackJobs" : "All Jobs");
                        else echo "Jobs Dashboard Queue";
                    ?></h2>
                    <p><?php
                        if ($mode === "all_active" && $is_billing) {
                            echo "Monitoring view for all originating branches. Billing actions remain in For Billing Check.";
                        } else {
                            echo $is_quotation_view ? "Quotation records stay tracked even after conversion to Job." : ($is_backjob_view ? "BackJobs records based on your selected workspace and status filter." : "Jobs records based on your selected workspace.");
                        }
                    ?><?php if ($is_backjob_view && $backjob_status_filter !== ""): ?> <b>Filtered:</b> <?php echo h($backjobStatusOptions[$backjob_status_filter] ?? $backjob_status_filter); ?><?php endif; ?></p>
                </div>
                <?php if ($is_branch || $is_sm || $is_admin): ?>
                    <a class="btn btn-primary" href="<?php echo h(jobsModeUrl("submit", $is_backjob_view, "", $is_quotation_view)); ?>">+ <?php echo $is_quotation_view ? "Create Quotation" : ($is_backjob_view ? "Submit BackJob" : "Submit Job Ticket"); ?></a>
                <?php endif; ?>
            </div>

            <?php if ($jobsSmartEnabled): ?>
                <?php renderJobsSmartFilters($jobsSmartState, $is_branch, $BRANCHES, $JOB_STATUSES, $is_quotation_view, $mode, $is_backjob_view, $backjob_status_filter, $backjobStatusOptions); ?>
                <?php renderJobsSmartMeta($jobsSmartPageInfo); ?>
            <?php endif; ?>
            <?php renderJobsTable($jobRows, $is_branch, $is_backjob_view, $is_quotation_view, $is_billing); ?>
            <?php if ($jobsSmartEnabled): ?><?php renderJobsSmartPagination($jobsSmartPageInfo); ?><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($selectedJob && !($is_billing && !$is_admin && !$is_sm && !$is_quotation_view && $mode === "billing")): ?>
        <?php renderJobDetails($conn, $selectedJob, $is_sm, $is_admin, $is_billing, $is_audit, $is_branch, $branch, $JOB_STATUSES, $PROCESS_GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS, $OCAMPOS_ITEM_CATEGORIES, $JOB_SERVICE_OPTIONS); ?>
    <?php endif; ?>
    <?php elseif ($jobsDedicatedDetail): ?>
        <div class="jobs-dedicated-detail">
            <?php renderJobDetails($conn, $selectedJob, $is_sm, $is_admin, $is_billing, $is_audit, $is_branch, $branch, $JOB_STATUSES, $PROCESS_GOLDSMITH_OPTIONS, $PAYMENT_STATUS_OPTIONS, $OCAMPOS_ITEM_CATEGORIES, $JOB_SERVICE_OPTIONS); ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($is_branch && !$is_quotation_view): ?>
<div class="job-release-overlay" data-release-overlay hidden></div>
<aside class="job-release-drawer" data-release-drawer aria-hidden="true" aria-labelledby="releaseDrawerTitle">
    <div class="release-drawer-head">
        <div><span class="pill green">Ready to Release</span><h2 id="releaseDrawerTitle">Release to Client</h2></div>
        <button type="button" class="release-drawer-close" data-close-release-drawer aria-label="Close">&times;</button>
    </div>
    <p class="release-drawer-note">All details are auto-filled from the original ticket. No additional typing is required.</p>
    <div class="release-drawer-details">
        <div><span>Job No.</span><b data-release-job-no>-</b></div>
        <div><span>Client</span><b data-release-client>-</b></div>
        <div><span>Contact</span><b data-release-contact>-</b></div>
        <div><span>Item / Service</span><b data-release-service>-</b></div>
        <div><span>Final Amount</span><b>₱<span data-release-amount>0.00</span></b></div>
        <div><span>Payment Status</span><b data-release-payment>-</b></div>
        <div><span>Billing Completed</span><b data-release-billing-date>-</b></div>
        <div><span>Branch</span><b data-release-branch>-</b></div>
    </div>
    <div class="release-ready-callout"><b>Ready for client release</b><span>Payment is settled and Billing is complete.</span></div>
    <form method="POST" class="release-drawer-form" data-release-form>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="branch_release">
        <input type="hidden" name="job_id" value="" data-release-job-id>
        <button type="button" class="btn btn-light" data-close-release-drawer>Cancel</button>
        <button type="submit" class="btn btn-primary">Confirm Release</button>
    </form>
</aside>
<?php endif; ?>

<script>
(function () {
    var jobServiceOptions = <?php echo json_encode($JOB_SERVICE_OPTIONS); ?>;
    var itemCategoryOptions = <?php echo json_encode($OCAMPOS_ITEM_CATEGORIES); ?>;

    // PATCH 296: friendly Quotation cancellation dialog. The destructive action is
    // visible to authorized users but still requires an explicit confirmation.
    (function initQuotationCancelDialog() {
        var modal = document.querySelector("[data-qtn-cancel-modal]");
        if (!modal) return;
        var openers = document.querySelectorAll("[data-qtn-cancel-open]");
        var closers = modal.querySelectorAll("[data-qtn-cancel-close]");
        var reason = modal.querySelector("[data-qtn-cancel-reason]");
        var cancelForm = modal.querySelector("[data-qtn-cancel-form]");
        var submitButton = modal.querySelector("[data-qtn-cancel-submit]");

        function openModal() {
            modal.hidden = false;
            document.body.classList.add("qtn-cancel-open");
            window.setTimeout(function () { if (reason) reason.focus(); }, 0);
        }
        function closeModal() {
            modal.hidden = true;
            document.body.classList.remove("qtn-cancel-open");
        }
        openers.forEach(function (button) { button.addEventListener("click", openModal); });
        closers.forEach(function (button) { button.addEventListener("click", closeModal); });
        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape" && !modal.hidden) closeModal();
        });
        if (cancelForm) {
            cancelForm.addEventListener("submit", function () {
                if (!submitButton) return;
                submitButton.disabled = true;
                submitButton.textContent = "Cancelling...";
            });
        }
    })();

    function updateQuotationMode() {
        var panel = document.querySelector("[data-quotation-default]");
        if (!panel) return;
        var sourceSelect = panel.querySelector("[data-source-select]");
        var ticketType = panel.querySelector("[data-ticket-type-field]");
        var priceLabel = panel.querySelector("[data-price-label]");
        var priceField = panel.querySelector("[data-final-amount]");
        var isBackJob = ticketType && ticketType.value === "backjob";
        var isQuotation = !isBackJob && (panel.getAttribute("data-quotation-default") === "1" || (sourceSelect && String(sourceSelect.value).toUpperCase() === "QUOTATION"));

        panel.classList.toggle("is-quotation", isQuotation);
        if (ticketType) ticketType.value = isQuotation ? "quotation" : (ticketType.value === "backjob" ? "backjob" : "job");
        if (priceLabel) priceLabel.textContent = isQuotation ? "Estimated Quotation Price" : "Estimated / Final Amount";
        if (priceField) {
            priceField.required = !!isBackJob;
            if (isQuotation && typeof priceField.setCustomValidity === "function") priceField.setCustomValidity("");
        }

        panel.querySelectorAll("[data-hide-for-quotation] input, [data-hide-for-quotation] select").forEach(function (field) {
            if (field.hasAttribute("data-required-when-visible")) {
                field.required = !isQuotation;
            }
            if (isQuotation) {
                if (field.tagName === "SELECT") field.selectedIndex = 0;
                else field.value = "";
            }
        });
    }

    function keepDigitsOnly(input) {
        if (!input) return;
        var previous = input.value;
        var cleaned = previous.replace(/\D+/g, "");
        if (previous !== cleaned) {
            var position = input.selectionStart || cleaned.length;
            input.value = cleaned;
            try {
                input.setSelectionRange(Math.max(0, position - 1), Math.max(0, position - 1));
            } catch (e) {}
        }
    }

    function clampQuantity(value) {
        var qty = parseInt(value || "1", 10);
        if (!qty || qty < 1) qty = 1;
        if (qty > 50) qty = 50;
        return qty;
    }

    function buildSelectOption(value, selectedValue) {
        var option = document.createElement("option");
        option.value = value;
        option.textContent = value;
        if (value === selectedValue) option.selected = true;
        return option;
    }

    function getJobServiceItemState(rowsWrap) {
        if (!rowsWrap) return [];
        return Array.prototype.slice.call(rowsWrap.querySelectorAll("[data-job-service-item]")).map(function (itemCard) {
            var categorySelect = itemCard.querySelector("select[name='job_service_categories[]']");
            var services = Array.prototype.slice.call(itemCard.querySelectorAll("select[data-job-service-select]")).map(function (select) {
                return select.value;
            }).filter(Boolean);
            return {
                category: categorySelect ? categorySelect.value : "",
                services: services.length ? services : [""]
            };
        });
    }

    function updateItemServiceCount(itemCard) {
        if (!itemCard) return;
        var serviceEntries = itemCard.querySelectorAll("[data-job-service-entry]");
        var countLabel = itemCard.querySelector("[data-item-service-count]");
        if (countLabel) {
            countLabel.textContent = serviceEntries.length + " service" + (serviceEntries.length === 1 ? "" : "s");
        }
        Array.prototype.slice.call(itemCard.querySelectorAll("[data-remove-job-service]")).forEach(function (button) {
            button.disabled = serviceEntries.length <= 1;
            button.setAttribute("aria-disabled", button.disabled ? "true" : "false");
        });
    }

    function updateServiceSummary(builder) {
        if (!builder) return;

        var serviceSelects = Array.prototype.slice.call(builder.querySelectorAll("select[data-job-service-select]"));
        var categorySelects = Array.prototype.slice.call(builder.querySelectorAll("select[name='job_service_categories[]']"));
        var summaryTarget = builder.querySelector("[data-job-service-summary]");
        var hiddenSummary = document.querySelector("[data-job-services-summary-value]");
        var values = serviceSelects.map(function (select) { return select.value; }).filter(Boolean);
        var counts = {};
        var order = [];
        var categoryCounts = {};
        var categoryOrder = [];

        values.forEach(function (value) {
            if (!counts[value]) {
                counts[value] = 0;
                order.push(value);
            }
            counts[value]++;
        });

        categorySelects.forEach(function (select) {
            var value = select.value;
            if (!value) return;
            if (!categoryCounts[value]) {
                categoryCounts[value] = 0;
                categoryOrder.push(value);
            }
            categoryCounts[value]++;
        });

        var summary = order.map(function (value) {
            return value + " (" + counts[value] + ")";
        }).join(", ");
        var categorySummary = categoryOrder.map(function (value) {
            return value + " (" + categoryCounts[value] + ")";
        }).join(", ");

        if (summaryTarget) summaryTarget.textContent = summary ? (categorySummary ? categorySummary + " • " + summary : summary) : "Select item category and services";
        if (hiddenSummary) hiddenSummary.value = summary;
    }

    function createJobServiceEntry(builder, itemCard, itemIndex, selectedValue) {
        var entry = document.createElement("div");
        entry.className = "job-service-entry";
        entry.setAttribute("data-job-service-entry", "");

        var serviceSelect = document.createElement("select");
        serviceSelect.name = "job_services[" + itemIndex + "][]";
        serviceSelect.required = true;
        serviceSelect.autocomplete = "off";
        serviceSelect.setAttribute("data-job-service-select", "");
        serviceSelect.setAttribute("aria-label", "Item " + (itemIndex + 1) + " job service");

        var emptyOption = document.createElement("option");
        emptyOption.value = "";
        emptyOption.textContent = "Select Job Service";
        serviceSelect.appendChild(emptyOption);

        jobServiceOptions.forEach(function (optionValue) {
            serviceSelect.appendChild(buildSelectOption(optionValue, selectedValue || ""));
        });

        var removeButton = document.createElement("button");
        removeButton.type = "button";
        removeButton.className = "job-service-remove";
        removeButton.setAttribute("data-remove-job-service", "");
        removeButton.setAttribute("aria-label", "Remove service from Item " + (itemIndex + 1));
        removeButton.title = "Remove service";
        removeButton.textContent = "×";

        serviceSelect.addEventListener("change", function () {
            updateServiceSummary(builder);
        });
        removeButton.addEventListener("click", function () {
            var entries = itemCard.querySelectorAll("[data-job-service-entry]");
            if (entries.length <= 1) return;
            entry.remove();
            updateItemServiceCount(itemCard);
            updateServiceSummary(builder);
        });

        entry.appendChild(serviceSelect);
        entry.appendChild(removeButton);
        return entry;
    }

    function renderJobServiceRows() {
        var builder = document.querySelector("[data-job-service-builder]");
        if (!builder) return;

        var qtyInput = document.querySelector("[data-item-quantity]");
        if (qtyInput) keepDigitsOnly(qtyInput);

        var qty = clampQuantity(qtyInput ? qtyInput.value : "1");
        if (qtyInput && qtyInput.value && parseInt(qtyInput.value, 10) > 50) {
            qtyInput.value = "50";
        }

        var rowsWrap = builder.querySelector("[data-job-service-rows]");
        var countLabel = builder.querySelector("[data-job-service-count]");
        if (!rowsWrap) return;

        var previousItems = getJobServiceItemState(rowsWrap);
        rowsWrap.innerHTML = "";

        for (var index = 0; index < qty; index++) {
            var previousItem = previousItems[index] || { category: "", services: [""] };
            var itemCard = document.createElement("div");
            itemCard.className = "job-service-row";
            itemCard.setAttribute("data-job-service-item", "");
            itemCard.setAttribute("data-item-index", String(index));

            var itemHead = document.createElement("div");
            itemHead.className = "job-service-item-head";

            var label = document.createElement("label");
            label.textContent = "Item " + (index + 1);

            var serviceCount = document.createElement("span");
            serviceCount.className = "job-service-item-count";
            serviceCount.setAttribute("data-item-service-count", "");

            itemHead.appendChild(label);
            itemHead.appendChild(serviceCount);

            var categorySelect = document.createElement("select");
            categorySelect.name = "job_service_categories[]";
            categorySelect.className = "job-service-category";
            categorySelect.required = true;
            categorySelect.autocomplete = "off";
            categorySelect.setAttribute("aria-label", "Item " + (index + 1) + " category");

            var categoryEmptyOption = document.createElement("option");
            categoryEmptyOption.value = "";
            categoryEmptyOption.textContent = "Select Item Category";
            categorySelect.appendChild(categoryEmptyOption);

            itemCategoryOptions.forEach(function (optionValue) {
                categorySelect.appendChild(buildSelectOption(optionValue, previousItem.category || ""));
            });

            var serviceList = document.createElement("div");
            serviceList.className = "job-service-list";
            serviceList.setAttribute("data-job-service-list", "");

            var selectedServices = previousItem.services && previousItem.services.length ? previousItem.services : [""];
            selectedServices.forEach(function (selectedService) {
                serviceList.appendChild(createJobServiceEntry(builder, itemCard, index, selectedService));
            });

            var addServiceButton = document.createElement("button");
            addServiceButton.type = "button";
            addServiceButton.className = "job-service-add";
            addServiceButton.textContent = "+ Add Service to Item " + (index + 1);
            addServiceButton.addEventListener("click", function (currentCard, currentList, currentIndex) {
                return function () {
                    currentList.appendChild(createJobServiceEntry(builder, currentCard, currentIndex, ""));
                    updateItemServiceCount(currentCard);
                    updateServiceSummary(builder);
                    var selects = currentList.querySelectorAll("select[data-job-service-select]");
                    var newest = selects[selects.length - 1];
                    if (newest) newest.focus();
                };
            }(itemCard, serviceList, index));

            categorySelect.addEventListener("change", function () {
                updateServiceSummary(builder);
            });

            itemCard.appendChild(itemHead);
            itemCard.appendChild(categorySelect);
            itemCard.appendChild(serviceList);
            itemCard.appendChild(addServiceButton);
            rowsWrap.appendChild(itemCard);
            updateItemServiceCount(itemCard);
        }

        if (countLabel) {
            countLabel.textContent = qty + " item" + (qty === 1 ? "" : "s");
        }

        updateServiceSummary(builder);
    }

    function updateBackJobChargeUI(form) {
        if (!form || !form.hasAttribute("data-backjob-charge-form")) return false;

        var selectedCharge = form.querySelector("[data-backjob-charge]:checked");
        var chargeType = selectedCharge ? String(selectedCharge.value || "").toUpperCase() : "WITH_CHARGE";
        var withoutCharge = chargeType === "WITHOUT_CHARGE";
        var finalField = form.querySelector("[data-final-amount]");
        var paidField = form.querySelector("[data-paid-amount]");
        var balanceField = form.querySelector("[data-balance-amount]");
        var statusField = form.querySelector("[data-payment-status]");
        var invoiceField = form.querySelector("[data-backjob-invoice]");
        var reasonField = form.querySelector("[data-backjob-no-charge-reason]");
        var noteField = form.querySelector("[data-backjob-no-charge-note-field]");
        var proofWrap = form.querySelector("[data-backjob-payment-proof]");
        var proofField = form.querySelector("[data-backjob-proof]");
        var proofHelper = form.querySelector("[data-backjob-proof-helper]");
        var preview = form.querySelector("[data-backjob-payment-preview]");
        var finalAmount = finalField ? Math.max(0, parseFloat(finalField.value || "0") || 0) : 0;
        var paidAmount = paidField ? Math.max(0, parseFloat(paidField.value || "0") || 0) : 0;

        form.querySelectorAll("[data-backjob-with-charge]").forEach(function (node) {
            node.hidden = withoutCharge;
        });
        form.querySelectorAll("[data-backjob-no-charge]").forEach(function (node) {
            node.hidden = !withoutCharge;
        });

        if (withoutCharge) {
            if (paidField) {
                paidField.setCustomValidity("");
                paidField.value = "0.00";
                paidField.disabled = true;
                paidField.required = false;
            }
            if (balanceField) {
                balanceField.value = "0.00";
                balanceField.disabled = true;
            }
            if (invoiceField) {
                invoiceField.value = "";
                invoiceField.disabled = true;
                invoiceField.required = false;
            }
            if (statusField) statusField.value = "NO CHARGE / WARRANTY";
            if (reasonField) {
                reasonField.disabled = false;
                reasonField.required = true;
            }
            var showNote = reasonField && String(reasonField.value || "").toUpperCase() === "OTHER";
            form.querySelectorAll("[data-backjob-no-charge-note]").forEach(function (node) {
                node.hidden = !showNote;
            });
            if (noteField) {
                noteField.disabled = !showNote;
                noteField.required = !!showNote;
                if (!showNote) noteField.value = "";
            }
            // PATCH 216: the BackJob attachment remains visible and required even without charge.
            if (proofWrap) proofWrap.hidden = false;
            if (proofField) {
                proofField.disabled = false;
                proofField.required = true;
            }
            if (proofHelper) {
                proofHelper.textContent = "Required. Attach the item photo, previous job record, receipt, or other supporting document.";
            }
            if (preview) preview.textContent = "No Charge";
            return true;
        }

        if (paidField) {
            paidField.disabled = false;
            paidField.required = false;
        }
        if (balanceField) balanceField.disabled = false;
        if (invoiceField) {
            invoiceField.disabled = false;
            invoiceField.required = true;
        }
        if (reasonField) {
            reasonField.disabled = true;
            reasonField.required = false;
            reasonField.value = "";
        }
        if (noteField) {
            noteField.disabled = true;
            noteField.required = false;
            noteField.value = "";
        }
        form.querySelectorAll("[data-backjob-no-charge-note]").forEach(function (node) {
            node.hidden = true;
        });
        if (proofWrap) proofWrap.hidden = false;
        if (proofField) {
            proofField.disabled = false;
            proofField.required = true;
        }
        if (proofHelper) {
            proofHelper.textContent = paidAmount > 0
                ? "Required. Attach the BackJob supporting file or payment proof."
                : "Required. Attach the item photo, previous job record, or other supporting document.";
        }

        var balance = Math.max(0, finalAmount - paidAmount);
        var paymentStatus = "PENDING PAYMENT";
        var overpaid = finalAmount > 0 && paidAmount > finalAmount;
        if (paidField) {
            paidField.setCustomValidity(overpaid ? "Paid Amount cannot exceed the Estimated / Final Amount." : "");
        }
        if (overpaid) {
            paymentStatus = "";
            balance = 0;
        } else if (finalAmount > 0 && paidAmount >= finalAmount) {
            paymentStatus = "FULLY PAID";
            balance = 0;
        } else if (paidAmount > 0) {
            paymentStatus = "PARTIAL PAYMENT";
        }
        if (balanceField) balanceField.value = balance.toFixed(2);
        if (statusField) statusField.value = paymentStatus;
        if (preview) {
            preview.textContent = overpaid
                ? "Check Paid Amount"
                : (paymentStatus === "FULLY PAID"
                    ? "Fully Paid"
                    : (paymentStatus === "PARTIAL PAYMENT" ? "Partial Payment" : "Pending Payment"));
        }
        return true;
    }

    function paymentStatusFromAmounts(finalAmount, paidAmount, paymentRequired) {
        finalAmount = Math.max(0, parseFloat(finalAmount || "0") || 0);
        paidAmount = Math.max(0, parseFloat(paidAmount || "0") || 0);
        var balance = Math.max(0, finalAmount - paidAmount);
        if (finalAmount <= 0 && paidAmount <= 0) return "";
        if (balance <= 0 && finalAmount > 0) return "FULLY PAID";
        return "PARTIAL PAYMENT";
    }

    function isQuotationCreateForm(form) {
        if (!form || !form.querySelector) return false;
        var ticketType = form.querySelector("[data-ticket-type-field]");
        if (ticketType && String(ticketType.value || "").toLowerCase() === "quotation") return true;
        var panel = form.closest ? form.closest("[data-quotation-default]") : null;
        return !!(panel && panel.getAttribute("data-quotation-default") === "1");
    }

    function lockQuotationPaymentFields(form) {
        if (!isQuotationCreateForm(form)) return false;

        form.querySelectorAll("[data-hide-for-quotation] input, [data-hide-for-quotation] select, [data-hide-for-quotation] textarea").forEach(function (field) {
            field.required = false;
            field.disabled = true;
            if (typeof field.setCustomValidity === "function") field.setCustomValidity("");
        });

        var quotationPriceField = form.querySelector("[data-final-amount]");
        if (quotationPriceField) {
            quotationPriceField.required = false;
            if (typeof quotationPriceField.setCustomValidity === "function") quotationPriceField.setCustomValidity("");
        }

        var invoiceField = form.querySelector("[data-payment-invoice]");
        if (invoiceField) {
            invoiceField.required = false;
            invoiceField.disabled = true;
            invoiceField.setCustomValidity("");
        }

        var mainProofField = form.querySelector("[data-main-payment-proof]");
        var mainProofHelper = form.querySelector("[data-main-proof-helper]");
        if (mainProofField) {
            mainProofField.required = false;
            mainProofField.setCustomValidity("");
        }
        if (mainProofHelper) mainProofHelper.textContent = "Optional supporting photo or document.";

        form.querySelectorAll("[data-payment-invoice-required]").forEach(function (node) {
            node.hidden = true;
        });

        return true;
    }

    function updatePaymentFoundation(form, triggerField) {
        if (!form) return;
        if (lockQuotationPaymentFields(form)) return;
        if (updateBackJobChargeUI(form)) return;
        var finalField = form.querySelector("[data-final-amount]");
        var paidField = form.querySelector("[data-paid-amount]");
        var balanceField = form.querySelector("[data-balance-amount]");
        var requiredField = form.querySelector("[data-payment-required]");
        var statusField = form.querySelector("[data-payment-status]");
        var conversionProofField = form.querySelector("[data-conversion-payment-proof]");
        var mainProofField = form.querySelector("[data-main-payment-proof]");
        var mainProofHelper = form.querySelector("[data-main-proof-helper]");
        var invoiceField = form.querySelector("[data-payment-invoice]");
        var noChargeReasonField = form.querySelector("[data-no-charge-reason]");
        var noChargeNoteField = form.querySelector("[data-no-charge-note-field]");
        var noChargeFieldWraps = form.querySelectorAll("[data-no-charge-fields]");
        var noChargeNoteWraps = form.querySelectorAll("[data-no-charge-note]");
        var finalAmount = finalField ? Math.max(0, parseFloat(finalField.value || "0") || 0) : 0;
        var paidAmount = paidField ? Math.max(0, parseFloat(paidField.value || "0") || 0) : 0;
        var paymentRequired = requiredField ? requiredField.value : "YES";
        var selectedStatus = statusField ? String(statusField.value || "").toUpperCase() : "";
        var statusWasChanged = !!(triggerField && statusField && triggerField === statusField);
        var isNoCharge = selectedStatus === "NO CHARGE / WARRANTY" || selectedStatus === "NO CHARGE" || selectedStatus === "WARRANTY";
        noChargeFieldWraps.forEach(function (node) { node.hidden = !isNoCharge; });
        if (noChargeReasonField) {
            noChargeReasonField.disabled = !isNoCharge;
            noChargeReasonField.required = isNoCharge;
            if (!isNoCharge) noChargeReasonField.value = "";
        }
        var noChargeOther = isNoCharge && noChargeReasonField && String(noChargeReasonField.value || "").toUpperCase() === "OTHER";
        noChargeNoteWraps.forEach(function (node) { node.hidden = !noChargeOther; });
        if (noChargeNoteField) {
            noChargeNoteField.disabled = !noChargeOther;
            noChargeNoteField.required = !!noChargeOther;
            if (!noChargeOther && !isNoCharge) noChargeNoteField.value = "";
        }
        if (conversionProofField) {
            conversionProofField.required = !isNoCharge && (selectedStatus === "PARTIAL PAYMENT" || selectedStatus === "FULLY PAID");
        }
        if (mainProofField && !form.querySelector("[data-backjob-charge]")) {
            mainProofField.required = !isNoCharge && selectedStatus === "FULLY PAID";
            if (mainProofHelper) {
                mainProofHelper.textContent = isNoCharge
                    ? "No payment proof required. Optional supporting document only."
                    : (selectedStatus === "FULLY PAID"
                        ? "Required. Attach the Fully Paid receipt / payment proof."
                        : "Optional supporting photo or payment proof.");
            }
        }
        if (invoiceField) {
            invoiceField.disabled = isNoCharge;
            invoiceField.required = !isNoCharge;
            if (isNoCharge) invoiceField.value = "";
        }
        form.querySelectorAll("[data-payment-invoice-required]").forEach(function (node) {
            node.hidden = isNoCharge;
        });

        if (isNoCharge) {
            paidAmount = 0;
            if (paidField) {
                paidField.value = "0.00";
                paidField.disabled = true;
            }
            if (balanceField) balanceField.value = "0.00";
            return;
        }

        if (String(paymentRequired).toUpperCase() === "NO") {
            paidAmount = 0;
            if (paidField) paidField.value = "0.00";
            if (paidField) paidField.disabled = true;
            if (balanceField) balanceField.value = "0.00";
            if (statusField) statusField.value = "NO CHARGE / WARRANTY";
            return;
        }

        if (paidField) paidField.disabled = false;

        if (selectedStatus === "FULLY PAID" && finalAmount > 0) {
            paidAmount = finalAmount;
            if (paidField) paidField.value = finalAmount.toFixed(2);
            if (balanceField) balanceField.value = "0.00";
            return;
        }

        // UX fix: kapag galing Fully Paid tapos bumalik si user sa Partial/Cancelled,
        // huwag i-force pabalik sa Fully Paid dahil lang equal pa rin ang paid amount sa final amount.
        // Clear the paid amount so Billing/SM can encode the correct amount again.
        if (statusWasChanged && selectedStatus && selectedStatus !== "FULLY PAID" && finalAmount > 0 && paidAmount >= finalAmount) {
            paidAmount = 0;
            if (paidField) paidField.value = "";
        }

        var balance = Math.max(0, finalAmount - paidAmount);
        if (balanceField) balanceField.value = balance.toFixed(2);

        // Only auto-pick status when the user leaves the dropdown on Auto.
        // Manual choices like Partial Payment / For Collection must stay selected.
        if (statusField && !statusField.value) {
            statusField.value = paymentStatusFromAmounts(finalAmount, paidAmount, paymentRequired);
        }
    }


    function removeLegacyMainCategoryField() {
        var targetText = ["DEFAULT", "ITEM", "CATEGORY"].join(" ");
        document.querySelectorAll("label").forEach(function (label) {
            var labelText = String(label.textContent || "").replace(/\s+/g, " ").trim().toUpperCase();
            if (labelText === targetText || labelText === "ITEMS CATEGORY") {
                var wrapper = label.closest(".form-grid > div") || label.closest("div");
                if (wrapper && !wrapper.closest("[data-job-service-builder]") && wrapper.parentNode) {
                    wrapper.classList.add("legacy-main-category-field");
                    wrapper.parentNode.removeChild(wrapper);
                }
            }
        });
        document.querySelectorAll("select[name='item_category'], input[name='item_category']").forEach(function (field) {
            if (field.closest("[data-job-service-builder]")) return;
            var wrapper = field.closest(".form-grid > div") || field.closest("div");
            if (wrapper && wrapper.parentNode) {
                wrapper.classList.add("legacy-main-category-field");
                wrapper.parentNode.removeChild(wrapper);
            }
        });
    }

    function updateStandaloneNoChargeReason(form) {
        if (!form || form.matches("[data-payment-foundation-form]")) return;
        var reasonField = form.querySelector("[data-no-charge-reason]");
        var noteField = form.querySelector("[data-no-charge-note-field]");
        if (!reasonField || !noteField) return;
        var isOther = String(reasonField.value || "").toUpperCase() === "OTHER";
        form.querySelectorAll("[data-no-charge-note]").forEach(function (node) { node.hidden = !isOther; });
        noteField.disabled = !isOther;
        noteField.required = isOther;
        if (!isOther) noteField.value = "";
    }

    document.querySelectorAll("[data-payment-foundation-form]").forEach(function (form) {
        updatePaymentFoundation(form);
    });
    document.querySelectorAll("[data-no-charge-correction-form]").forEach(function (form) {
        updateStandaloneNoChargeReason(form);
    });

    document.addEventListener("change", function (event) {
        if (event.target && event.target.matches("[data-source-select]")) {
            updateQuotationMode();
        }
        var paymentForm = event.target && event.target.closest ? event.target.closest("[data-payment-foundation-form]") : null;
        if (paymentForm) updatePaymentFoundation(paymentForm, event.target);
        if (event.target && event.target.matches("[data-no-charge-reason]")) {
            var noChargeForm = event.target.closest("form");
            if (noChargeForm) updateStandaloneNoChargeReason(noChargeForm);
        }
    });

    document.addEventListener("input", function (event) {
        if (event.target && event.target.matches("[data-numeric-only]")) {
            keepDigitsOnly(event.target);
        }
        if (event.target && event.target.matches("[data-item-quantity]")) {
            renderJobServiceRows();
        }
        var paymentForm = event.target && event.target.closest ? event.target.closest("[data-payment-foundation-form]") : null;
        if (paymentForm) updatePaymentFoundation(paymentForm, event.target);
    });

    document.addEventListener("paste", function (event) {
        if (event.target && event.target.matches("[data-numeric-only]")) {
            window.setTimeout(function () {
                keepDigitsOnly(event.target);
                if (event.target.matches("[data-item-quantity]")) {
                    renderJobServiceRows();
                }
            }, 0);
        }
    });

    document.addEventListener("click", function (event) {
        var submitButton = event.target && event.target.closest ? event.target.closest("[data-quotation-submit-row] button[type='submit']") : null;
        if (!submitButton) return;
        var quotationForm = submitButton.closest("form");
        if (quotationForm) lockQuotationPaymentFields(quotationForm);
    });

    document.addEventListener("submit", function (event) {
        var form = event.target;
        if (!form || !form.querySelectorAll) return;
        form.querySelectorAll("[data-numeric-only]").forEach(keepDigitsOnly);
        if (form.matches("[data-payment-foundation-form]")) updatePaymentFoundation(form);
        renderJobServiceRows();

        if (form.matches("[data-job-create-form]") && isQuotationCreateForm(form)) {
            lockQuotationPaymentFields(form);
            var validationNote = form.querySelector("[data-quotation-validation-note]");
            if (!form.checkValidity()) {
                event.preventDefault();
                if (validationNote) validationNote.hidden = false;
                var firstInvalid = form.querySelector(":invalid");
                if (firstInvalid && !firstInvalid.disabled) {
                    try { firstInvalid.scrollIntoView({ behavior: "smooth", block: "center" }); } catch (e) {}
                    try { firstInvalid.focus({ preventScroll: true }); } catch (e2) { try { firstInvalid.focus(); } catch (e3) {} }
                }
                if (typeof form.reportValidity === "function") form.reportValidity();
                return;
            }
            if (validationNote) validationNote.hidden = true;
        }
    });


    var releaseDrawer = document.querySelector("[data-release-drawer]");
    var releaseOverlay = document.querySelector("[data-release-overlay]");
    function setReleaseText(selector, value) {
        var node = releaseDrawer ? releaseDrawer.querySelector(selector) : null;
        if (node) node.textContent = value || "-";
    }
    function closeReleaseDrawer() {
        if (!releaseDrawer) return;
        releaseDrawer.classList.remove("open");
        releaseDrawer.setAttribute("aria-hidden", "true");
        if (releaseOverlay) releaseOverlay.hidden = true;
        document.body.classList.remove("release-drawer-open");
    }
    function openReleaseDrawer(button) {
        if (!releaseDrawer || !button) return;
        var idField = releaseDrawer.querySelector("[data-release-job-id]");
        if (idField) idField.value = button.getAttribute("data-job-id") || "";
        setReleaseText("[data-release-job-no]", button.getAttribute("data-job-no"));
        setReleaseText("[data-release-client]", button.getAttribute("data-client"));
        setReleaseText("[data-release-contact]", button.getAttribute("data-contact"));
        setReleaseText("[data-release-service]", button.getAttribute("data-service"));
        setReleaseText("[data-release-amount]", button.getAttribute("data-amount"));
        setReleaseText("[data-release-payment]", button.getAttribute("data-payment"));
        setReleaseText("[data-release-billing-date]", button.getAttribute("data-billing-date"));
        setReleaseText("[data-release-branch]", button.getAttribute("data-branch"));
        releaseDrawer.classList.add("open");
        releaseDrawer.setAttribute("aria-hidden", "false");
        if (releaseOverlay) releaseOverlay.hidden = false;
        document.body.classList.add("release-drawer-open");
    }
    var releaseForm = releaseDrawer ? releaseDrawer.querySelector("[data-release-form]") : null;
    if (releaseForm) {
        releaseForm.addEventListener("submit", function () {
            var submitButton = releaseForm.querySelector("button[type='submit']");
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = "Releasing...";
            }
        });
    }

    document.addEventListener("click", function (event) {
        var openButton = event.target && event.target.closest ? event.target.closest("[data-open-release-drawer]") : null;
        if (openButton) {
            event.preventDefault();
            openReleaseDrawer(openButton);
            return;
        }
        var closeButton = event.target && event.target.closest ? event.target.closest("[data-close-release-drawer]") : null;
        if (closeButton || event.target === releaseOverlay) closeReleaseDrawer();
    });
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closeReleaseDrawer();
    });

    function setupBillingDecisionForms(scope) {
        (scope || document).querySelectorAll(".billing-decision-form").forEach(function (form) {
            if (form.getAttribute("data-live-bound") === "1") return;
            form.setAttribute("data-live-bound", "1");
            var decisionField = form.querySelector("[data-decision-input]");
            var decisionError = form.querySelector("[data-decision-error]");
            var decisionButtons = form.querySelectorAll("button[data-decision]");
            decisionButtons.forEach(function (button) {
                button.addEventListener("click", function () {
                    if (decisionField) decisionField.value = String(button.getAttribute("data-decision") || "").toUpperCase();
                    if (decisionError) decisionError.hidden = true;
                });
            });
            form.addEventListener("submit", function (event) {
                var reasonField = form.querySelector("input[name='review_remarks']");
                var clickedDecision = event.submitter ? String(event.submitter.getAttribute("data-decision") || "").toUpperCase() : "";
                var decision = clickedDecision || (decisionField ? String(decisionField.value || "").toUpperCase() : "");
                if (["APPROVED", "REJECTED"].indexOf(decision) === -1) {
                    event.preventDefault();
                    if (decisionError) decisionError.hidden = false;
                    return;
                }
                if (decisionField) decisionField.value = decision;
                if (decision === "REJECTED" && reasonField && !String(reasonField.value || "").trim()) {
                    event.preventDefault();
                    reasonField.setCustomValidity("Add a short reason before declining this payment.");
                    reasonField.reportValidity();
                    reasonField.focus();
                    return;
                }
                if (reasonField) reasonField.setCustomValidity("");
                if (form.getAttribute("data-submitting") === "1") {
                    event.preventDefault();
                    return;
                }
                form.setAttribute("data-submitting", "1");
                decisionButtons.forEach(function (button) {
                    button.disabled = true;
                });
                if (event.submitter) event.submitter.textContent = decision === "APPROVED" ? "Approving..." : "Declining...";
            });
            var reasonField = form.querySelector("input[name='review_remarks']");
            if (reasonField) reasonField.addEventListener("input", function () { reasonField.setCustomValidity(""); });
        });
    }

    function setupBillingUndoForms(scope) {
        (scope || document).querySelectorAll(".billing-undo-form,.billing-reopen-form").forEach(function (form) {
            if (form.getAttribute("data-undo-bound") === "1") return;
            form.setAttribute("data-undo-bound", "1");
            var reason = form.querySelector("select[name='undo_reason']");
            var remarks = form.querySelector("input[name='undo_remarks']");
            var submit = form.querySelector("button[type='submit']");
            function clearRemarkError() {
                if (remarks) remarks.setCustomValidity("");
            }
            if (reason) reason.addEventListener("change", clearRemarkError);
            if (remarks) remarks.addEventListener("input", clearRemarkError);
            form.addEventListener("submit", function (event) {
                var selectedReason = reason ? String(reason.value || "").toUpperCase() : "";
                if (selectedReason === "OTHER" && remarks && !String(remarks.value || "").trim()) {
                    event.preventDefault();
                    remarks.setCustomValidity("Add a short remark explaining why this approval is being reopened.");
                    remarks.reportValidity();
                    remarks.focus();
                    return;
                }
                clearRemarkError();
                if (form.getAttribute("data-submitting") === "1") {
                    event.preventDefault();
                    return;
                }
                form.setAttribute("data-submitting", "1");
                if (submit) {
                    submit.disabled = true;
                    submit.textContent = "Reopening...";
                }
            });
        });
    }

    function setupPartialPaymentForms(scope) {
        (scope || document).querySelectorAll("[data-partial-payment-form]").forEach(function (form) {
            if (form.getAttribute("data-live-bound") === "1") return;
            form.setAttribute("data-live-bound", "1");
            var methodField = form.querySelector("[data-partial-payment-method]");
            var transactionWrap = form.querySelector("[data-transaction-ref-wrap]");
            var transactionField = form.querySelector("[data-transaction-ref]");
            var receiptField = form.querySelector("[data-payment-receipt]");
            var fileName = form.querySelector("[data-payment-file-name]");
            var submitButton = form.querySelector("[data-payment-submit]");
            function syncTransactionField() {
                var needsReference = ["Card", "Bank Transfer", "GCash", "Maya"].indexOf(methodField ? methodField.value : "") !== -1;
                if (transactionWrap) transactionWrap.hidden = !needsReference;
                if (transactionField) {
                    transactionField.required = needsReference;
                    if (!needsReference) transactionField.value = "";
                }
            }
            if (methodField) methodField.addEventListener("change", syncTransactionField);
            if (receiptField) receiptField.addEventListener("change", function () {
                if (fileName) fileName.textContent = receiptField.files && receiptField.files[0] ? receiptField.files[0].name : "Take a photo or choose a file.";
            });
            form.addEventListener("submit", function () {
                syncTransactionField();
                if (!form.checkValidity()) return;
                if (submitButton) {
                    submitButton.disabled = true;
                    submitButton.textContent = "Sending...";
                }
            });
            syncTransactionField();
        });
    }

    function setupBillingQueue(scope) {
        var root = scope || document;
        var search = root.querySelector ? root.querySelector("[data-billing-queue-search]") : null;
        var list = root.querySelector ? root.querySelector("[data-billing-queue-list]") : null;
        var noMatch = root.querySelector ? root.querySelector("[data-billing-queue-no-match]") : null;
        if (!search || !list || search.getAttribute("data-live-bound") === "1") return;
        search.setAttribute("data-live-bound", "1");
        function applyQueueSearch() {
            var term = String(search.value || "").trim().toLowerCase();
            var visible = 0;
            list.querySelectorAll("[data-billing-queue-item]").forEach(function (item) {
                var haystack = String(item.getAttribute("data-search") || item.textContent || "").toLowerCase();
                var show = !term || haystack.indexOf(term) !== -1;
                item.hidden = !show;
                if (show) visible += 1;
            });
            if (noMatch) noMatch.hidden = visible > 0 || !term;
        }
        search.addEventListener("input", applyQueueSearch);
        applyQueueSearch();
    }

    setupBillingDecisionForms(document);
    setupBillingUndoForms(document);
    setupPartialPaymentForms(document);
    setupBillingQueue(document);
    document.addEventListener("ordesk:live-page-updated", function () {
        setupBillingDecisionForms(document);
        setupBillingUndoForms(document);
        setupPartialPaymentForms(document);
        setupBillingQueue(document);
    });

    var focusTarget = <?php echo json_encode((string)($_GET["focus"] ?? "")); ?>;
    if (focusTarget === "payment_update" || focusTarget === "billing_action" || focusTarget === "payment_correction") {
        window.setTimeout(function () {
            var target = focusTarget === "payment_update"
                ? (document.getElementById("branch-payment-update") || document.getElementById("smart-action-panel"))
                : (focusTarget === "payment_correction"
                    ? (document.getElementById("full-payment-fix") || document.getElementById("smart-action-panel"))
                    : (document.querySelector(".billing-action-center") || document.getElementById("smart-action-panel")));
            if (target && target.scrollIntoView) {
                target.scrollIntoView({ behavior: "smooth", block: "start" });
            }
            if (focusTarget === "billing_action") {
                var actionPanel = document.getElementById("smart-action-panel");
                if (actionPanel) {
                    actionPanel.classList.add("billing-focus-pulse");
                    window.setTimeout(function () { actionPanel.classList.remove("billing-focus-pulse"); }, 1500);
                }
            } else if (focusTarget === "payment_correction") {
                var correctionCard = document.getElementById("full-payment-fix");
                if (correctionCard) {
                    correctionCard.classList.add("payment-correction-focus");
                    var firstField = correctionCard.querySelector("input[name='final_amount'], input[name='invoice_no']");
                    if (firstField && firstField.focus) firstField.focus({preventScroll:true});
                    window.setTimeout(function () { correctionCard.classList.remove("payment-correction-focus"); }, 1600);
                }
            }
        }, 180);
    }



    document.addEventListener("DOMContentLoaded", function () {
        removeLegacyMainCategoryField();
    });

    var legacyMainCategoryGuardRuns = 0;
    var legacyMainCategoryGuard = window.setInterval(function () {
        legacyMainCategoryGuardRuns += 1;
        removeLegacyMainCategoryField();
        if (legacyMainCategoryGuardRuns >= 12) window.clearInterval(legacyMainCategoryGuard);
    }, 250);

    window.addEventListener("load", function () {
        removeLegacyMainCategoryField();
    });

    if (window.MutationObserver) {
        var legacyCategoryObserver = new MutationObserver(function () {
            removeLegacyMainCategoryField();
        });
        legacyCategoryObserver.observe(document.documentElement, { childList: true, subtree: true });
    }

    removeLegacyMainCategoryField();
    updateQuotationMode();
    renderJobServiceRows();
})();
</script>


<script>
(function () {
    const select = document.querySelector('[data-goldsmith-route]');
    const preview = document.querySelector('[data-goldsmith-route-preview]');
    if (!select || !preview) return;
    const origin = <?php echo json_encode($is_branch ? $branch : "Stock Control"); ?>;
    function updateRoute() {
        const value = select.value || '';
        if (!value) {
            preview.textContent = 'Select a workspace to preview the direct route.';
            return;
        }
        const processor = value === 'OFJI' ? 'OFJI / Stock Control' : (value === 'OBIC' ? 'OBIC / Outsource' : value);
        preview.textContent = 'Direct route: ' + origin + ' → ' + processor + ' → Billing → ' + origin;
    }
    select.addEventListener('change', updateRoute);
    updateRoute();
})();
</script>

<script>
(function () {
    var form = document.querySelector('[data-jobs-smart-filter]');
    if (!form) return;

    var input = form.querySelector('[data-jobs-search-input]');
    var clear = form.querySelector('[data-jobs-search-clear]');
    var suggestions = form.querySelector('[data-jobs-suggestions]');
    var dateFilter = form.querySelector('[data-jobs-date-filter]');
    var monthFilter = form.querySelector('[data-jobs-month-filter]');
    var filterTimer = null;
    var suggestTimer = null;
    var suggestController = null;
    var activeIndex = -1;

    function escapeRegExp(value) {
        return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function highlightedFragment(text, query) {
        var frag = document.createDocumentFragment();
        text = String(text || '');
        query = String(query || '').trim();
        if (!query) {
            frag.appendChild(document.createTextNode(text));
            return frag;
        }
        var re;
        try { re = new RegExp('(' + escapeRegExp(query) + ')', 'ig'); }
        catch (e) { frag.appendChild(document.createTextNode(text)); return frag; }
        var parts = text.split(re);
        parts.forEach(function (part) {
            if (!part) return;
            if (part.toLowerCase() === query.toLowerCase()) {
                var mark = document.createElement('mark');
                mark.textContent = part;
                frag.appendChild(mark);
            } else {
                frag.appendChild(document.createTextNode(part));
            }
        });
        return frag;
    }

    function resetPageBeforeSubmit() {
        var pageField = form.querySelector('input[name="page"]');
        if (pageField) pageField.remove();
    }

    function submitFilters() {
        resetPageBeforeSubmit();
        form.submit();
    }

    function scheduleFilterSubmit() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(submitFilters, 650);
    }

    function closeSuggestions() {
        if (!suggestions) return;
        suggestions.hidden = true;
        suggestions.innerHTML = '';
        activeIndex = -1;
    }

    function setActive(index) {
        if (!suggestions) return;
        var items = Array.prototype.slice.call(suggestions.querySelectorAll('.jobs-smart-suggestion'));
        if (!items.length) { activeIndex = -1; return; }
        activeIndex = Math.max(0, Math.min(index, items.length - 1));
        items.forEach(function (item, i) { item.classList.toggle('active', i === activeIndex); });
        if (items[activeIndex] && items[activeIndex].scrollIntoView) items[activeIndex].scrollIntoView({block:'nearest'});
    }

    function renderSuggestions(results, query) {
        if (!suggestions) return;
        suggestions.innerHTML = '';
        activeIndex = -1;
        if (!results || !results.length) {
            var empty = document.createElement('div');
            empty.className = 'jobs-smart-suggestion-empty';
            empty.textContent = 'No matching Jobs found.';
            suggestions.appendChild(empty);
            suggestions.hidden = false;
            return;
        }
        results.forEach(function (row) {
            var a = document.createElement('a');
            a.className = 'jobs-smart-suggestion';
            a.href = row.url || '#';

            var main = document.createElement('span');
            main.className = 'jobs-smart-suggestion-main';
            var title = document.createElement('span');
            title.className = 'jobs-smart-suggestion-title';
            title.appendChild(highlightedFragment(row.job_no || '-', query));
            var meta = document.createElement('span');
            meta.className = 'jobs-smart-suggestion-meta';
            meta.appendChild(highlightedFragment((row.customer || '-') + ' • ' + (row.branch || '-'), query));
            main.appendChild(title); main.appendChild(meta);

            var side = document.createElement('span');
            side.className = 'jobs-smart-suggestion-side';
            var status = document.createElement('span');
            status.className = 'jobs-smart-suggestion-status';
            status.textContent = row.status || '';
            var date = document.createElement('span');
            date.className = 'jobs-smart-suggestion-date';
            date.textContent = row.date || '';
            side.appendChild(status); side.appendChild(date);

            a.appendChild(main); a.appendChild(side);
            suggestions.appendChild(a);
        });
        suggestions.hidden = false;
    }

    function fetchSuggestions() {
        if (!input || !suggestions) return;
        var query = input.value.trim();
        if (query.length < 2) { closeSuggestions(); return; }
        window.clearTimeout(suggestTimer);
        suggestTimer = window.setTimeout(function () {
            if (suggestController) suggestController.abort();
            suggestController = new AbortController();
            var params = new URLSearchParams(new FormData(form));
            params.set('ajax', 'jobs_suggestions');
            params.delete('page');
            form.classList.add('jobs-smart-loading');
            fetch('jobs_ticketing.php?' + params.toString(), {headers:{'X-Requested-With':'XMLHttpRequest'}, signal:suggestController.signal})
                .then(function (response) { if (!response.ok) throw new Error('Search failed'); return response.json(); })
                .then(function (payload) {
                    if (input.value.trim() !== query) return;
                    renderSuggestions(payload.results || [], query);
                })
                .catch(function (err) { if (err && err.name !== 'AbortError') closeSuggestions(); })
                .finally(function () { form.classList.remove('jobs-smart-loading'); });
        }, 220);
    }

    if (input) {
        input.addEventListener('input', function () {
            if (clear) clear.hidden = input.value === '';
            fetchSuggestions();
            scheduleFilterSubmit();
        });
        input.addEventListener('focus', function () { if (input.value.trim().length >= 2) fetchSuggestions(); });
        input.addEventListener('keydown', function (event) {
            if (!suggestions || suggestions.hidden) {
                if (event.key === 'Escape') closeSuggestions();
                return;
            }
            var items = suggestions.querySelectorAll('.jobs-smart-suggestion');
            if (event.key === 'ArrowDown' && items.length) { event.preventDefault(); setActive(activeIndex + 1); }
            else if (event.key === 'ArrowUp' && items.length) { event.preventDefault(); setActive(activeIndex <= 0 ? items.length - 1 : activeIndex - 1); }
            else if (event.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) { event.preventDefault(); window.location.href = items[activeIndex].href; }
            else if (event.key === 'Escape') { event.preventDefault(); closeSuggestions(); }
        });
    }

    if (clear) clear.addEventListener('click', function () {
        window.clearTimeout(filterTimer);
        if (input) { input.value = ''; input.focus(); }
        clear.hidden = true;
        closeSuggestions();
        submitFilters();
    });

    form.querySelectorAll('[data-jobs-auto-filter]').forEach(function (field) {
        field.addEventListener('change', submitFilters);
    });
    if (dateFilter) dateFilter.addEventListener('change', function () {
        if (dateFilter.value && monthFilter) monthFilter.value = '';
        submitFilters();
    });
    if (monthFilter) monthFilter.addEventListener('change', function () {
        if (monthFilter.value && dateFilter) dateFilter.value = '';
        submitFilters();
    });

    document.addEventListener('click', function (event) {
        if (!form.contains(event.target)) closeSuggestions();
    });

    var perPage = document.querySelector('[data-jobs-per-page]');
    if (perPage && perPage.form) perPage.addEventListener('change', function () { perPage.form.submit(); });

})();
</script>

<script>
(function(){
    var form=document.querySelector('[data-qtn-correction-form]');
    if(!form)return;
    var qty=form.querySelector('[data-qtn-correction-qty]');
    var holder=form.querySelector('[data-qtn-correction-items]');
    var template=form.querySelector('[data-qtn-correction-template]');
    if(!qty||!holder||!template)return;
    function sync(){
        var count=parseInt(qty.value||'1',10);
        if(!Number.isFinite(count)||count<1)count=1;
        if(count>50)count=50;
        var rows=holder.querySelectorAll('[data-qtn-correction-item]');
        while(rows.length<count){
            var index=rows.length;
            var html=template.innerHTML.replace(/__INDEX__/g,String(index)).replace(/__NUMBER__/g,String(index+1));
            var wrap=document.createElement('div');wrap.innerHTML=html.trim();holder.appendChild(wrap.firstElementChild);
            rows=holder.querySelectorAll('[data-qtn-correction-item]');
        }
        while(rows.length>count){rows[rows.length-1].remove();rows=holder.querySelectorAll('[data-qtn-correction-item]');}
        rows.forEach(function(row,index){
            var title=row.querySelector('.qtn-correction-item-head strong');if(title)title.textContent='Item '+(index+1);
            row.querySelectorAll('input[type="checkbox"]').forEach(function(cb){cb.name='job_services['+index+'][]';});
        });
    }
    qty.addEventListener('input',sync);qty.addEventListener('change',sync);sync();
    form.addEventListener('submit',function(e){
        var rows=holder.querySelectorAll('[data-qtn-correction-item]');
        for(var i=0;i<rows.length;i++){
            if(!rows[i].querySelector('input[type="checkbox"]:checked')){e.preventDefault();alert('Please select at least one Job Service for Item '+(i+1)+'.');return;}
        }
    });
})();
</script>
</body>
</html>
