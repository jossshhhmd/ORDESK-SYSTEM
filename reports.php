<?php
/* PATCH 357: Reports follow custom module access. */
/* PATCH 322: Branch fulfillment Requested vs Release vs Remaining reporting + dispatch-time stock-out. */
/* PATCH 321: GAS Liter units in Stock Request reports. */
/* PATCH 351: Stock Control Jobs Reports multi-select checkboxes for Branch, Goldsmith Workspace, Actual Goldsmith, Job Status, and Service. */
/* PATCH 350: Stock Control Jobs Reports compact multi-select status filter (Pending, Goldsmith Process, Completed, Cancelled, Rejected). */
/* PATCH 316: Stock Control replenishment solution requests display fixed 1 Liter units; Branch ML sizes remain unchanged. */
/* PATCH 313: Stock Request + Inventory Movement Reports for Stock Control and Manager oversight. */
/* PATCH 307: Manager Oversight reports — read-only Jobs + Pouch reporting across all branches. */
/* PATCH 301: ADL read-only Branch Reports for Jobs + Pouch across six report groups; SW Asia rolls into OMOA summaries while preserving source data. */
/* PATCH 269: CEO-style Pouch Reports — executive summary, branch volume graph, aging, courier performance, needs attention, compact detailed report. */
/* PATCH 247: Stock Control Reports-Only viewer access. */
/* PATCH 240: Report table text-overlap cleanup for long statuses, workspaces, services, and compact SM rows. */
/* PATCH 236: Billing-friendly dual workflow, action-only queues, and dispatch monitoring */
/* PATCH 235: Role-isolated report navigation; Billing cannot see/open SM Pouch or Jobs reports */
/* PATCH 234: Professional Billing Reports workspace with aging, branch chart, action-required queues, and compact report table */
/* PATCH 233: SM Jobs Reports icons, branch bar graph, management summary, and compact no-scroll table */
/* PATCH 198: Direct Goldsmith routing report options */
/* PATCH 197: Auditless Jobs reporting and Branch release statuses */
/* PATCH 179: PMMD In-Transit 72-Hour Pouch Report */
/* PATCH 174: Pouch Late Receive Tracking Report */
/* PATCH 156: Shared Department Visibility + Individual Accountability */
/*
PATCH 109: Excel Export Fallback Without ZipArchive
- Clean report table UI for all roles
- Jobs Reports one row per job service/item
- Adds Excel XLSX export with automatic sheet tabs per Job Service
- Falls back to Excel 2003 XML .xls when PHP ZipArchive is disabled
*/
require_once __DIR__ . "/helpers/bootstrap.php";
ordesk_start_session();
date_default_timezone_set("Asia/Manila");
require_once "config/database.php";
require_once __DIR__ . "/helpers/admin_control.php";
require_once __DIR__ . "/helpers/security.php";
require_once __DIR__ . "/helpers/access.php";
require_once __DIR__ . "/helpers/goldsmith.php";
require_once __DIR__ . "/helpers/stock_requests.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

ordesk_require_module_access("REPORTS", "Your account does not have access to Reports.");
require_csrf_for_post();

$role = strtoupper($_SESSION["role"] ?? "");
$branch = function_exists("ordesk_current_branch") ? ordesk_current_branch() : ($_SESSION["branch"] ?? "");
$email = $_SESSION["email"] ?? "";
$full_name = $_SESSION["full_name"] ?? "";

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// PATCH 301: ADL reporting groups SW Asia under OMOA for management totals only.
// Source/origin values stay unchanged in the database and remain visible in details/exports.
function reportAdlGroupBranch($value) {
    $value = function_exists("ordesk_normalize_branch_code")
        ? ordesk_normalize_branch_code($value)
        : strtoupper(trim((string)$value));
    return $value === "SWASIA" ? "OMOA" : $value;
}

function reportAdlGroupBranchLabel($value) {
    $group = reportAdlGroupBranch($value);
    if ($group === "OMOA") return "OMOA (incl. SW Asia)";
    return function_exists("ordesk_branch_label") ? ordesk_branch_label($group) : $group;
}

function reportAdlPouchOriginalBranch($row) {
    $allowed = ["OFAR", "OGAL", "OMEG", "ORMI", "OMOA", "OBIC", "SWASIA"];
    foreach (["source_branch", "target_branch", "current_branch"] as $field) {
        $value = function_exists("ordesk_normalize_branch_code")
            ? ordesk_normalize_branch_code($row[$field] ?? "")
            : strtoupper(trim((string)($row[$field] ?? "")));
        if (in_array($value, $allowed, true)) return $value;
    }
    return reportPouchPrimaryBranch($row);
}

function reportAdlPouchGroupBranch($row) {
    return reportAdlGroupBranch(reportAdlPouchOriginalBranch($row));
}

// PATCH 233: Self-contained report icons so the dashboard does not depend on an external icon library.
function reportSmIcon($name) {
    $icons = [
        "total" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 4h8l2 2v14H6V6l2-2Z"></path><path d="M9 10h6"></path><path d="M9 14h6"></path><path d="M9 18h4"></path></svg>',
        "pending" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h12"></path><path d="M6 22h12"></path><path d="M8 2c0 5 1.5 6.2 4 8 2.5-1.8 4-3 4-8"></path><path d="M8 22c0-5 1.5-6.2 4-8 2.5 1.8 4 3 4 8"></path></svg>',
        "progress" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.35 5.65"></path><path d="M20 4v7h-7"></path></svg>',
        "billing" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3h8l4 4v14H7V3Z"></path><path d="M15 3v5h5"></path><path d="M10 12h6"></path><path d="M10 16h4"></path></svg>',
        "release" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 9.7 14.3"></path><path d="m22 2-7.8 20-4.5-7.7L2 9.8 22 2Z"></path></svg>',
        "completed" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="m8 12 2.5 2.5L16 9"></path></svg>',
        "branch" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 21V5l8-3 8 3v16"></path><path d="M8 8h2"></path><path d="M14 8h2"></path><path d="M8 12h2"></path><path d="M14 12h2"></path><path d="M8 16h2"></path><path d="M14 16h2"></path></svg>',
        "workspace" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"></circle><path d="M4 21a8 8 0 0 1 16 0"></path></svg>',
        "clock" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>',
        "received" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v14H4V5Z"></path><path d="M8 9h8"></path><path d="m9 13 3 3 3-3"></path></svg>',
        "warning" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2 21h20L12 3Z"></path><path d="M12 9v5"></path><path d="M12 18h.01"></path></svg>',
        "report" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 20V10"></path><path d="M10 20V4"></path><path d="M15 20v-7"></path><path d="M20 20V7"></path></svg>'
    ];
    return $icons[$name] ?? $icons["report"];
}

function reportBillingStatusLabel($status) {
    $status = strtoupper(trim((string)$status));
    $labels = [
        "PENDING" => "Pending Review",
        "APPROVED" => "Approved",
        "READY FOR DISPATCH" => "Ready for Dispatch",
        "IN TRANSIT" => "In Transit",
        "RECEIVED" => "Received",
        "COMPLETED" => "Completed",
        "NEED REVISION" => "Need Revision",
        "CANCELLED" => "Cancelled",
    ];
    return $labels[$status] ?? ($status !== "" ? ucwords(strtolower($status)) : "Unknown");
}

function reportBillingStatusClass($status) {
    $status = strtoupper(trim((string)$status));
    if ($status === "PENDING") return "orange";
    if ($status === "APPROVED") return "cyan";
    if (in_array($status, ["READY FOR DISPATCH", "IN TRANSIT"], true)) return "blue";
    if ($status === "RECEIVED") return "cyan";
    if ($status === "COMPLETED") return "green";
    if (in_array($status, ["NEED REVISION", "CANCELLED"], true)) return "red";
    return "gray";
}

function reportBillingDirection($ticket) {
    $sender = strtoupper(trim((string)($ticket["sender_branch"] ?? "")));
    $receiver = strtoupper(trim((string)($ticket["receiver"] ?? "")));
    if ($sender === "BILLING" && $receiver !== "BILLING") return "dispatch";
    return "request";
}

function reportBillingDirectionLabel($ticket) {
    return reportBillingDirection($ticket) === "dispatch" ? "Billing Dispatch" : "Branch Request";
}

function reportBillingCounterpartBranch($ticket) {
    $sender = strtoupper(trim((string)($ticket["sender_branch"] ?? "")));
    $receiver = strtoupper(trim((string)($ticket["receiver"] ?? "")));
    return $sender === "BILLING" ? $receiver : $sender;
}

function reportBillingAgeDays($createdAt) {
    $createdTs = strtotime((string)$createdAt);
    if (!$createdTs) return 0;
    $todayTs = strtotime(date("Y-m-d") . " 00:00:00");
    $createdDayTs = strtotime(date("Y-m-d", $createdTs) . " 00:00:00");
    return max(0, intval(floor(($todayTs - $createdDayTs) / 86400)));
}

function reportFlash($type, $message) {
    $_SESSION["report_flash_" . $type] = $message;
}

function reportGetFlash($type) {
    $key = "report_flash_" . $type;
    $message = $_SESSION[$key] ?? "";
    unset($_SESSION[$key]);
    return $message;
}

function statusClass($status) {
    if ($status === "DRAFT") return "gray";
    if ($status === "SENT_TO_SM") return "orange";
    if ($status === "FOR_PMMD_PICKUP") return "orange";
    if ($status === "IN_TRANSIT") return "blue";
    if ($status === "HANDED_OVER") return "cyan";
    if ($status === "IN_STORAGE") return "green";
    if ($status === "COMPLETED") return "green";
    if ($status === "FOR_RECEIVE") return "blue";
    if ($status === "IN_USE") return "cyan";
    if ($status === "CANCELLED") return "red";
    return "gray";
}

function reportPouchParseTimestamp($value) {
    $value = trim((string)$value);
    if ($value === "" || $value === "0000-00-00" || $value === "0000-00-00 00:00:00") return null;
    $ts = strtotime($value);
    return $ts ? $ts : null;
}

function reportPouchFormatTimestamp($value) {
    $ts = is_numeric($value) ? intval($value) : reportPouchParseTimestamp($value);
    return $ts ? date("Y-m-d H:i", $ts) : "-";
}

function reportPouchSentTimestamp($row) {
    // PATCH 179: The compliance clock starts only when PMMD marks the pouch IN TRANSIT.
    // The activity-log timestamp is a fallback for records synced from a mobile device.
    $sources = [
        $row["in_transit_at"] ?? "",
        $row["transit_log_at"] ?? "",
    ];

    foreach ($sources as $value) {
        $ts = reportPouchParseTimestamp($value);
        if ($ts) return $ts;
    }

    return null;
}

function reportPouchReceiveTimestamp($row) {
    $sources = [
        $row["received_at"] ?? "",
        trim((string)($row["received_date"] ?? "") . " " . (string)($row["received_time"] ?? "")),
    ];

    foreach ($sources as $value) {
        $ts = reportPouchParseTimestamp($value);
        if ($ts) return $ts;
    }

    return null;
}

function reportPouchDelayLabel($delayHours) {
    $delayHours = max(0, floatval($delayHours));
    if ($delayHours <= 0) return "-";
    if ($delayHours < 24) {
        $rounded = round($delayHours, 1);
        return $rounded . " hr" . ($rounded == 1.0 ? "" : "s");
    }
    $days = floor($delayHours / 24);
    $hours = round($delayHours - ($days * 24), 1);
    $label = $days . " day" . ($days == 1 ? "" : "s");
    if ($hours > 0) $label .= " " . $hours . " hr" . ($hours == 1.0 ? "" : "s");
    return $label;
}

function reportPouchTimelinessInfo($row, $limitHours = 72) {
    $sentTs = reportPouchSentTimestamp($row);
    $receivedTs = reportPouchReceiveTimestamp($row);
    $status = strtoupper(trim((string)($row["status"] ?? "")));

    if (!$sentTs) {
        $label = $status === "FOR_PMMD_PICKUP" ? "Awaiting Pickup" : "Not Tracked";
        return [
            "sent_at" => "-",
            "deadline_at" => "-",
            "received_at" => $receivedTs ? reportPouchFormatTimestamp($receivedTs) : "-",
            "timeliness" => $label,
            "timeliness_class" => $label === "Awaiting Pickup" ? "orange" : "gray",
            "delay_hours" => 0,
            "delay_label" => "-"
        ];
    }

    $deadlineTs = $sentTs + (intval($limitHours) * 3600);
    $compareTs = $receivedTs ?: time();
    $delayHours = max(0, ($compareTs - $deadlineTs) / 3600);

    if ($receivedTs) {
        $label = $receivedTs > $deadlineTs ? "Late Received" : "Received On Time";
    } elseif (in_array($status, ["IN_TRANSIT", "HANDED_OVER"], true)) {
        $label = time() > $deadlineTs ? "Transit Overdue" : "In Transit – On Time";
    } else {
        $label = "Not Tracked";
        $delayHours = 0;
    }

    $class = "gray";
    if (in_array($label, ["Received On Time", "In Transit – On Time"], true)) $class = "green";
    if ($label === "Late Received") $class = "orange";
    if ($label === "Transit Overdue") $class = "red";

    return [
        "sent_at" => reportPouchFormatTimestamp($sentTs),
        "deadline_at" => reportPouchFormatTimestamp($deadlineTs),
        "received_at" => $receivedTs ? reportPouchFormatTimestamp($receivedTs) : "-",
        "timeliness" => $label,
        "timeliness_class" => $class,
        "delay_hours" => round($delayHours, 2),
        "delay_label" => reportPouchDelayLabel($delayHours)
    ];
}

function reportPouchStatusLabel($status) {
    $status = strtoupper(trim((string)$status));
    $labels = [
        "DRAFT" => "Draft",
        "SENT_TO_SM" => "Sent to SM",
        "FOR_PMMD_PICKUP" => "For PMMD Pickup",
        "IN_TRANSIT" => "In Transit",
        "HANDED_OVER" => "Handed Over",
        "IN_STORAGE" => "In Storage",
        "FOR_RECEIVE" => "For Receive",
        "COMPLETED" => "Completed",
        "IN_USE" => "In Use",
        "CANCELLED" => "Cancelled",
    ];
    return $labels[$status] ?? ($status !== "" ? ucwords(strtolower(str_replace("_", " ", $status))) : "Unknown");
}

function reportPouchCourierLabel($code, $name = "") {
    $code = strtoupper(trim((string)$code));
    $labels = [
        "PMMD" => "PMMD Courier",
        "LGT_DRIVER" => "LGT Driver",
        "OFFICE_STAFF" => "Office Staff",
        "STORE_STAFF" => "Store Staff",
        "OTHER" => "Other",
    ];
    $label = $labels[$code] ?? ($code !== "" ? ucwords(strtolower(str_replace("_", " ", $code))) : "Not Set");
    $name = trim((string)$name);
    if ($code === "OTHER" && $name !== "") return $label . " — " . $name;
    return $label;
}

function reportPouchTimelinessLabel($label) {
    $label = trim((string)$label);
    $labels = [
        "Received On Time" => "On Time",
        "Late Received" => "Late",
        "Transit Overdue" => "Overdue",
        "In Transit – On Time" => "In Transit — On Time",
        "Awaiting Pickup" => "Awaiting Pickup",
        "Not Tracked" => "Not Tracked",
    ];
    return $labels[$label] ?? ($label !== "" ? $label : "Not Tracked");
}

function reportPouchPrimaryBranch($row) {
    $source = strtoupper(trim((string)($row["source_branch"] ?? "")));
    $target = strtoupper(trim((string)($row["target_branch"] ?? "")));
    $smLabels = ["SM", "STOCK MANAGEMENT", "STOCK CONTROL"];
    if ($source !== "" && !in_array($source, $smLabels, true)) return $source;
    if ($target !== "" && !in_array($target, $smLabels, true)) return $target;
    return $source !== "" ? $source : ($target !== "" ? $target : "UNASSIGNED");
}

function reportPouchRouteStartTimestamp($row) {
    return reportPouchParseTimestamp($row["route_start_at"] ?? "");
}

function reportPouchOperationalStartTimestamp($row) {
    $courier = strtoupper(trim((string)($row["delivery_courier"] ?? "")));
    if ($courier === "PMMD") {
        $pmmdStart = reportPouchSentTimestamp($row);
        if ($pmmdStart) return $pmmdStart;
    }
    return reportPouchRouteStartTimestamp($row);
}

function reportPouchDeliveryHours($row) {
    $startTs = reportPouchOperationalStartTimestamp($row);
    if (!$startTs) return null;
    $receivedTs = reportPouchReceiveTimestamp($row);
    $endTs = $receivedTs ?: time();
    if ($endTs < $startTs) return null;
    return round(($endTs - $startTs) / 3600, 1);
}

function reportPouchDeliveryTimeLabel($row) {
    $hours = reportPouchDeliveryHours($row);
    if ($hours === null) {
        $status = strtoupper(trim((string)($row["status"] ?? "")));
        if ($status === "FOR_PMMD_PICKUP") return "Awaiting pickup";
        return "-";
    }
    if ($hours < 24) return $hours . " hrs";
    $days = floor($hours / 24);
    $remaining = round($hours - ($days * 24), 1);
    return $days . "d" . ($remaining > 0 ? " " . $remaining . "h" : "");
}

function reportPouchAttentionReason($row) {
    $status = strtoupper(trim((string)($row["status"] ?? "")));
    $timeliness = (string)($row["timeliness_timeliness"] ?? "");
    $courier = trim((string)($row["delivery_courier"] ?? ""));
    if ($timeliness === "Transit Overdue") return "Overdue delivery";
    if ($status === "FOR_PMMD_PICKUP") return "Waiting for pickup";
    if ($status === "FOR_RECEIVE") return "Waiting for receive";
    if ($courier === "" && !in_array($status, ["DRAFT", "COMPLETED", "IN_USE", "CANCELLED"], true)) return "Courier not set";
    return "";
}

function reportTableExists($conn, $tableName) {
    if (!$conn) return false;
    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$safeTable'");
    return $result && mysqli_num_rows($result) > 0;
}

function reportJobsDisplayStatus($status) {
    $status = strtoupper((string)$status);
    $labels = [
        "PENDING" => "Pending",
        "FOR_GOLDSMITH" => "For Goldsmith Processing",
        "SM_RECEIVED" => "Legacy SM Process",
        "JOBS_RECEIVED" => "SM Process",
        "IN_GOLDSMITH_PROCESS" => "Goldsmith Process",
        "IN_PROGRESS" => "Goldsmith Process",
        "RELEASED_TO_BRANCH" => "Legacy SM Handoff",
        "FOR_BILLING" => "For Billing",
        "FOR_VERIFICATION" => "For Billing Verification",
        "WAITING_FINAL_PAYMENT" => "Waiting for Final Payment",
        "FOR_BRANCH_RELEASE" => "For Branch Release",
        "FOR_BRANCH_RECEIVE" => "For Branch Release (Legacy)",
        "BRANCH_RECEIVED" => "Legacy Branch Handoff",
        "FOR_FINAL_SM_CHECK" => "Legacy Final Check",
        "FOR_AUDIT" => "Legacy Audit Queue",
        "AUDIT_DONE" => "Legacy Audit Complete",
        "COMPLETED" => "Completed",
        "PENDING_FINAL" => "Pending Final (Legacy)",
        "REJECTED" => "Rejected",
        "CANCELLED" => "Cancelled",
        "BILLING_DONE" => "Billing Done",
        "QTN_DRAFT" => "Quotation Draft",
        "QTN_SENT_TO_SM" => "Quotation Review",
        "QTN_APPROVED" => "For Client Confirmation",
        "QTN_CLIENT_APPROVED" => "Client Approved",
        "QTN_CLIENT_DECLINED" => "Client Declined",
        "QTN_DECLINED" => "Quotation Declined",
        "QTN_CONVERTED" => "Converted to Job"
    ];
    return $labels[$status] ?? ucwords(strtolower(str_replace("_", " ", $status)));
}

function reportJobsStatusClass($status) {
    $status = strtoupper((string)$status);
    if (in_array($status, ["COMPLETED", "BILLING_DONE", "QTN_CLIENT_APPROVED", "QTN_CONVERTED"], true)) return "green";
    if (in_array($status, ["PENDING_FINAL", "QTN_DRAFT", "WAITING_FINAL_PAYMENT"], true)) return "orange";
    if (in_array($status, ["REJECTED", "CANCELLED", "QTN_DECLINED", "QTN_CLIENT_DECLINED"], true)) return "red";
    if (in_array($status, ["PENDING", "FOR_GOLDSMITH", "SM_RECEIVED", "JOBS_RECEIVED", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS", "RELEASED_TO_BRANCH", "FOR_BILLING", "FOR_VERIFICATION", "FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE", "BRANCH_RECEIVED", "QTN_SENT_TO_SM", "QTN_APPROVED"], true)) return "blue";
    return "gray";
}

function reportJobsIsClosedStatus($status) {
    $status = strtoupper(trim((string)$status));
    return in_array($status, ["COMPLETED", "CANCELLED", "REJECTED", "QTN_CONVERTED", "QTN_CLIENT_DECLINED", "QTN_DECLINED"], true);
}

function reportJobsSafeDateTimestamp($value) {
    $value = trim((string)$value);
    if ($value === "" || $value === "0000-00-00" || $value === "0000-00-00 00:00:00") return null;
    $ts = strtotime($value);
    return $ts ? $ts : null;
}

function reportJobsPercent($count, $total, $decimals = 1) {
    $total = max(0, intval($total));
    if ($total <= 0) return number_format(0, intval($decimals));
    return number_format((max(0, intval($count)) / $total) * 100, intval($decimals));
}

function reportCanonicalJobServiceName($service) {
    $service = trim((string)$service);
    if (strcasecmp($service, "Clasp Attachment / Replacement") === 0) return "Lock Attachment";
    return $service;
}

function reportParseJobServiceBreakdownLine($line) {
    $line = trim((string)$line);
    $itemNo = 0;
    $category = "";
    $serviceText = "";

    if ($line === "") {
        return ["item_no" => $itemNo, "category" => $category, "service" => "", "services" => []];
    }

    if (preg_match('/^Item\s+(\d+)\s*-\s*(.*?)\s*-\s*(.*?)$/i', $line, $matches)) {
        $itemNo = intval($matches[1]);
        $category = trim((string)$matches[2]);
        $serviceText = trim((string)$matches[3]);
    } elseif (preg_match('/^Item\s+(\d+)\s*-\s*(.*?)$/i', $line, $matches)) {
        $itemNo = intval($matches[1]);
        $serviceText = trim((string)$matches[2]);
    } else {
        $serviceText = $line;
    }

    if ($category === "-") $category = "";
    if ($serviceText === "-") $serviceText = "";

    $services = [];
    if ($serviceText !== "") {
        foreach (preg_split('/\s*\|\s*/', $serviceText) as $service) {
            $service = reportCanonicalJobServiceName($service);
            if ($service !== "") $services[] = $service;
        }
    }

    return [
        "item_no" => $itemNo,
        "category" => $category,
        "service" => $services[0] ?? "",
        "services" => $services,
    ];
}

function reportJobServiceItemRows($summary, $breakdown = "", $fallbackCategory = "") {
    $rows = [];
    $breakdown = trim((string)$breakdown);
    $fallbackCategory = trim((string)$fallbackCategory);

    if ($breakdown !== "") {
        $lines = preg_split('/\r\n|\r|\n/', $breakdown);
        foreach ($lines as $line) {
            $parsed = reportParseJobServiceBreakdownLine($line);
            $services = $parsed["services"] ?? [];
            if (!is_array($services) || empty($services)) continue;
            $category = trim((string)($parsed["category"] ?? ""));
            if ($category === "") $category = $fallbackCategory;
            foreach ($services as $service) {
                $rows[] = [
                    "item_no" => intval($parsed["item_no"] ?? 0),
                    "category" => $category,
                    "service" => reportCanonicalJobServiceName($service),
                ];
            }
        }
        return $rows;
    }

    $expanded = reportJobServiceLines($summary, "");
    $lineNo = 0;
    foreach ($expanded as $service) {
        $lineNo++;
        $rows[] = ["item_no" => $lineNo, "category" => $fallbackCategory, "service" => $service];
    }
    return $rows;
}

function reportParseJobServices($summary, $breakdown = "") {
    $counts = [];
    $breakdown = trim((string)$breakdown);

    if ($breakdown !== "") {
        $lines = preg_split('/\r\n|\r|\n/', $breakdown);
        foreach ($lines as $line) {
            $parsed = reportParseJobServiceBreakdownLine($line);
            $services = $parsed["services"] ?? [];
            if (!is_array($services)) $services = [];
            foreach ($services as $service) {
                $service = reportCanonicalJobServiceName($service);
                if ($service === "") continue;
                if (!isset($counts[$service])) $counts[$service] = 0;
                $counts[$service]++;
            }
        }
        return $counts;
    }

    $summary = trim((string)$summary);
    if ($summary === "") return [];

    $parts = explode(",", $summary);
    foreach ($parts as $part) {
        $part = trim((string)$part);
        if ($part === "") continue;

        if (preg_match('/^(.*?)\s*\((\d+)\)$/', $part, $matches)) {
            $service = reportCanonicalJobServiceName($matches[1]);
            $qty = intval($matches[2]);
        } else {
            $service = reportCanonicalJobServiceName($part);
            $qty = 1;
        }

        if ($service === "") continue;
        if (!isset($counts[$service])) $counts[$service] = 0;
        $counts[$service] += max(1, $qty);
    }

    return $counts;
}

function reportJobServiceLines($summary, $breakdown = "") {
    $counts = [];
    $order = [];
    $breakdown = trim((string)$breakdown);

    if ($breakdown !== "") {
        $lines = preg_split('/\r\n|\r|\n/', $breakdown);
        foreach ($lines as $line) {
            $parsed = reportParseJobServiceBreakdownLine($line);
            $services = $parsed["services"] ?? [];
            if (!is_array($services)) $services = [];
            foreach ($services as $service) {
                $service = reportCanonicalJobServiceName($service);
                if ($service === "") continue;

                if (!isset($counts[$service])) {
                    $counts[$service] = 0;
                    $order[] = $service;
                }
                $counts[$service]++;
            }
        }
    } else {
        $summary = trim((string)$summary);
        if ($summary !== "") {
            $parts = explode(",", $summary);
            foreach ($parts as $part) {
                $part = trim((string)$part);
                if ($part === "") continue;

                if (preg_match('/^(.*?)\s*\((\d+)\)$/', $part, $matches)) {
                    $service = reportCanonicalJobServiceName($matches[1]);
                    $qty = intval($matches[2]);
                } else {
                    $service = reportCanonicalJobServiceName($part);
                    $qty = 1;
                }

                if ($service === "") continue;
                if (!isset($counts[$service])) {
                    $counts[$service] = 0;
                    $order[] = $service;
                }
                $counts[$service] += max(1, $qty);
            }
        }
    }

    $expanded = [];
    foreach ($order as $service) {
        for ($i = 0; $i < intval($counts[$service]); $i++) {
            $expanded[] = $service;
        }
    }

    return $expanded;
}

function reportBindParams($stmt, $types, &$params) {
    if ($types === "" || empty($params)) return;
    $refs = [];
    $refs[] = $types;
    foreach ($params as $key => $value) {
        $refs[] = &$params[$key];
    }
    call_user_func_array("mysqli_stmt_bind_param", array_merge([$stmt], $refs));
}

function reportXlsxEscape($value) {
    return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, "UTF-8");
}

function reportXlsxColumnName($index) {
    $index = intval($index);
    $name = "";

    while ($index > 0) {
        $mod = ($index - 1) % 26;
        $name = chr(65 + $mod) . $name;
        $index = intdiv($index - $mod, 26);
    }

    return $name;
}

function reportXlsxSheetName($name, &$usedNames) {
    $name = trim((string)$name);
    if ($name === "") $name = "Sheet";

    $name = preg_replace('/[\[\]\:\*\?\/\\\\]/', "-", $name);
    $name = preg_replace('/\s+/', " ", $name);
    $name = trim($name, "' ");
    if ($name === "") $name = "Sheet";

    $baseName = function_exists("mb_substr") ? mb_substr($name, 0, 31) : substr($name, 0, 31);
    if ($baseName === "") $baseName = "Sheet";

    $candidate = $baseName;
    $suffix = 2;
    while (isset($usedNames[strtoupper($candidate)])) {
        $suffixText = " " . $suffix;
        $limit = 31 - strlen($suffixText);
        $candidateBase = function_exists("mb_substr") ? mb_substr($baseName, 0, $limit) : substr($baseName, 0, $limit);
        $candidate = $candidateBase . $suffixText;
        $suffix++;
    }

    $usedNames[strtoupper($candidate)] = true;
    return $candidate;
}

function reportXlsxSheetXml($rows) {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    $xml .= '<cols>';
    for ($i = 1; $i <= 17; $i++) {
        $width = 16;
        if (in_array($i, [1, 4, 9, 10, 11], true)) $width = 24;
        if (in_array($i, [2, 17], true)) $width = 14;
        if (in_array($i, [8, 12, 13, 14, 15, 16], true)) $width = 18;
        $xml .= '<col min="' . $i . '" max="' . $i . '" width="' . $width . '" customWidth="1"/>';
    }
    $xml .= '</cols><sheetData>';

    foreach (array_values($rows) as $rowIndex => $row) {
        $excelRow = $rowIndex + 1;
        $xml .= '<row r="' . $excelRow . '">';

        foreach (array_values($row) as $colIndex => $value) {
            $excelCol = reportXlsxColumnName($colIndex + 1);
            $cellRef = $excelCol . $excelRow;
            $xml .= '<c r="' . $cellRef . '" t="inlineStr"><is><t>' . reportXlsxEscape($value) . '</t></is></c>';
        }

        $xml .= '</row>';
    }

    $xml .= '</sheetData></worksheet>';
    return $xml;
}

function reportXlsxContentTypesXml($sheetCount) {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
    $xml .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
    $xml .= '<Default Extension="xml" ContentType="application/xml"/>';
    $xml .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
    $xml .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    for ($i = 1; $i <= $sheetCount; $i++) {
        $xml .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $xml .= '</Types>';
    return $xml;
}

function reportXlsxRootRelsXml() {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';
}

function reportXlsxWorkbookRelsXml($sheetCount) {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    for ($i = 1; $i <= $sheetCount; $i++) {
        $xml .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
    }
    $xml .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    $xml .= '</Relationships>';
    return $xml;
}

function reportXlsxWorkbookXml($sheetNames) {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    foreach (array_values($sheetNames) as $index => $name) {
        $sheetId = $index + 1;
        $xml .= '<sheet name="' . reportXlsxEscape($name) . '" sheetId="' . $sheetId . '" r:id="rId' . $sheetId . '"/>';
    }
    $xml .= '</sheets></workbook>';
    return $xml;
}

function reportXlsxStylesXml() {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
        . '</styleSheet>';
}

function reportExcelXmlEscape($value) {
    return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, "UTF-8");
}

function reportExcelXmlSheet($name, $rows) {
    $xml = '<Worksheet ss:Name="' . reportExcelXmlEscape($name) . '">';
    $xml .= '<Table>';

    for ($i = 1; $i <= 17; $i++) {
        $width = 90;
        if (in_array($i, [1, 4, 9, 10, 11], true)) $width = 150;
        if (in_array($i, [2, 17], true)) $width = 90;
        if (in_array($i, [8, 12, 13, 14, 15, 16], true)) $width = 110;
        $xml .= '<Column ss:AutoFitWidth="0" ss:Width="' . $width . '"/>';
    }

    foreach (array_values($rows) as $rowIndex => $row) {
        $styleId = $rowIndex === 0 ? ' ss:StyleID="header"' : '';
        $xml .= '<Row>';

        foreach (array_values($row) as $value) {
            $xml .= '<Cell' . $styleId . '><Data ss:Type="String">' . reportExcelXmlEscape($value) . '</Data></Cell>';
        }

        $xml .= '</Row>';
    }

    $xml .= '</Table>';
    $xml .= '<WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><FreezePanes/><FrozenNoSplit/><SplitHorizontal>1</SplitHorizontal><TopRowBottomPane>1</TopRowBottomPane><ActivePane>2</ActivePane></WorksheetOptions>';
    $xml .= '</Worksheet>';

    return $xml;
}

function reportSendExcelXml($filename, $sheets) {
    $usedNames = [];
    $xml = '<?xml version="1.0" encoding="UTF-8"?>';
    $xml .= '<?mso-application progid="Excel.Sheet"?>';
    $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" '
        . 'xmlns:o="urn:schemas-microsoft-com:office:office" '
        . 'xmlns:x="urn:schemas-microsoft-com:office:excel" '
        . 'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" '
        . 'xmlns:html="http://www.w3.org/TR/REC-html40">';
    $xml .= '<Styles>';
    $xml .= '<Style ss:ID="Default" ss:Name="Normal"><Font ss:FontName="Calibri" ss:Size="11"/></Style>';
    $xml .= '<Style ss:ID="header"><Font ss:Bold="1"/><Interior ss:Color="#D9E8FF" ss:Pattern="Solid"/></Style>';
    $xml .= '</Styles>';

    foreach ($sheets as $name => $rows) {
        $safeName = reportXlsxSheetName($name, $usedNames);
        $xml .= reportExcelXmlSheet($safeName, $rows);
    }

    $xml .= '</Workbook>';

    header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
    header("Cache-Control: max-age=0");
    header("Content-Length: " . strlen($xml));

    echo $xml;
    exit;
}

function reportSendXlsx($filename, $sheets) {
    if (!class_exists("ZipArchive")) {
        $fallbackFilename = preg_replace('/\.xlsx$/i', '.xls', $filename);
        if ($fallbackFilename === $filename) {
            $fallbackFilename .= ".xls";
        }
        reportSendExcelXml($fallbackFilename, $sheets);
    }

    $usedNames = [];
    $sheetNames = [];
    $sheetRows = [];

    foreach ($sheets as $name => $rows) {
        $safeName = reportXlsxSheetName($name, $usedNames);
        $sheetNames[] = $safeName;
        $sheetRows[] = $rows;
    }

    $tempFile = tempnam(sys_get_temp_dir(), "ordesk_xlsx_");
    $zip = new ZipArchive();

    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        exit("Unable to create Excel export file.");
    }

    $zip->addFromString("[Content_Types].xml", reportXlsxContentTypesXml(count($sheetRows)));
    $zip->addFromString("_rels/.rels", reportXlsxRootRelsXml());
    $zip->addFromString("xl/workbook.xml", reportXlsxWorkbookXml($sheetNames));
    $zip->addFromString("xl/_rels/workbook.xml.rels", reportXlsxWorkbookRelsXml(count($sheetRows)));
    $zip->addFromString("xl/styles.xml", reportXlsxStylesXml());

    foreach ($sheetRows as $index => $rows) {
        $sheetNo = $index + 1;
        $zip->addFromString("xl/worksheets/sheet" . $sheetNo . ".xml", reportXlsxSheetXml($rows));
    }

    $zip->close();

    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
    header("Content-Length: " . filesize($tempFile));
    header("Cache-Control: max-age=0");

    readfile($tempFile);
    @unlink($tempFile);
    exit;
}

function reportToneClass($value) {
    $value = strtoupper(trim((string)$value));

    if (in_array($value, ["CRITICAL", "HIGH", "ERROR", "FAILED", "MISSING", "REJECTED", "CANCELLED"], true)) return "red";
    if (in_array($value, ["MEDIUM", "WARNING", "PENDING", "FOR_REVIEW", "DRAFT", "PREVIEW"], true)) return "orange";
    if (in_array($value, ["COMPLETED", "APPROVED", "IMPORTED", "SUCCESS", "DONE"], true)) return "green";
    if (in_array($value, ["ACTIVE", "OPEN", "INFO", "LOW"], true)) return "blue";

    return "gray";
}

function reportDateValue($value, $fallback) {
    $value = trim((string)$value);
    if ($value === "") return $fallback;

    $parsed = DateTime::createFromFormat("Y-m-d", $value);
    if (!$parsed || $parsed->format("Y-m-d") !== $value) {
        return $fallback;
    }

    return $value;
}

function reportDateInRange($value, $from, $to) {
    if (empty($value)) return false;

    $date = substr((string)$value, 0, 10);
    return $date >= $from && $date <= $to;
}

function reportAdminActorWhere($conn, $table, $email) {
    $conditions = [];

    if (adminControlColumnExists($conn, $table, "role")) {
        $conditions[] = "UPPER(role) = 'ADMIN'";
    }

    if ($email !== "" && adminControlColumnExists($conn, $table, "user_email")) {
        $conditions[] = "user_email = '" . mysqli_real_escape_string($conn, $email) . "'";
    }

    return count($conditions) > 0 ? "(" . implode(" OR ", $conditions) . ")" : "1=1";
}

function reportAdminDateWhere($conn, $column, $from, $to) {
    $safeFrom = mysqli_real_escape_string($conn, $from);
    $safeTo = mysqli_real_escape_string($conn, $to);

    return "DATE($column) >= '$safeFrom' AND DATE($column) <= '$safeTo'";
}

$branches = ["OFAR", "OGAL", "OMEG", "ORMI", "OMOA", "OBIC", "SWASIA"];
$adlReportBranches = ["OFAR", "OGAL", "OMEG", "ORMI", "OMOA", "OBIC"];
$statuses = ["DRAFT", "FOR_PMMD_PICKUP", "IN_TRANSIT", "HANDED_OVER", "SENT_TO_SM", "IN_STORAGE", "FOR_RECEIVE", "COMPLETED", "IN_USE", "CANCELLED"];

$department = strtoupper($_SESSION["department"] ?? "");
$report_type = strtolower(trim($_GET["type"] ?? ($_GET["report_type"] ?? "")));
$isSwAsiaReportUser = function_exists("ordesk_is_sw_asia_branch") && ordesk_is_sw_asia_branch();
$isAdlReportUser = function_exists("ordesk_is_adl_team") && ordesk_is_adl_team();
$isManagerOversight = function_exists("ordesk_is_manager_oversight") && ordesk_is_manager_oversight();
$reportBranchOptions = $isAdlReportUser ? $adlReportBranches : $branches;
$isBillingDepartmentUser = (function_exists("ordesk_is_billing_team") && ordesk_is_billing_team())
    || (($role === "STAFF" || $role === "MANAGER") && in_array($department, ["BILLING", "BILLING AND COLLECTION"], true));
$isStockReportViewer = $role === "STOCK_CONTROL_VIEWER" || $role === "CEO"; // V2.990 CEO = read-only Jobs Reports
$isCeoJobsDash = $role === "CEO"; // V2.991 CEO gets the executive Jobs Dashboard (helpers/ceo_jobs_dashboard.php); other roles unchanged
if ($isCeoJobsDash) require_once __DIR__ . "/helpers/ceo_jobs_dashboard.php";
$ceoPeriod = null;
$isStockReportUser = $isStockReportViewer
    || (function_exists("ordesk_is_stock_team") && ordesk_is_stock_team())
    || $role === "STOCK_CONTROL"
    || (($role === "STAFF" || $role === "MANAGER") && in_array($department, ["STOCK MANAGEMENT", "STOCK CONTROL"], true));

if ($report_type === "") {
    if ($role === "ADMIN") {
        $report_type = "admin";
    } elseif ($isSwAsiaReportUser || $isStockReportViewer || $isAdlReportUser || $isManagerOversight) {
        $report_type = "jobs";
    } elseif ($isBillingDepartmentUser) {
        $report_type = "billing";
    } else {
        $report_type = "pouch";
    }
}

$canViewJobsReport = in_array($role, ["ADMIN", "RETAIL"], true)
    || $isStockReportUser
    || $isAdlReportUser
    || $isManagerOversight;
$canViewBillingReport = $role === "ADMIN" || $isBillingDepartmentUser;
$canViewStockRequestReport = $role === "ADMIN" || $isManagerOversight || (!$isStockReportViewer && $isStockReportUser);

// PATCH 235: Department report isolation. Billing must never fall through to Pouch/Jobs.
// Existing SM/Branch report permissions are preserved; only Billing is isolated here.
if ($isStockReportViewer) {
    $allowedReportTypes = ["jobs"];
} elseif ($isManagerOversight && $role !== "ADMIN") {
    $allowedReportTypes = ["jobs", "pouch", "stock"];
} elseif ($isAdlReportUser && $role !== "ADMIN") {
    // ADL reporting only; operational module permissions remain unchanged.
    $allowedReportTypes = ["jobs", "pouch"];
} elseif ($isBillingDepartmentUser && $role !== "ADMIN") {
    $allowedReportTypes = ["billing"];
} else {
    $allowedReportTypes = $isSwAsiaReportUser ? ["jobs"] : ["pouch"];
    if ($canViewJobsReport && !in_array("jobs", $allowedReportTypes, true)) {
        $allowedReportTypes[] = "jobs";
    }
    if ($canViewBillingReport && !in_array("billing", $allowedReportTypes, true)) {
        $allowedReportTypes[] = "billing";
    }
    if ($canViewStockRequestReport && !in_array("stock", $allowedReportTypes, true)) {
        $allowedReportTypes[] = "stock";
    }
    if ($role === "ADMIN") {
        $allowedReportTypes[] = "admin";
    }
}

if (!in_array($report_type, $allowedReportTypes, true)) {
    if ($canViewBillingReport && $isBillingDepartmentUser) {
        $report_type = "billing";
    } else {
        $report_type = in_array("pouch", $allowedReportTypes, true) ? "pouch" : $allowedReportTypes[0];
    }
}

$isAdminReport = $role === "ADMIN" && $report_type === "admin";
$isJobsReport = $canViewJobsReport && $report_type === "jobs";
$isBillingReport = $canViewBillingReport && $report_type === "billing";
$isPouchReport = $report_type === "pouch";
$isStockRequestReport = $canViewStockRequestReport && $report_type === "stock";

$isJobsAdmin = $role === "ADMIN";
$isJobsSM = $isJobsAdmin || $isStockReportViewer || $isAdlReportUser || $isManagerOversight || (function_exists("ordesk_is_stock_team") ? ordesk_is_stock_team() : ($role === "STOCK_CONTROL"));
$isJobsBranch = $role === "RETAIL" && $branch !== "";
$isJobsBilling = $isJobsAdmin || $isBillingDepartmentUser;
$isJobsReadOnly = $isStockReportViewer || $isAdlReportUser;
$isStockReportReadOnly = $isManagerOversight && $role !== "ADMIN";


/* PATCH 313: Stock report data is derived from request records + immutable inventory movements. */
$stockReportFrom = date('Y-m-01');
$stockReportTo = date('Y-m-d');
$stockRequestTypeFilter = '';
$stockBranchFilter = '';
$stockItemFilter = '';
$stockStatusFilter = '';
$stockMovementFilter = '';
$stockSearch = '';
$stockRequestRows = [];
$stockMovementRows = [];
$stockInventoryRows = [];
$stockItemStats = [];
$stockBranchStats = [];
$stockSummary = ['requests'=>0,'branch_requests'=>0,'replenishments'=>0,'completed'=>0,'cancelled'=>0,'incoming_movements'=>0,'outgoing_movements'=>0,'reservation_movements'=>0,'adjustments'=>0];
$stockDetail = null;
$stockDetailItems = [];
$stockDetailLogs = [];
$stockManagerBranches = ['OGAL','OMOA','OFAR'];

function reportStockNum($value) {
    $n = (float)$value;
    if (abs($n - round($n)) < 0.00001) return number_format($n, 0, '.', ',');
    return rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.');
}
function reportStockUnit($unit) {
    $unit = strtoupper(trim((string)$unit));
    if ($unit === 'GRAM') return 'g';
    if ($unit === 'ML') return 'ML';
    if ($unit === 'LITER') return 'Liter';
    return 'pcs';
}
function reportStockInventoryIsLiquid($row) {
    $code = strtoupper(trim((string)($row['item_code'] ?? '')));
    return in_array($code,['SOLUTION_WHITE','SOLUTION_YELLOW','SOLUTION_ROSE'],true);
}
function reportStockInventoryUnit($row) {
    return reportStockInventoryIsLiquid($row) ? 'Liter' : reportStockUnit($row['unit_type'] ?? 'UNIT');
}
function reportStockInventoryQty($row,$value) {
    $qty=(float)$value;
    return reportStockInventoryIsLiquid($row) ? ($qty/1000.0) : $qty;
}
function reportStockRequestTypeLabel($type) {
    $map = ['BRANCH_MATERIAL'=>'Branch Materials','BRANCH_SOLUTION'=>'Goldsmith Items / Solutions','STOCK_REPLENISHMENT'=>'Stock Control Replenishment'];
    $type = strtoupper(trim((string)$type));
    return $map[$type] ?? ucwords(strtolower(str_replace('_',' ',$type)));
}
function reportStockMovementLabel($type) {
    $map = ['RESERVE'=>'Reserved','UNRESERVE'=>'Reservation Released','OUT_TO_POUCH'=>'Outgoing to Branch','REPLENISHMENT_RECEIVED'=>'Replenishment Received','MANUAL_STOCK_IN'=>'Manual Stock In','OPENING_STOCK'=>'Opening Stock','PHYSICAL_COUNT'=>'Physical Count Adjustment','ADMIN_ADJUSTMENT'=>'System Admin Adjustment','FULFILLMENT_RESERVATION_ADJUSTMENT'=>'Reservation Adjusted to Release Qty'];
    $type = strtoupper(trim((string)$type));
    return $map[$type] ?? ucwords(strtolower(str_replace('_',' ',$type)));
}
function reportStockRequestUnit($row) {
    $unit = strtoupper(trim((string)($row['unit_type'] ?? 'UNIT')));
    $size = max(0, (int)($row['size_ml'] ?? 0));
    if ($unit === 'ML' && $size === 1000) return '1 Liter / unit';
    if ($unit === 'ML' && $size > 0) return reportStockNum($size).' ML / unit';
    if ($unit === 'LITER') return 'Liter(s)';
    return reportStockUnit($unit);
}
function reportStockQtyText($row, $field) {
    $raw = $row[$field] ?? null;
    if ($raw === null || $raw === '') return '-';
    $qty = (float)$raw;
    $unit = strtoupper(trim((string)($row['unit_type'] ?? 'UNIT')));
    if ($unit === 'ML') {
        $size = max(0, (int)($row['size_ml'] ?? 0));
        if ($size === 1000) return '1 Liter × '.reportStockNum($qty).' = '.reportStockNum($qty).' Liter'.(abs($qty-1.0)<0.00001?'':'s');
        if ($size > 0) return reportStockNum($size).'ML × '.reportStockNum($qty).' = '.reportStockNum($qty*$size).' ML';
        return reportStockNum($qty).' ML';
    }
    if ($unit === 'LITER') return reportStockNum($qty).' Liter'.(abs($qty-1.0)<0.00001?'':'s');
    return reportStockNum($qty).' '.reportStockUnit($unit);
}
function reportStockBranchReleaseText($row) {
    $raw=$row['stock_release_qty']??null;if($raw===null||$raw==='')return '-';$qty=(float)$raw;$unit=strtoupper(trim((string)($row['unit_type']??'UNIT')));
    if($unit==='ML')return reportStockNum($qty).' ML';if($unit==='LITER')return reportStockNum($qty).' Liter'.(abs($qty-1.0)<0.00001?'':'s');return reportStockNum($qty).' '.reportStockUnit($unit);
}
function reportStockBranchRequestedBase($row) {
    $qty=(float)($row['requested_qty']??0);$unit=strtoupper(trim((string)($row['unit_type']??'UNIT')));if($unit==='ML')return $qty*max(0,(int)($row['size_ml']??0));return $qty;
}
function reportStockBranchRemainingText($row) {
    if(($row['stock_release_qty']??null)===null)return '-';$remaining=max(0,reportStockBranchRequestedBase($row)-(float)$row['stock_release_qty']);$copy=$row;$copy['stock_release_qty']=$remaining;return reportStockBranchReleaseText($copy);
}

function reportStockMovementQty($row) {
    $on = reportStockInventoryQty($row,(float)($row['on_hand_change'] ?? 0));
    $res = reportStockInventoryQty($row,(float)($row['reserved_change'] ?? 0));
    $unit = reportStockInventoryUnit($row);
    if (abs($on) > 0.00001) return ($on > 0 ? '+' : '').reportStockNum($on).' '.$unit;
    if (abs($res) > 0.00001) return ($res > 0 ? '+' : '').reportStockNum($res).' '.$unit.' reserved';
    return '0 '.$unit;
}
function reportStockStatusClass($status) {
    $status = strtoupper(trim((string)$status));
    if (in_array($status,['COMPLETED'],true)) return 'green';
    if (in_array($status,['CANCELLED','MANAGER_DECLINED'],true)) return 'red';
    if (in_array($status,['PENDING_MANAGER_APPROVAL','SUBMITTED','STOCK_PREPARING','ADMIN_PROCESSING'],true)) return 'orange';
    return 'blue';
}

if ($isStockRequestReport) {
    stockreq_ensure_schema($conn);
    $stockReportFrom = trim((string)($_GET['stock_from'] ?? date('Y-m-01')));
    $stockReportTo = trim((string)($_GET['stock_to'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$stockReportFrom)) $stockReportFrom = date('Y-m-01');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$stockReportTo)) $stockReportTo = date('Y-m-d');
    if ($stockReportFrom > $stockReportTo) $stockReportTo = $stockReportFrom;
    $stockRequestTypeFilter = strtoupper(trim((string)($_GET['stock_request_type'] ?? '')));
    $stockBranchFilter = strtoupper(trim((string)($_GET['stock_branch'] ?? '')));
    $stockItemFilter = strtoupper(trim((string)($_GET['stock_item'] ?? '')));
    $stockStatusFilter = strtoupper(trim((string)($_GET['stock_status'] ?? '')));
    $stockMovementFilter = strtoupper(trim((string)($_GET['stock_movement'] ?? '')));
    $stockSearch = trim((string)($_GET['stock_search'] ?? ''));

    $scopeRequest = '1=1';
    $scopeMovement = '1=1';
    if ($isManagerOversight && $role !== 'ADMIN') {
        $scopeRequest = "((r.request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND UPPER(COALESCE(r.branch,'')) IN ('OGAL','OMOA','OFAR')) OR r.request_type='STOCK_REPLENISHMENT')";
        $scopeMovement = "(m.request_id IS NULL OR r.request_type='STOCK_REPLENISHMENT' OR (r.request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND UPPER(COALESCE(r.branch,'')) IN ('OGAL','OMOA','OFAR')))";
    }
    $reqWhere = [$scopeRequest, "DATE(r.created_at)>='".mysqli_real_escape_string($conn,$stockReportFrom)."'", "DATE(r.created_at)<='".mysqli_real_escape_string($conn,$stockReportTo)."'"];
    if (in_array($stockRequestTypeFilter,['BRANCH_MATERIAL','BRANCH_SOLUTION','STOCK_REPLENISHMENT'],true)) $reqWhere[] = "r.request_type='".mysqli_real_escape_string($conn,$stockRequestTypeFilter)."'";
    if ($stockBranchFilter !== '') $reqWhere[] = "UPPER(COALESCE(r.branch,''))='".mysqli_real_escape_string($conn,$stockBranchFilter)."'";
    if ($stockItemFilter !== '') $reqWhere[] = "UPPER(i.item_code)='".mysqli_real_escape_string($conn,$stockItemFilter)."'";
    if ($stockStatusFilter !== '') $reqWhere[] = "UPPER(r.status)='".mysqli_real_escape_string($conn,$stockStatusFilter)."'";
    if ($stockSearch !== '') {
        $q = mysqli_real_escape_string($conn,'%'.$stockSearch.'%');
        $reqWhere[] = "(r.request_no LIKE '{$q}' OR COALESCE(r.branch,'') LIKE '{$q}' OR COALESCE(r.requested_by_name,'') LIKE '{$q}' OR COALESCE(r.pouch_code,'') LIKE '{$q}' OR i.item_name LIKE '{$q}')";
    }
    $reqSql = "SELECT r.*,i.id AS request_item_id,i.item_code,i.item_name,i.unit_type,i.size_ml,i.requested_qty,i.stock_release_qty,i.stock_control_note,i.approved_qty,i.released_qty,i.received_qty,i.manager_decision,i.manager_reason FROM stock_requests r INNER JOIN stock_request_items i ON i.request_id=r.id WHERE ".implode(' AND ',$reqWhere)." ORDER BY r.created_at DESC,r.id DESC,i.id ASC";
    $rq = mysqli_query($conn,$reqSql);
    while ($rq && ($row=mysqli_fetch_assoc($rq))) $stockRequestRows[]=$row;

    $moveWhere = [$scopeMovement, "DATE(m.created_at)>='".mysqli_real_escape_string($conn,$stockReportFrom)."'", "DATE(m.created_at)<='".mysqli_real_escape_string($conn,$stockReportTo)."'"];
    if ($stockItemFilter !== '') $moveWhere[] = "UPPER(m.item_code)='".mysqli_real_escape_string($conn,$stockItemFilter)."'";
    if ($stockMovementFilter !== '') $moveWhere[] = "UPPER(m.movement_type)='".mysqli_real_escape_string($conn,$stockMovementFilter)."'";
    if (in_array($stockRequestTypeFilter,['BRANCH_MATERIAL','BRANCH_SOLUTION','STOCK_REPLENISHMENT'],true)) $moveWhere[] = "UPPER(COALESCE(r.request_type,''))='".mysqli_real_escape_string($conn,$stockRequestTypeFilter)."'";
    if ($stockBranchFilter !== '') $moveWhere[] = "UPPER(COALESCE(r.branch,''))='".mysqli_real_escape_string($conn,$stockBranchFilter)."'";
    if ($stockStatusFilter !== '') $moveWhere[] = "UPPER(COALESCE(r.status,''))='".mysqli_real_escape_string($conn,$stockStatusFilter)."'";
    if ($stockSearch !== '') {
        $q = mysqli_real_escape_string($conn,'%'.$stockSearch.'%');
        $moveWhere[] = "(COALESCE(r.request_no,'') LIKE '{$q}' OR COALESCE(r.branch,'') LIKE '{$q}' OR inv.item_name LIKE '{$q}' OR COALESCE(r.pouch_code,'') LIKE '{$q}' OR COALESCE(m.note,'') LIKE '{$q}')";
    }
    $moveSql = "SELECT m.*,inv.item_name,inv.unit_type,r.request_no,r.request_type,r.branch,r.status,r.pouch_code FROM stock_inventory_movements m INNER JOIN stock_inventory inv ON inv.id=m.inventory_id LEFT JOIN stock_requests r ON r.id=m.request_id WHERE ".implode(' AND ',$moveWhere)." ORDER BY m.created_at DESC,m.id DESC";
    $mq = mysqli_query($conn,$moveSql);
    while ($mq && ($row=mysqli_fetch_assoc($mq))) $stockMovementRows[]=$row;

    $stockInventoryRows = stockreq_inventory_rows($conn);
    $uniqueRequests=[];$uniqueBranch=[];$uniqueReplenishment=[];$uniqueCompleted=[];$uniqueCancelled=[];
    foreach($stockRequestRows as $row){
        $id=(int)$row['id'];$uniqueRequests[$id]=1;
        if(in_array($row['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)){$uniqueBranch[$id]=1;$b=strtoupper((string)$row['branch']);if($b!=='')$stockBranchStats[$b][$id]=1;}
        if($row['request_type']==='STOCK_REPLENISHMENT')$uniqueReplenishment[$id]=1;
        if($row['status']==='COMPLETED')$uniqueCompleted[$id]=1;
        if(in_array($row['status'],['CANCELLED','MANAGER_DECLINED'],true))$uniqueCancelled[$id]=1;
    }
    $stockSummary['requests']=count($uniqueRequests);$stockSummary['branch_requests']=count($uniqueBranch);$stockSummary['replenishments']=count($uniqueReplenishment);$stockSummary['completed']=count($uniqueCompleted);$stockSummary['cancelled']=count($uniqueCancelled);
    foreach($stockRequestRows as $row){
        $code=$row['item_code'];
        if(!isset($stockItemStats[$code]))$stockItemStats[$code]=['item_code'=>$code,'item_name'=>$row['item_name'],'unit_type'=>$row['unit_type'],'incoming'=>0.0,'outgoing'=>0.0,'reserved'=>0.0,'released_reservation'=>0.0,'movement_count'=>0];
    }
    foreach($stockMovementRows as $row){
        $code=$row['item_code'];
        if(!isset($stockItemStats[$code]))$stockItemStats[$code]=['item_code'=>$code,'item_name'=>$row['item_name'],'unit_type'=>$row['unit_type'],'incoming'=>0.0,'outgoing'=>0.0,'reserved'=>0.0,'released_reservation'=>0.0,'movement_count'=>0];
        $on=(float)$row['on_hand_change'];$rv=(float)$row['reserved_change'];$movementType=strtoupper((string)$row['movement_type']);$stockItemStats[$code]['movement_count']++;
        if($movementType==='REPLENISHMENT_RECEIVED'&&$on>0){$stockItemStats[$code]['incoming']+=$on;$stockSummary['incoming_movements']++;}
        if($movementType==='OUT_TO_POUCH'&&$on<0){$stockItemStats[$code]['outgoing']+=abs($on);$stockSummary['outgoing_movements']++;}
        if($rv>0){$stockItemStats[$code]['reserved']+=$rv;$stockSummary['reservation_movements']++;}if($rv<0)$stockItemStats[$code]['released_reservation']+=abs($rv);
        if(in_array($movementType,['MANUAL_STOCK_IN','OPENING_STOCK','PHYSICAL_COUNT','ADMIN_ADJUSTMENT'],true))$stockSummary['adjustments']++;
    }
    foreach($stockBranchStats as $b=>$ids)$stockBranchStats[$b]=count($ids);
    arsort($stockBranchStats);
    $stockHasNarrowFilter = $stockRequestTypeFilter!=='' || $stockBranchFilter!=='' || $stockItemFilter!=='' || $stockStatusFilter!=='' || $stockMovementFilter!=='' || $stockSearch!=='';
    foreach($stockInventoryRows as $inv){
        $code=$inv['item_code'];
        if($stockHasNarrowFilter && !isset($stockItemStats[$code])) continue;
        if(!isset($stockItemStats[$code]))$stockItemStats[$code]=['item_code'=>$code,'item_name'=>$inv['item_name'],'unit_type'=>$inv['unit_type'],'incoming'=>0.0,'outgoing'=>0.0,'reserved'=>0.0,'released_reservation'=>0.0,'movement_count'=>0];
        $stockItemStats[$code]['on_hand']=(float)$inv['on_hand'];$stockItemStats[$code]['current_reserved']=(float)$inv['reserved'];$stockItemStats[$code]['available']=(float)$inv['available'];
    }

    $stockDetailId=max(0,(int)($_GET['stock_detail']??0));
    if($stockDetailId>0){
        foreach($stockRequestRows as $r){if((int)$r['id']===$stockDetailId){$stockDetail=$r;break;}}
        if($stockDetail){$stockDetailItems=stockreq_items($conn,$stockDetailId);$stockDetailLogs=stockreq_logs($conn,$stockDetailId);}
    }

    if (($_GET['export'] ?? '') === 'stock_summary_csv') {
        header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="ORDESK_Stock_Summary_'.$stockReportFrom.'_to_'.$stockReportTo.'.csv"');
        $out=fopen('php://output','w');fputs($out,"\xEF\xBB\xBF");fputcsv($out,['Item','Unit','Incoming','Outgoing','Reserved Added','Reservation Released','Current On Hand','Current Reserved','Current Available','Movement Records']);
        foreach($stockItemStats as $st)fputcsv($out,[$st['item_name'],reportStockInventoryUnit($st),reportStockInventoryQty($st,$st['incoming']),reportStockInventoryQty($st,$st['outgoing']),reportStockInventoryQty($st,$st['reserved']),reportStockInventoryQty($st,$st['released_reservation']),reportStockInventoryQty($st,$st['on_hand']??0),reportStockInventoryQty($st,$st['current_reserved']??0),reportStockInventoryQty($st,$st['available']??0),$st['movement_count']]);fclose($out);exit;
    }
    if (($_GET['export'] ?? '') === 'stock_detail_csv') {
        header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="ORDESK_Stock_Request_Detail_'.$stockReportFrom.'_to_'.$stockReportTo.'.csv"');
        $out=fopen('php://output','w');fputs($out,"\xEF\xBB\xBF");fputcsv($out,['Date','Request No','Request Type','Branch','Requested By','Item','Unit','Requested','Stock Control Release','Remaining / Unfulfilled','Fulfillment','Stock Control Item Note','Manager Approved','Admin Released','Received','Status','Pouch No','Manager','Purpose']);
        foreach($stockRequestRows as $r)fputcsv($out,[substr((string)$r['created_at'],0,19),$r['request_no'],reportStockRequestTypeLabel($r['request_type']),$r['branch'],$r['requested_by_name'],$r['item_name'],reportStockRequestUnit($r),reportStockQtyText($r,'requested_qty'),reportStockBranchReleaseText($r),reportStockBranchRemainingText($r),stockreq_fulfillment_label($r['fulfillment_status']??''),$r['stock_control_note'],reportStockQtyText($r,'approved_qty'),reportStockQtyText($r,'released_qty'),reportStockQtyText($r,'received_qty'),stockreq_status_label($r['status']),$r['pouch_code'],$r['manager_action_email'],$r['purpose']]);fclose($out);exit;
    }
}

$today = new DateTimeImmutable("today");
$weekStart = $today->modify("monday this week");
$weekEnd = $weekStart->modify("+6 days");
$report_from = reportDateValue($_GET["report_from"] ?? "", $weekStart->format("Y-m-d"));
$report_to = reportDateValue($_GET["report_to"] ?? "", $weekEnd->format("Y-m-d"));

if ($report_from > $report_to) {
    $report_to = $report_from;
}

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST" && ($_POST["action"] ?? "") === "mark_admin_issue") {
    if ($role !== "ADMIN") {
        http_response_code(403);
        exit("Only system administrators can review or fix system issues.");
    }

    $payload = adminControlIssuePayloadFromPost($_POST);

    if (adminControlSaveIssueResolution($conn, $payload)) {
        $label = $payload["resolution_status"] === "FIXED" ? "fixed" : "reviewed";
        reportFlash("success", "Issue marked as " . $label . ": " . ($payload["ticket_code"] ?: "-"));
    } else {
        reportFlash("error", "Unable to save issue review. Please try again.");
    }

    header("Location: reports.php?" . http_build_query([
        "report_from" => $report_from,
        "report_to" => $report_to
    ]));
    exit;
}

$search = trim($_GET["search"] ?? "");
$status_filter = trim($_GET["status_filter"] ?? "");
$branch_filter = trim($_GET["branch_filter"] ?? "");
$date_from = trim($_GET["date_from"] ?? "");
$date_to = trim($_GET["date_to"] ?? "");
$timeliness_filter = trim($_GET["timeliness_filter"] ?? "");
$courier_filter = strtoupper(trim($_GET["courier_filter"] ?? ""));
$aging_filter = strtolower(trim($_GET["aging_filter"] ?? ""));
$pouch_period = strtolower(trim($_GET["period"] ?? ""));

if ($isPouchReport) {
    $validPeriods = ["today", "7d", "month", "all", "custom"];
    if (!in_array($pouch_period, $validPeriods, true)) $pouch_period = "";
    if ($pouch_period === "" && $date_from === "" && $date_to === "") $pouch_period = "month";
    if ($pouch_period === "today") {
        $date_from = date("Y-m-d");
        $date_to = date("Y-m-d");
    } elseif ($pouch_period === "7d") {
        $date_from = date("Y-m-d", strtotime("-6 days"));
        $date_to = date("Y-m-d");
    } elseif ($pouch_period === "month") {
        $date_from = date("Y-m-01");
        $date_to = date("Y-m-d");
    } elseif ($pouch_period === "all") {
        $date_from = "";
        $date_to = "";
    } elseif ($pouch_period === "" && ($date_from !== "" || $date_to !== "")) {
        $pouch_period = "custom";
    }
}

// PATCH 301: ADL Jobs defaults to the current month for a fast first load.
// If ADL explicitly submits blank dates, the report remains all-time.
if ($isAdlReportUser && $isJobsReport
    && !array_key_exists("date_from", $_GET)
    && !array_key_exists("date_to", $_GET)) {
    $date_from = date("Y-m-01");
    $date_to = date("Y-m-d");
}

// PATCH 234: Professional Billing Reports workspace.
// Billing reports use the Billing Ticketing tables and remain separate from Jobs Billing.
$billingStatuses = ["PENDING", "APPROVED", "READY FOR DISPATCH", "IN TRANSIT", "RECEIVED", "COMPLETED", "NEED REVISION", "CANCELLED"];
$billingBranches = ["OFAR", "OBIC", "OGAL", "OMEG", "OMOA", "ORMI"];
$billing_status_filter = strtoupper(trim($_GET["billing_status"] ?? ""));
$billing_branch_filter = strtoupper(trim($_GET["billing_branch"] ?? ""));
$billing_direction_filter = strtolower(trim($_GET["billing_direction"] ?? ""));
$billing_search = trim($_GET["billing_search"] ?? "");

if (!in_array($billing_status_filter, $billingStatuses, true)) $billing_status_filter = "";
if (!in_array($billing_branch_filter, $billingBranches, true)) $billing_branch_filter = "";
if (!in_array($billing_direction_filter, ["request", "dispatch"], true)) $billing_direction_filter = "";

if ($isBillingReport) {
    if ($date_from === "") $date_from = date("Y-m-01");
    if ($date_to === "") $date_to = date("Y-m-d");
    if ($date_from > $date_to) $date_to = $date_from;
}

$billingRows = [];
$billingStatusCounts = array_fill_keys($billingStatuses, 0);
// PATCH 236: Keep Branch Request and Billing Dispatch stages separate so the report mirrors real user work.
$billingRequestStatusCounts = array_fill_keys($billingStatuses, 0);
$billingDispatchStatusCounts = array_fill_keys($billingStatuses, 0);
$billingBranchCounts = [];
$billingDirectionCounts = ["request" => 0, "dispatch" => 0];
$billingAgingCounts = ["0-1 Days" => 0, "2-3 Days" => 0, "4-5 Days" => 0, "6+ Days" => 0];
$billingActionCounts = [
    "Pending Review" => 0,
    "For Billing Receive" => 0,
    "Received / For Completion" => 0,
    "Need Revision" => 0,
    "4+ Days Open" => 0,
];
$billingDispatchMonitoringCounts = [
    "Ready for Dispatch" => 0,
    "In Transit / Awaiting Branch Receive" => 0,
    "Received by Branch / For Completion" => 0,
];
$billingOpenRows = [];
$billingLongOpenRows = [];
$billingTotal = 0;
$billingActiveTotal = 0;
$billingAttentionTotal = 0;
$billingCompletedThisMonth = 0;
$billingAverageTurnaroundDays = null;
$billingOldestOpenDays = 0;
$billingOldestOpenTicket = "";
$billingHighestBranchCode = "";
$billingHighestBranchCount = 0;
$billingHighestBranchLabel = "No data";
$billingBranchChartCounts = [];
$billingRequestTotal = 0;
$billingDispatchTotal = 0;
$billingItemsTableExists = $isBillingReport && reportTableExists($conn, "billing_ticket_items");

if ($isBillingReport && reportTableExists($conn, "billing_tickets")) {
    $billingWhere = [];
    $billingParams = [];
    $billingTypes = "";

    if ($date_from !== "") {
        $billingWhere[] = "DATE(bt.created_at) >= ?";
        $billingParams[] = $date_from;
        $billingTypes .= "s";
    }
    if ($date_to !== "") {
        $billingWhere[] = "DATE(bt.created_at) <= ?";
        $billingParams[] = $date_to;
        $billingTypes .= "s";
    }
    if ($billing_status_filter !== "") {
        $billingWhere[] = "UPPER(bt.status) = ?";
        $billingParams[] = $billing_status_filter;
        $billingTypes .= "s";
    }
    if ($billing_branch_filter !== "") {
        $billingWhere[] = "(CASE WHEN UPPER(bt.sender_branch) = 'BILLING' THEN UPPER(bt.receiver) ELSE UPPER(bt.sender_branch) END) = ?";
        $billingParams[] = $billing_branch_filter;
        $billingTypes .= "s";
    }
    if ($billing_direction_filter === "request") {
        $billingWhere[] = "UPPER(bt.receiver) = 'BILLING' AND UPPER(bt.sender_branch) <> 'BILLING'";
    } elseif ($billing_direction_filter === "dispatch") {
        $billingWhere[] = "UPPER(bt.sender_branch) = 'BILLING' AND UPPER(bt.receiver) <> 'BILLING'";
    }
    if ($billing_search !== "") {
        $like = "%" . $billing_search . "%";
        if ($billingItemsTableExists) {
            $billingWhere[] = "(bt.ticket_no LIKE ? OR bt.sender_branch LIKE ? OR bt.receiver LIKE ? OR bt.remarks LIKE ? OR EXISTS (SELECT 1 FROM billing_ticket_items bti_search WHERE bti_search.ticket_id = bt.id AND (bti_search.particulars LIKE ? OR bti_search.details LIKE ?)))";
            for ($i = 0; $i < 6; $i++) {
                $billingParams[] = $like;
                $billingTypes .= "s";
            }
        } else {
            $billingWhere[] = "(bt.ticket_no LIKE ? OR bt.sender_branch LIKE ? OR bt.receiver LIKE ? OR bt.remarks LIKE ?)";
            for ($i = 0; $i < 4; $i++) {
                $billingParams[] = $like;
                $billingTypes .= "s";
            }
        }
    }

    $billingSql = "SELECT bt.*";
    if ($billingItemsTableExists) {
        $billingSql .= ", (SELECT COUNT(*) FROM billing_ticket_items bti WHERE bti.ticket_id = bt.id) AS item_count";
    } else {
        $billingSql .= ", 0 AS item_count";
    }
    $billingSql .= " FROM billing_tickets bt";
    if (count($billingWhere) > 0) $billingSql .= " WHERE " . implode(" AND ", $billingWhere);
    $billingSql .= " ORDER BY bt.updated_at DESC, bt.id DESC LIMIT 500";

    $billingStmt = mysqli_prepare($conn, $billingSql);
    if ($billingStmt) {
        reportBindParams($billingStmt, $billingTypes, $billingParams);
        mysqli_stmt_execute($billingStmt);
        $billingResult = mysqli_stmt_get_result($billingStmt);
        if ($billingResult) {
            while ($billingRow = mysqli_fetch_assoc($billingResult)) $billingRows[] = $billingRow;
        }
    }

    $turnaroundSamples = [];
    $currentMonth = date("Y-m");

    foreach ($billingRows as $billingRow) {
        $billingTotal++;
        $status = strtoupper(trim((string)($billingRow["status"] ?? "")));
        if (isset($billingStatusCounts[$status])) $billingStatusCounts[$status]++;

        $direction = reportBillingDirection($billingRow);
        $billingDirectionCounts[$direction] = intval($billingDirectionCounts[$direction] ?? 0) + 1;
        if ($direction === "dispatch") {
            if (isset($billingDispatchStatusCounts[$status])) $billingDispatchStatusCounts[$status]++;
        } else {
            if (isset($billingRequestStatusCounts[$status])) $billingRequestStatusCounts[$status]++;
        }

        $counterpartBranch = reportBillingCounterpartBranch($billingRow);
        if ($counterpartBranch !== "" && $counterpartBranch !== "BILLING") {
            if (!isset($billingBranchCounts[$counterpartBranch])) $billingBranchCounts[$counterpartBranch] = 0;
            $billingBranchCounts[$counterpartBranch]++;
        }

        $isClosed = in_array($status, ["COMPLETED", "CANCELLED"], true);
        $ageDays = reportBillingAgeDays($billingRow["created_at"] ?? "");

        if (!$isClosed) {
            $billingActiveTotal++;
            $billingOpenRows[] = $billingRow;

            if ($ageDays <= 1) $billingAgingCounts["0-1 Days"]++;
            elseif ($ageDays <= 3) $billingAgingCounts["2-3 Days"]++;
            elseif ($ageDays <= 5) $billingAgingCounts["4-5 Days"]++;
            else $billingAgingCounts["6+ Days"]++;

            if ($ageDays >= 4) {
                $billingActionCounts["4+ Days Open"]++;
                $billingLongOpenRows[] = $billingRow;
            }

            if ($ageDays > $billingOldestOpenDays) {
                $billingOldestOpenDays = $ageDays;
                $billingOldestOpenTicket = (string)($billingRow["ticket_no"] ?? "");
            }
        }

        // PATCH 236: Action Required only contains work Billing can act on or follow up now.
        if ($direction === "request") {
            if ($status === "PENDING") $billingActionCounts["Pending Review"]++;
            elseif ($status === "APPROVED") $billingActionCounts["For Billing Receive"]++;
            elseif ($status === "NEED REVISION") $billingActionCounts["Need Revision"]++;
        }
        if ($status === "RECEIVED") {
            $billingActionCounts["Received / For Completion"]++;
        }

        // Dispatch-only states are monitoring stages, not mixed into the action queue.
        if ($direction === "dispatch") {
            if ($status === "READY FOR DISPATCH") $billingDispatchMonitoringCounts["Ready for Dispatch"]++;
            elseif ($status === "IN TRANSIT") $billingDispatchMonitoringCounts["In Transit / Awaiting Branch Receive"]++;
            elseif ($status === "RECEIVED") $billingDispatchMonitoringCounts["Received by Branch / For Completion"]++;
        }

        if ($status === "COMPLETED") {
            $completedDate = trim((string)($billingRow["completed_at"] ?? ""));
            if ($completedDate === "") $completedDate = trim((string)($billingRow["updated_at"] ?? ""));
            if ($completedDate !== "" && substr($completedDate, 0, 7) === $currentMonth) $billingCompletedThisMonth++;

            $createdTs = strtotime((string)($billingRow["created_at"] ?? ""));
            $completedTs = strtotime($completedDate);
            if ($createdTs && $completedTs && $completedTs >= $createdTs) {
                $turnaroundSamples[] = ($completedTs - $createdTs) / 86400;
            }
        }
    }

    $billingRequestTotal = intval($billingDirectionCounts["request"] ?? 0);
    $billingDispatchTotal = intval($billingDirectionCounts["dispatch"] ?? 0);
    $billingAttentionTotal = 0;
    foreach ($billingRows as $billingRow) {
        $status = strtoupper(trim((string)($billingRow["status"] ?? "")));
        if (in_array($status, ["COMPLETED", "CANCELLED"], true)) continue;
        $ageDays = reportBillingAgeDays($billingRow["created_at"] ?? "");
        if ($status === "NEED REVISION" || $ageDays >= 4) $billingAttentionTotal++;
    }

    if (count($turnaroundSamples) > 0) {
        $billingAverageTurnaroundDays = round(array_sum($turnaroundSamples) / count($turnaroundSamples), 1);
    }

    arsort($billingBranchCounts);
    if (count($billingBranchCounts) > 0) {
        $billingHighestBranchCode = array_key_first($billingBranchCounts);
        $billingHighestBranchCount = intval($billingBranchCounts[$billingHighestBranchCode] ?? 0);
        $billingHighestBranchLabel = function_exists("ordesk_branch_label") ? ordesk_branch_label($billingHighestBranchCode) : $billingHighestBranchCode;
    }

    if (count($billingBranchCounts) <= 8) {
        $billingBranchChartCounts = $billingBranchCounts;
    } else {
        $rank = 0;
        $others = 0;
        foreach ($billingBranchCounts as $code => $count) {
            $rank++;
            if ($rank <= 7) $billingBranchChartCounts[$code] = $count;
            else $others += intval($count);
        }
        if ($others > 0) $billingBranchChartCounts["__OTHERS__"] = $others;
    }
}

$billingExportQueryString = http_build_query([
    "type" => "billing",
    "date_from" => $date_from,
    "date_to" => $date_to,
    "billing_status" => $billing_status_filter,
    "billing_branch" => $billing_branch_filter,
    "billing_direction" => $billing_direction_filter,
    "billing_search" => $billing_search,
    "export" => "csv",
]);

$adminActivityRows = [];
$adminFileRows = [];
$adminTicketRows = [];
$adminIssues = [];
$adminIssueResolutionMap = [];
$adminResolvedRows = [];
$adminDepartmentRows = [];
$adminChartLabels = [];
$adminChartValues = [];
$adminActionsTotal = 0;
$adminFileActionsTotal = 0;
$adminTicketsMonitored = 0;
$adminIssuesTotal = 0;
$adminResolvedThisWeek = 0;
$adminSystemChecks = 0;
$adminCriticalHigh = 0;

if ($isAdminReport) {
    $dateClause = reportAdminDateWhere($conn, "created_at", $report_from, $report_to);

    if (adminControlTableExists($conn, "activity_logs")) {
        $actorClause = reportAdminActorWhere($conn, "activity_logs", $email);
        $activityWhere = $dateClause . " AND " . $actorClause;

        $adminActivityRows = adminControlRows(
            $conn,
            "SELECT module, action, reference_code, user_email, role, branch, details, created_at
             FROM activity_logs
             WHERE $activityWhere
             ORDER BY created_at DESC
             LIMIT 120"
        );

        $adminActionsTotal = adminControlCount($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE $activityWhere");

        $moduleColumn = adminControlColumnExists($conn, "activity_logs", "module") ? "module" : "";
        if ($moduleColumn !== "") {
            $adminModuleRows = adminControlRows(
                $conn,
                "SELECT COALESCE(NULLIF(module, ''), 'Activity') AS module_name, COUNT(*) AS total
                 FROM activity_logs
                 WHERE $activityWhere
                 GROUP BY COALESCE(NULLIF(module, ''), 'Activity')
                 ORDER BY total DESC
                 LIMIT 6"
            );

            foreach ($adminModuleRows as $moduleRow) {
                $adminChartLabels[] = $moduleRow["module_name"] ?? "Activity";
                $adminChartValues[] = intval($moduleRow["total"] ?? 0);
            }
        }

        $systemCheckWhere = $activityWhere . " AND (
            UPPER(module) LIKE '%SYSTEM%'
            OR UPPER(action) LIKE '%SYSTEM%'
            OR UPPER(details) LIKE '%SYSTEM CHECK%'
        )";
        $adminSystemChecks = adminControlCount($conn, "SELECT COUNT(*) AS total FROM activity_logs WHERE $systemCheckWhere");
    }

    if (adminControlTableExists($conn, "department_file_logs")) {
        $fileActorClause = reportAdminActorWhere($conn, "department_file_logs", $email);
        $fileWhere = reportAdminDateWhere($conn, "created_at", $report_from, $report_to) . " AND " . $fileActorClause;

        $adminFileRows = adminControlRows(
            $conn,
            "SELECT storage_scope, action, details, user_email, role, department, created_at
             FROM department_file_logs
             WHERE $fileWhere
             ORDER BY created_at DESC
             LIMIT 80"
        );

        $adminFileActionsTotal = adminControlCount($conn, "SELECT COUNT(*) AS total FROM department_file_logs WHERE $fileWhere");
    }

    $allAdminTickets = adminControlTicketRows($conn, 140);
    foreach ($allAdminTickets as $ticket) {
        $dateValue = $ticket["updated_at"] ?: ($ticket["created_at"] ?? "");
        if (reportDateInRange($dateValue, $report_from, $report_to)) {
            $adminTicketRows[] = $ticket;
        }
    }
    $adminTicketsMonitored = count($adminTicketRows);

    $adminIssues = adminControlDetectIssues($conn, 160);
    $adminIssueResolutionMap = adminControlLatestIssueResolutions($conn);
    $adminResolvedRows = adminControlRecentIssueResolutions($conn, $report_from, $report_to, 80);
    $adminResolvedThisWeek = count($adminResolvedRows);
    $adminIssuesTotal = count($adminIssues);
    foreach ($adminIssues as $issue) {
        $severity = strtoupper((string)($issue["severity"] ?? ""));
        if (in_array($severity, ["CRITICAL", "HIGH"], true)) {
            $adminCriticalHigh++;
        }
    }

    $adminDepartmentRows = adminControlDepartmentRows($conn);
    usort($adminDepartmentRows, function ($a, $b) {
        $issueCompare = intval($b["issues"] ?? 0) <=> intval($a["issues"] ?? 0);
        if ($issueCompare !== 0) return $issueCompare;
        return intval($b["active"] ?? 0) <=> intval($a["active"] ?? 0);
    });

    if (count($adminChartLabels) === 0) {
        $adminChartLabels = ["Admin Actions", "File Actions", "Tickets", "Issues", "System Checks"];
        $adminChartValues = [$adminActionsTotal, $adminFileActionsTotal, $adminTicketsMonitored, $adminIssuesTotal, $adminSystemChecks];
    }

    if (isset($_GET["export"]) && $_GET["export"] === "csv") {
        $filename = "admin_weekly_activity_" . $report_from . "_to_" . $report_to . ".csv";
        header("Content-Type: text/csv; charset=UTF-8");
        header("Content-Disposition: attachment; filename=\"$filename\"");

        $output = fopen("php://output", "w");
        fputcsv($output, ["ORDESK Admin Weekly Activity Report"]);
        fputcsv($output, ["Admin", $full_name ?: $email]);
        fputcsv($output, ["Coverage", $report_from . " to " . $report_to]);
        fputcsv($output, []);
        fputcsv($output, ["Summary", "Count"]);
        fputcsv($output, ["Admin Actions", $adminActionsTotal]);
        fputcsv($output, ["File Access Actions", $adminFileActionsTotal]);
        fputcsv($output, ["Tickets Monitored", $adminTicketsMonitored]);
        fputcsv($output, ["Issues Detected", $adminIssuesTotal]);
        fputcsv($output, ["Issue Reviews / Fixes", $adminResolvedThisWeek]);
        fputcsv($output, ["Critical / High Issues", $adminCriticalHigh]);
        fputcsv($output, ["System Checks", $adminSystemChecks]);

        fputcsv($output, []);
        fputcsv($output, ["Admin Actions Log"]);
        fputcsv($output, ["Date", "Admin/User", "Module", "Action", "Reference", "Details"]);
        foreach ($adminActivityRows as $row) {
            fputcsv($output, [
                $row["created_at"] ?? "",
                $row["user_email"] ?? "",
                $row["module"] ?? "",
                $row["action"] ?? "",
                $row["reference_code"] ?? "",
                $row["details"] ?? ""
            ]);
        }

        fputcsv($output, []);
        fputcsv($output, ["File Access Logs"]);
        fputcsv($output, ["Date", "User", "Scope", "Action", "Details"]);
        foreach ($adminFileRows as $row) {
            fputcsv($output, [
                $row["created_at"] ?? "",
                $row["user_email"] ?? "",
                $row["storage_scope"] ?? "",
                $row["action"] ?? "",
                $row["details"] ?? ""
            ]);
        }

        fputcsv($output, []);
        fputcsv($output, ["Issue Review / Fix Log"]);
        fputcsv($output, ["Date", "Status", "Ticket", "Module", "Issue", "Admin", "Remarks"]);
        foreach ($adminResolvedRows as $row) {
            fputcsv($output, [
                $row["created_at"] ?? "",
                $row["resolution_status"] ?? "",
                $row["ticket_code"] ?? "",
                $row["module"] ?? "",
                $row["issue_type"] ?? "",
                $row["resolved_by_email"] ?? "",
                $row["remarks"] ?? ""
            ]);
        }

        fputcsv($output, []);
        fputcsv($output, ["Department Monitoring"]);
        fputcsv($output, ["Department", "Module", "Active", "Completed", "Issues", "Last Activity"]);
        foreach ($adminDepartmentRows as $row) {
            fputcsv($output, [
                $row["department"] ?? "",
                $row["module"] ?? "",
                intval($row["active"] ?? 0),
                intval($row["completed"] ?? 0),
                intval($row["issues"] ?? 0),
                $row["last_activity"] ?? ""
            ]);
        }

        fclose($output);
        exit;
    }
}

$where = [];
$params = [];
$types = "";

if ($search !== "") {
    $where[] = "(p.pouch_code LIKE ? OR p.source_branch LIKE ? OR p.current_branch LIKE ? OR p.target_branch LIKE ? OR pi.item_code LIKE ? OR pi.category LIKE ?)";
    $like = "%" . $search . "%";
    for ($i = 0; $i < 6; $i++) {
        $params[] = $like;
        $types .= "s";
    }
}

if ($status_filter !== "") {
    $where[] = "p.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($isAdlReportUser && $branch_filter !== "" && !in_array($branch_filter, $adlReportBranches, true)) {
    $branch_filter = "";
}

if ($branch_filter !== "") {
    if ($isAdlReportUser && $branch_filter === "OMOA") {
        $where[] = "(UPPER(p.source_branch) IN ('OMOA','SWASIA') OR UPPER(p.current_branch) IN ('OMOA','SWASIA') OR UPPER(p.target_branch) IN ('OMOA','SWASIA'))";
    } else {
        $where[] = "(p.source_branch = ? OR p.current_branch = ? OR p.target_branch = ?)";
        $params[] = $branch_filter;
        $params[] = $branch_filter;
        $params[] = $branch_filter;
        $types .= "sss";
    }
}

if ($isAdlReportUser) {
    $where[] = "(UPPER(p.source_branch) IN ('OFAR','OGAL','OMEG','ORMI','OMOA','OBIC','SWASIA') OR UPPER(p.current_branch) IN ('OFAR','OGAL','OMEG','ORMI','OMOA','OBIC','SWASIA') OR UPPER(p.target_branch) IN ('OFAR','OGAL','OMEG','ORMI','OMOA','OBIC','SWASIA'))";
}

if ($date_from !== "") {
    $where[] = "DATE(p.created_at) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if ($date_to !== "") {
    $where[] = "DATE(p.created_at) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

if ($role === "RETAIL") {
    $where[] = "(p.source_branch = ? OR p.current_branch = ? OR p.target_branch = ?)";
    $params[] = $branch;
    $params[] = $branch;
    $params[] = $branch;
    $types .= "sss";
}

$sql = "SELECT 
            p.*,
            COUNT(pi.id) AS item_count,
            COALESCE(SUM(pi.quantity), 0) AS total_quantity,
            r.receipt_no,
            r.receiver_name,
            r.received_date,
            r.received_time,
            r.received_at,
            r.verification_code AS receiver_id_number,
            sl.transit_log_at,
            rl.route_start_at
        FROM pouches p
        LEFT JOIN pouch_items pi ON pi.pouch_id = p.id
        LEFT JOIN (
            SELECT pr1.*
            FROM pouch_receipts pr1
            INNER JOIN (
                SELECT pouch_id, MAX(id) AS latest_id
                FROM pouch_receipts
                GROUP BY pouch_id
            ) latest ON latest.latest_id = pr1.id
        ) r ON r.pouch_id = p.id
        LEFT JOIN (
            SELECT reference_code, MAX(created_at) AS transit_log_at
            FROM activity_logs
            WHERE module = 'POUCH_DELIVERY'
              AND action = 'PMMD_START_IN_TRANSIT' 
            GROUP BY reference_code
        ) sl ON sl.reference_code = p.pouch_code
        LEFT JOIN (
            SELECT reference_code, MAX(created_at) AS route_start_at
            FROM activity_logs
            WHERE module = 'POUCH_DELIVERY'
              AND action IN ('SEND_TO_SM', 'ASSIGN_TO_BRANCH')
            GROUP BY reference_code
        ) rl ON rl.reference_code = p.pouch_code";

if (count($where) > 0) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " GROUP BY p.id ORDER BY p.updated_at DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== "") {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$rows = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $info = reportPouchTimelinessInfo($row, 72);
        foreach ($info as $key => $value) {
            $row["timeliness_" . $key] = $value;
        }
        $rows[] = $row;
    }
}

if ($timeliness_filter !== "") {
    $rows = array_values(array_filter($rows, function ($row) use ($timeliness_filter) {
        return strcasecmp((string)($row["timeliness_timeliness"] ?? ""), $timeliness_filter) === 0;
    }));
}

if ($courier_filter !== "") {
    $rows = array_values(array_filter($rows, function ($row) use ($courier_filter) {
        $rowCourier = strtoupper(trim((string)($row["delivery_courier"] ?? "")));
        if ($courier_filter === "NOT_SET") return $rowCourier === "";
        return $rowCourier === $courier_filter;
    }));
}

if ($aging_filter !== "") {
    $validAging = ["0_24", "24_48", "48_72", "72_plus"];
    if (in_array($aging_filter, $validAging, true)) {
        $rows = array_values(array_filter($rows, function ($row) use ($aging_filter) {
            $status = strtoupper(trim((string)($row["status"] ?? "")));
            if (in_array($status, ["DRAFT", "COMPLETED", "IN_USE", "CANCELLED"], true)) return false;
            $hours = reportPouchDeliveryHours($row);
            if ($hours === null) return false;
            if ($aging_filter === "0_24") return $hours < 24;
            if ($aging_filter === "24_48") return $hours >= 24 && $hours < 48;
            if ($aging_filter === "48_72") return $hours >= 48 && $hours < 72;
            return $hours >= 72;
        }));
    } else {
        $aging_filter = "";
    }
}

if ($isPouchReport && isset($_GET["export"]) && $_GET["export"] === "csv") {
    $filename = "pouch_report_" . date("Ymd_His") . ".csv";
    header("Content-Type: text/csv; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");

    $output = fopen("php://output", "w");
    $pouchExportHeaders = ["Pouch Code", "Status"];
    if ($isAdlReportUser) $pouchExportHeaders[] = "Report Branch Group";
    $pouchExportHeaders = array_merge($pouchExportHeaders, ["Source", "Current", "Target", "Courier", "Item Count", "Total Quantity", "Delivery Start", "In Transit At", "72-Hour Deadline", "Receipt No", "Receiver", "Receiver ID Number", "Received At", "Delivery Timeliness", "Delivery Time", "Delay", "Created At", "Updated At"]);
    fputcsv($output, $pouchExportHeaders);

    foreach ($rows as $row) {
        $pouchExportRow = [
            $row["pouch_code"],
            $row["status"],
        ];
        if ($isAdlReportUser) $pouchExportRow[] = reportAdlPouchGroupBranch($row);
        $pouchExportRow = array_merge($pouchExportRow, [
            $row["source_branch"],
            $row["current_branch"],
            $row["target_branch"],
            reportPouchCourierLabel($row["delivery_courier"] ?? "", $row["delivery_courier_name"] ?? ""),
            $row["item_count"],
            $row["total_quantity"],
            reportPouchFormatTimestamp(reportPouchOperationalStartTimestamp($row)),
            $row["timeliness_sent_at"] ?? "-",
            $row["timeliness_deadline_at"] ?? "-",
            $row["receipt_no"],
            $row["receiver_name"],
            $row["receiver_id_number"] ?? "",
            $row["timeliness_received_at"] ?? "-",
            $row["timeliness_timeliness"] ?? "Not Tracked",
            reportPouchDeliveryTimeLabel($row),
            $row["timeliness_delay_label"] ?? "-",
            $row["created_at"],
            $row["updated_at"]
        ]);
        fputcsv($output, $pouchExportRow);
    }

    fclose($output);
    exit;
}

$jobStatuses = [
    "PENDING",
    "FOR_GOLDSMITH",
    "IN_GOLDSMITH_PROCESS",
    "IN_PROGRESS",
    "FOR_BILLING",
    "FOR_VERIFICATION",
    "WAITING_FINAL_PAYMENT",
    "FOR_BRANCH_RELEASE",
    "FOR_BRANCH_RECEIVE",
    "COMPLETED",
    "CANCELLED",
    "REJECTED",
    "SM_RECEIVED",
    "JOBS_RECEIVED",
    "RELEASED_TO_BRANCH",
    "BRANCH_RECEIVED",
    "FOR_FINAL_SM_CHECK",
    "FOR_AUDIT",
    "AUDIT_DONE",
    "PENDING_FINAL",
    "BILLING_DONE"
];
$jobOperationalStatuses = ["PENDING", "FOR_GOLDSMITH", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS", "FOR_BILLING", "FOR_VERIFICATION", "WAITING_FINAL_PAYMENT", "FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE", "COMPLETED", "CANCELLED", "REJECTED"];
$jobHistoricalStatuses = array_values(array_diff($jobStatuses, $jobOperationalStatuses));

// PATCH 350: Stock Control only needs the operational status groups it monitors most.
// Each friendly checkbox can represent more than one internal workflow status so the
// report stays simple without changing the underlying Jobs Ticketing workflow.
$jobStockStatusGroups = [
    "PENDING" => [
        "label" => "Pending",
        "statuses" => ["PENDING", "FOR_GOLDSMITH", "SM_RECEIVED", "JOBS_RECEIVED"],
    ],
    "GOLDSMITH_PROCESS" => [
        "label" => "Goldsmith Process",
        "statuses" => ["IN_GOLDSMITH_PROCESS", "IN_PROGRESS"],
    ],
    "COMPLETED" => [
        "label" => "Completed",
        // Report-only: Ready for Release jobs have finished Goldsmith work and count as Completed for Stock Control.
        "statuses" => ["COMPLETED", "FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE"],
    ],
    "CANCELLED" => [
        "label" => "Cancelled",
        "statuses" => ["CANCELLED"],
    ],
    "REJECTED" => [
        "label" => "Rejected",
        "statuses" => ["REJECTED"],
    ],
];
$useStockCompactJobStatusFilter = $isStockReportUser && !$isAdlReportUser;
// PATCH 351: For Stock Control Jobs Reports, the primary report dimensions use the same
// compact checkbox multi-select pattern as Job Status. Other roles retain their original
// single-select controls and query behavior.
$useStockJobsMultiFilters = $useStockCompactJobStatusFilter;

$jobItemCategories = ["RING", "EARRING", "PENDANT", "NECKLACE", "BRACELET", "LOCK", "WATCH"];
$jobServiceOptions = ["Resize to Bigger", "Resize to Smaller", "Soldering", "Plating", "Stone replacement", "Stone Setting", "Restring", "Lock Attachment", "Cut", "Buffing", "Cleaning", "MTO", "Engrave", "MTO-A", "Appraisal", "Diamond Test"];
$jobProcessGoldsmithOptions = ordesk_goldsmith_workspaces();
$jobActualGoldsmithOptions = [];
foreach (ordesk_goldsmith_actual_name_matrix() as $workspaceNames) {
    foreach ($workspaceNames as $actualName) {
        if (!in_array($actualName, $jobActualGoldsmithOptions, true)) $jobActualGoldsmithOptions[] = $actualName;
    }
}
sort($jobActualGoldsmithOptions, SORT_NATURAL | SORT_FLAG_CASE);

$jobRows = [];
$jobStatusCounts = [];
foreach ($jobStatuses as $s) {
    $jobStatusCounts[$s] = 0;
}
$jobServiceCounts = [];
$jobTotalQty = 0;

$job_search = trim($_GET["search"] ?? "");
$job_status_filter = trim(is_array($_GET["status_filter"] ?? null) ? "" : ($_GET["status_filter"] ?? ""));
$job_stock_status_groups = [];
if ($useStockCompactJobStatusFilter) {
    $requestedGroups = $_GET["job_status_group"] ?? [];
    if (!is_array($requestedGroups)) $requestedGroups = [$requestedGroups];
    foreach ($requestedGroups as $groupKey) {
        $groupKey = strtoupper(trim((string)$groupKey));
        if (isset($jobStockStatusGroups[$groupKey]) && !in_array($groupKey, $job_stock_status_groups, true)) {
            $job_stock_status_groups[] = $groupKey;
        }
    }
}
$job_branch_filter = trim(is_array($_GET["branch_filter"] ?? null) ? "" : ($_GET["branch_filter"] ?? ""));
$job_item_category_filter = trim($_GET["job_item_category"] ?? "");
$job_service_filter = trim(is_array($_GET["job_service"] ?? null) ? "" : ($_GET["job_service"] ?? ""));
$job_payment_filter = strtoupper(trim($_GET["job_payment_status"] ?? ""));
$job_process_goldsmith_filter = trim(is_array($_GET["job_process_goldsmith"] ?? null) ? "" : ($_GET["job_process_goldsmith"] ?? ""));
$job_actual_goldsmith_filter = trim(is_array($_GET["job_actual_goldsmith"] ?? null) ? "" : ($_GET["job_actual_goldsmith"] ?? ""));

// PATCH 351: validated Stock Control multi-filter selections. Empty selection means All.
$job_branch_filters = [];
$job_process_goldsmith_filters = [];
$job_actual_goldsmith_filters = [];
$job_service_filters = [];
if ($useStockJobsMultiFilters) {
    $requestedBranches = $_GET["job_branch_multi"] ?? [];
    if (!is_array($requestedBranches)) $requestedBranches = [$requestedBranches];
    foreach ($requestedBranches as $value) {
        $value = strtoupper(trim((string)$value));
        if ($value !== "" && in_array($value, $reportBranchOptions, true) && !in_array($value, $job_branch_filters, true)) $job_branch_filters[] = $value;
    }

    $requestedWorkspaces = $_GET["job_process_goldsmith_multi"] ?? [];
    if (!is_array($requestedWorkspaces)) $requestedWorkspaces = [$requestedWorkspaces];
    foreach ($requestedWorkspaces as $value) {
        $value = trim((string)$value);
        if ($value !== "" && in_array($value, $jobProcessGoldsmithOptions, true) && !in_array($value, $job_process_goldsmith_filters, true)) $job_process_goldsmith_filters[] = $value;
    }

    $requestedGoldsmiths = $_GET["job_actual_goldsmith_multi"] ?? [];
    if (!is_array($requestedGoldsmiths)) $requestedGoldsmiths = [$requestedGoldsmiths];
    foreach ($requestedGoldsmiths as $value) {
        $value = trim((string)$value);
        foreach ($jobActualGoldsmithOptions as $knownName) {
            if ($value !== "" && strcasecmp($value, $knownName) === 0 && !in_array($knownName, $job_actual_goldsmith_filters, true)) {
                $job_actual_goldsmith_filters[] = $knownName;
                break;
            }
        }
    }

    $requestedServices = $_GET["job_service_multi"] ?? [];
    if (!is_array($requestedServices)) $requestedServices = [$requestedServices];
    foreach ($requestedServices as $value) {
        $value = trim((string)$value);
        if ($value !== "" && in_array($value, $jobServiceOptions, true) && !in_array($value, $job_service_filters, true)) $job_service_filters[] = $value;
    }
}
$jobHasGoldsmithAccomplishments = $isJobsReport && reportTableExists($conn, "goldsmith_accomplishments");
$jobHasGoldsmithSupport = $isJobsReport && reportTableExists($conn, "job_goldsmith_support_sessions");

if ($isJobsReport && reportTableExists($conn, "job_tickets")) {
    $jobWhere = [];
    $jobParams = [];
    $jobTypes = "";

    if ($job_search !== "") {
        $like = "%" . $job_search . "%";
        $jobWhere[] = "(j.job_no LIKE ? OR j.customer_name LIKE ? OR j.rr_no LIKE ? OR j.alliance_no LIKE ? OR j.items_description LIKE ? OR j.job_services_breakdown LIKE ?)";
        for ($i = 0; $i < 6; $i++) {
            $jobParams[] = $like;
            $jobTypes .= "s";
        }
    }

    if ($useStockCompactJobStatusFilter && count($job_stock_status_groups) > 0) {
        $selectedInternalStatuses = [];
        foreach ($job_stock_status_groups as $groupKey) {
            foreach (($jobStockStatusGroups[$groupKey]["statuses"] ?? []) as $internalStatus) {
                if (!in_array($internalStatus, $selectedInternalStatuses, true)) $selectedInternalStatuses[] = $internalStatus;
            }
        }
        if (count($selectedInternalStatuses) > 0) {
            $jobWhere[] = "j.status IN (" . implode(",", array_fill(0, count($selectedInternalStatuses), "?")) . ")";
            foreach ($selectedInternalStatuses as $internalStatus) {
                $jobParams[] = $internalStatus;
                $jobTypes .= "s";
            }
        }
    } elseif ($job_status_filter !== "") {
        // Preserve the original exact-status filter for Admin, ADL, Branch, and legacy links.
        $jobWhere[] = "j.status = ?";
        $jobParams[] = $job_status_filter;
        $jobTypes .= "s";
    }

    if ($isAdlReportUser && $job_branch_filter !== "" && !in_array($job_branch_filter, $adlReportBranches, true)) {
        $job_branch_filter = "";
    }

    if ($useStockJobsMultiFilters && count($job_branch_filters) > 0 && !$isJobsBranch) {
        $jobWhere[] = "UPPER(j.request_branch) IN (" . implode(",", array_fill(0, count($job_branch_filters), "?")) . ")";
        foreach ($job_branch_filters as $selectedBranch) {
            $jobParams[] = $selectedBranch;
            $jobTypes .= "s";
        }
    } elseif ($job_branch_filter !== "" && !$isJobsBranch) {
        if ($isAdlReportUser && $job_branch_filter === "OMOA") {
            $jobWhere[] = "UPPER(j.request_branch) IN ('OMOA','SWASIA')";
        } else {
            $jobWhere[] = "j.request_branch = ?";
            $jobParams[] = $job_branch_filter;
            $jobTypes .= "s";
        }
    }

    if ($isAdlReportUser) {
        $jobWhere[] = "UPPER(j.request_branch) IN ('OFAR','OGAL','OMEG','ORMI','OMOA','OBIC','SWASIA')";
    }

    if ($job_item_category_filter !== "") {
        $jobWhere[] = "j.item_category = ?";
        $jobParams[] = $job_item_category_filter;
        $jobTypes .= "s";
    }

    if ($useStockJobsMultiFilters && count($job_service_filters) > 0) {
        $serviceOrClauses = [];
        foreach ($job_service_filters as $selectedService) {
            $likeService = "%" . $selectedService . "%";
            if ($selectedService === "Lock Attachment") {
                $legacyLikeService = "%Clasp Attachment / Replacement%";
                $serviceOrClauses[] = "(j.items_description LIKE ? OR j.job_services_breakdown LIKE ? OR j.items_description LIKE ? OR j.job_services_breakdown LIKE ?)";
                array_push($jobParams, $likeService, $likeService, $legacyLikeService, $legacyLikeService);
                $jobTypes .= "ssss";
            } else {
                $serviceOrClauses[] = "(j.items_description LIKE ? OR j.job_services_breakdown LIKE ?)";
                $jobParams[] = $likeService;
                $jobParams[] = $likeService;
                $jobTypes .= "ss";
            }
        }
        if (count($serviceOrClauses) > 0) $jobWhere[] = "(" . implode(" OR ", $serviceOrClauses) . ")";
    } elseif ($job_service_filter !== "") {
        $likeService = "%" . $job_service_filter . "%";
        if ($job_service_filter === "Lock Attachment") {
            $legacyLikeService = "%Clasp Attachment / Replacement%";
            $jobWhere[] = "(j.items_description LIKE ? OR j.job_services_breakdown LIKE ? OR j.items_description LIKE ? OR j.job_services_breakdown LIKE ?)";
            array_push($jobParams, $likeService, $likeService, $legacyLikeService, $legacyLikeService);
            $jobTypes .= "ssss";
        } else {
            $jobWhere[] = "(j.items_description LIKE ? OR j.job_services_breakdown LIKE ?)";
            $jobParams[] = $likeService;
            $jobParams[] = $likeService;
            $jobTypes .= "ss";
        }
    }

    if ($job_payment_filter !== "") {
        if ($job_payment_filter === "NO CHARGE") {
            $jobWhere[] = "UPPER(COALESCE(j.payment_status,'')) IN ('NO CHARGE / WARRANTY','NO CHARGE','WARRANTY')";
        } else {
            $jobWhere[] = "UPPER(COALESCE(j.payment_status,'')) = ?";
            $jobParams[] = $job_payment_filter;
            $jobTypes .= "s";
        }
    }

    if ($useStockJobsMultiFilters && count($job_process_goldsmith_filters) > 0) {
        $jobWhere[] = "j.process_goldsmith IN (" . implode(",", array_fill(0, count($job_process_goldsmith_filters), "?")) . ")";
        foreach ($job_process_goldsmith_filters as $selectedWorkspace) {
            $jobParams[] = $selectedWorkspace;
            $jobTypes .= "s";
        }
    } elseif ($job_process_goldsmith_filter !== "") {
        $jobWhere[] = "j.process_goldsmith = ?";
        $jobParams[] = $job_process_goldsmith_filter;
        $jobTypes .= "s";
    }

    if ($useStockJobsMultiFilters && count($job_actual_goldsmith_filters) > 0 && $jobHasGoldsmithAccomplishments) {
        $jobWhere[] = "EXISTS (SELECT 1 FROM goldsmith_accomplishments ga_filter WHERE ga_filter.job_id = j.id AND LOWER(TRIM(COALESCE(ga_filter.goldsmith_name,''))) IN (" . implode(",", array_fill(0, count($job_actual_goldsmith_filters), "?")) . "))";
        foreach ($job_actual_goldsmith_filters as $selectedGoldsmith) {
            $jobParams[] = strtolower($selectedGoldsmith);
            $jobTypes .= "s";
        }
    } elseif ($job_actual_goldsmith_filter !== "" && $jobHasGoldsmithAccomplishments) {
        $jobWhere[] = "EXISTS (SELECT 1 FROM goldsmith_accomplishments ga_filter WHERE ga_filter.job_id = j.id AND LOWER(TRIM(COALESCE(ga_filter.goldsmith_name,''))) = LOWER(?))";
        $jobParams[] = $job_actual_goldsmith_filter;
        $jobTypes .= "s";
    }

    if ($date_from !== "") {
        $jobWhere[] = "DATE(j.created_at) >= ?";
        $jobParams[] = $date_from;
        $jobTypes .= "s";
    }

    if ($date_to !== "") {
        $jobWhere[] = "DATE(j.created_at) <= ?";
        $jobParams[] = $date_to;
        $jobTypes .= "s";
    }

    // V2.991 CEO: period picker (Monthly/Quarterly/Yearly) becomes a created_at condition; filters above stay as the base for the chart.
    $ceoBaseWhere = $jobWhere; $ceoBaseParams = $jobParams; $ceoBaseTypes = $jobTypes;
    if ($isCeoJobsDash) {
        $ceoPeriod = ceojd_period_state($conn);
        $jobWhere[] = $ceoPeriod["sql"];
    }

    if ($isJobsBranch) {
        $jobWhere[] = "j.request_branch = ?";
        $jobParams[] = $branch;
        $jobTypes .= "s";
    } elseif ($isJobsBilling && !$isJobsAdmin) {
        $jobWhere[] = "(j.status IN ('FOR_BILLING','FOR_VERIFICATION','FOR_BRANCH_RELEASE','FOR_BRANCH_RECEIVE','WAITING_FINAL_PAYMENT','COMPLETED','CANCELLED') OR j.billing_date IS NOT NULL OR COALESCE(j.billing_status,'') <> '')";
    }

    $jobSql = "SELECT j.*";
    if ($jobHasGoldsmithAccomplishments) {
        $jobSql .= ", (SELECT MAX(NULLIF(TRIM(ga.goldsmith_name),'')) FROM goldsmith_accomplishments ga WHERE ga.job_id = j.id) AS report_actual_goldsmith";
    } else {
        $jobSql .= ", '' AS report_actual_goldsmith";
    }
    if ($jobHasGoldsmithSupport) {
        $jobSql .= ", COALESCE((SELECT CASE WHEN UPPER(COALESCE(gs.status,'')) IN ('ACTIVE','COMPLETED') THEN gs.handler_workspace ELSE '' END FROM job_goldsmith_support_sessions gs WHERE gs.job_id=j.id ORDER BY gs.id DESC LIMIT 1),'') AS report_support_handler";
    } else {
        $jobSql .= ", '' AS report_support_handler";
    }
    $jobSql .= " FROM job_tickets j";
    if (count($jobWhere) > 0) {
        $jobSql .= " WHERE " . implode(" AND ", $jobWhere);
    }
    $jobSql .= " ORDER BY j.updated_at DESC";
    if (!$isAdlReportUser && !$isCeoJobsDash) $jobSql .= " LIMIT 500"; // CEO dashboard must count every job (497+ already)

    $jobStmt = mysqli_prepare($conn, $jobSql);
    if ($jobStmt) {
        reportBindParams($jobStmt, $jobTypes, $jobParams);
        mysqli_stmt_execute($jobStmt);
        $jobResult = mysqli_stmt_get_result($jobStmt);

        if ($jobResult) {
            while ($row = mysqli_fetch_assoc($jobResult)) {
                $jobRows[] = $row;
            }
        }
    }
}

foreach ($jobRows as $jobRow) {
    $statusKey = strtoupper($jobRow["status"] ?? "");
    if (isset($jobStatusCounts[$statusKey])) {
        $jobStatusCounts[$statusKey]++;
    }

    $jobTotalQty += intval($jobRow["item_quantity"] ?? 0);

    $serviceCounts = reportParseJobServices($jobRow["items_description"] ?? "", $jobRow["job_services_breakdown"] ?? "");
    foreach ($serviceCounts as $service => $qty) {
        if (!isset($jobServiceCounts[$service])) $jobServiceCounts[$service] = 0;
        $jobServiceCounts[$service] += intval($qty);
    }
}
arsort($jobServiceCounts);

$jobServiceRows = [];
foreach ($jobRows as $jobRow) {
    $servicesForRows = reportJobServiceItemRows($jobRow["items_description"] ?? "", $jobRow["job_services_breakdown"] ?? "", $jobRow["item_category"] ?? "");

    if (count($servicesForRows) === 0) {
        $servicesForRows = [["item_no" => 1, "category" => ($jobRow["item_category"] ?? ""), "service" => (trim((string)($jobRow["items_description"] ?? "")) ?: "-")]];
    }

    $lineNo = 0;
    foreach ($servicesForRows as $serviceRow) {
        $lineNo++;
        $rowCopy = $jobRow;
        $rowCopy["_service_line_no"] = intval($serviceRow["item_no"] ?? 0) ?: $lineNo;
        $rowCopy["_item_category"] = trim((string)($serviceRow["category"] ?? ""));
        if ($rowCopy["_item_category"] === "") $rowCopy["_item_category"] = $jobRow["item_category"] ?? "";
        $rowCopy["_service_name"] = trim((string)($serviceRow["service"] ?? ""));
        $jobServiceRows[] = $rowCopy;
    }
}

$jobFilteredTotal = count($jobRows);
$jobSmProcessTotal = ($jobStatusCounts["FOR_GOLDSMITH"] ?? 0) + ($jobStatusCounts["IN_GOLDSMITH_PROCESS"] ?? 0);
$jobForBillingTotal = 0;
$jobBillingDoneTotal = 0;
$jobForBranchReleaseTotal = 0;
// Report-only: a Ready for Release job has finished Goldsmith work, so Stock Control reports count it as Completed.
// The Job status and workflow are not changed; Ready for Release also stays visible as its own stage.
$jobCompletedTotal = ($jobStatusCounts["COMPLETED"] ?? 0) + ($jobStatusCounts["FOR_BRANCH_RELEASE"] ?? 0) + ($jobStatusCounts["FOR_BRANCH_RECEIVE"] ?? 0);

foreach ($jobRows as $jobRow) {
    $jobStatus = strtoupper($jobRow["status"] ?? "");
    if (in_array($jobStatus, ["FOR_BILLING","FOR_VERIFICATION"], true) && empty($jobRow["billing_date"])) {
        $jobForBillingTotal++;
    }
    if (!empty($jobRow["billing_date"]) || trim((string)($jobRow["billing_status"] ?? "")) !== "") {
        $jobBillingDoneTotal++;
    }
    if (in_array($jobStatus, ["FOR_BRANCH_RELEASE","FOR_BRANCH_RECEIVE"], true)) {
        $jobForBranchReleaseTotal++;
    }
}

// PATCH 232: Professional SM Jobs Report dashboard metrics. These are report-only
// calculations and do not alter the Jobs workflow or transaction status.
$jobPendingGoldsmithTotal = 0;
$jobInProgressTotal = 0;
$jobBillingCheckTotal = 0;
$jobReadyReleaseTotal = 0;
$jobCancelledTotal = 0;
$jobOverdueTotal = 0;
$jobNoChargeTotal = 0;
$jobNoChargeReferenceValue = 0.0;
$jobWorkspaceCounts = [];
$jobActualGoldsmithCounts = [];
$jobBranchCounts = [];
$jobAgingCounts = ["0-2 Days" => 0, "3-5 Days" => 0, "6-7 Days" => 0, "8+ Days" => 0];
$jobOverdueRows = [];
$todayStart = strtotime(date("Y-m-d") . " 00:00:00");

foreach ($jobRows as $jobRow) {
    $status = strtoupper(trim((string)($jobRow["status"] ?? "")));
    $billingStatus = strtoupper(str_replace("_", " ", trim((string)($jobRow["billing_status"] ?? ""))));
    $isClosed = reportJobsIsClosedStatus($status);

    if (in_array($status, ["PENDING", "FOR_GOLDSMITH", "SM_RECEIVED", "JOBS_RECEIVED"], true)) $jobPendingGoldsmithTotal++;
    if (in_array($status, ["IN_GOLDSMITH_PROCESS", "IN_PROGRESS"], true)) $jobInProgressTotal++;
    if (in_array($status, ["FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE"], true)) $jobReadyReleaseTotal++;
    if (in_array($status, ["CANCELLED", "REJECTED"], true)) $jobCancelledTotal++;
    if (in_array(strtoupper(trim((string)($jobRow["payment_status"] ?? ""))), ["NO CHARGE / WARRANTY", "NO CHARGE", "WARRANTY"], true)) {
        $jobNoChargeTotal++;
        $jobNoChargeReferenceValue += max(0, floatval($jobRow["price"] ?? 0));
    }

    $billingPending = empty($jobRow["billing_date"]) && (
        in_array($status, ["FOR_BILLING", "FOR_VERIFICATION"], true)
        || in_array($billingStatus, ["FOR VERIFICATION", "PAYMENT FOR VERIFICATION"], true)
    );
    if ($billingPending) $jobBillingCheckTotal++;

    $workspace = ordesk_goldsmith_normalize_workspace($jobRow["process_goldsmith"] ?? $jobRow["goldsmith"] ?? "");
    if ($workspace !== "") {
        if (!isset($jobWorkspaceCounts[$workspace])) $jobWorkspaceCounts[$workspace] = 0;
        $jobWorkspaceCounts[$workspace]++;
    }

    $actualGoldsmith = trim((string)($jobRow["report_actual_goldsmith"] ?? ""));
    if ($actualGoldsmith !== "") {
        if (!isset($jobActualGoldsmithCounts[$actualGoldsmith])) $jobActualGoldsmithCounts[$actualGoldsmith] = 0;
        $jobActualGoldsmithCounts[$actualGoldsmith]++;
    }

    $branchCode = trim((string)($jobRow["request_branch"] ?? ""));
    if ($isAdlReportUser && $branchCode !== "") $branchCode = reportAdlGroupBranch($branchCode);
    if ($branchCode !== "") {
        if (!isset($jobBranchCounts[$branchCode])) $jobBranchCounts[$branchCode] = 0;
        $jobBranchCounts[$branchCode]++;
    }

    if (!$isClosed) {
        $createdTs = reportJobsSafeDateTimestamp($jobRow["created_at"] ?? "");
        if ($createdTs) {
            $ageDays = max(0, intval(floor(($todayStart - strtotime(date("Y-m-d", $createdTs) . " 00:00:00")) / 86400)));
            if ($ageDays <= 2) $jobAgingCounts["0-2 Days"]++;
            elseif ($ageDays <= 5) $jobAgingCounts["3-5 Days"]++;
            elseif ($ageDays <= 7) $jobAgingCounts["6-7 Days"]++;
            else $jobAgingCounts["8+ Days"]++;
        }

        $dueTs = reportJobsSafeDateTimestamp($jobRow["due_date"] ?? "");
        if ($dueTs) {
            $dueStart = strtotime(date("Y-m-d", $dueTs) . " 00:00:00");
            if ($dueStart < $todayStart) {
                $daysOverdue = max(1, intval(floor(($todayStart - $dueStart) / 86400)));
                $jobOverdueTotal++;
                $overdueCopy = $jobRow;
                $overdueCopy["_days_overdue"] = $daysOverdue;
                $overdueCopy["_first_service"] = "-";
                $overdueServices = reportJobServiceItemRows($jobRow["items_description"] ?? "", $jobRow["job_services_breakdown"] ?? "", $jobRow["item_category"] ?? "");
                if (count($overdueServices) > 0) {
                    $overdueCopy["_first_service"] = trim((string)($overdueServices[0]["service"] ?? "")) ?: "-";
                }
                $jobOverdueRows[] = $overdueCopy;
            }
        }
    }
}

arsort($jobWorkspaceCounts);
arsort($jobActualGoldsmithCounts);
arsort($jobBranchCounts);
usort($jobOverdueRows, function($a, $b) {
    return intval($b["_days_overdue"] ?? 0) <=> intval($a["_days_overdue"] ?? 0);
});

$jobActiveAgingTotal = array_sum($jobAgingCounts);
$jobWorkflowCounts = [
    "Pending Goldsmith" => $jobPendingGoldsmithTotal,
    "In Progress" => $jobInProgressTotal,
    "For Billing" => ($jobStatusCounts["FOR_BILLING"] ?? 0) + ($jobStatusCounts["FOR_VERIFICATION"] ?? 0),
    "Ready for Release" => $jobReadyReleaseTotal,
    "Completed" => $jobCompletedTotal,
    "Cancelled" => $jobCancelledTotal,
];

// PATCH 233: Main SM workflow intentionally excludes cancelled/legacy states so the operational flow stays readable.
// Report-only completed counts per Goldsmith Workspace and Actual Goldsmith (Ready for Release counts as completed).
$jobWorkspaceDoneCounts = [];
$jobActualDoneCounts = [];
foreach ($jobRows as $jobRow) {
    $doneStatus = strtoupper(trim((string)($jobRow["status"] ?? "")));
    if (in_array($doneStatus, ["CANCELLED", "REJECTED"], true)) continue;
    $goldsmithState = strtoupper(str_replace(" ", "_", trim((string)($jobRow["jobs_status_goldsmith"] ?? ""))));
    if (!in_array($doneStatus, ["COMPLETED", "FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE"], true)
        && empty($jobRow["goldsmith_completion_date"]) && !in_array($goldsmithState, ["COMPLETED", "COMPLETE"], true)) continue;
    $doneWorkspace = ordesk_goldsmith_normalize_workspace($jobRow["process_goldsmith"] ?? $jobRow["goldsmith"] ?? "");
    if ($doneWorkspace !== "") $jobWorkspaceDoneCounts[$doneWorkspace] = ($jobWorkspaceDoneCounts[$doneWorkspace] ?? 0) + 1;
    $doneActual = trim((string)($jobRow["report_actual_goldsmith"] ?? ""));
    if ($doneActual !== "") $jobActualDoneCounts[$doneActual] = ($jobActualDoneCounts[$doneActual] ?? 0) + 1;
}

$jobSmWorkflowCounts = [
    "Pending Goldsmith" => $jobPendingGoldsmithTotal,
    "In Progress" => $jobInProgressTotal,
    "For Billing" => $jobBillingCheckTotal,
    "Ready for Release" => $jobReadyReleaseTotal,
    "Completed" => $jobCompletedTotal,
];

// Keep the branch chart readable: top 7 branches plus one aggregated Others bar.
$jobBranchChartCounts = [];
if (count($jobBranchCounts) <= 8) {
    $jobBranchChartCounts = $jobBranchCounts;
} else {
    $branchRank = 0;
    $otherBranchTotal = 0;
    foreach ($jobBranchCounts as $branchCode => $count) {
        $branchRank++;
        if ($branchRank <= 7) $jobBranchChartCounts[$branchCode] = $count;
        else $otherBranchTotal += intval($count);
    }
    if ($otherBranchTotal > 0) $jobBranchChartCounts["__OTHERS__"] = $otherBranchTotal;
}

$jobHighestBranchCode = count($jobBranchCounts) > 0 ? array_keys($jobBranchCounts)[0] : "";
$jobHighestBranchCount = $jobHighestBranchCode !== "" ? intval($jobBranchCounts[$jobHighestBranchCode] ?? 0) : 0;
$jobHighestBranchLabel = $jobHighestBranchCode !== "" ? ($isAdlReportUser ? reportAdlGroupBranchLabel($jobHighestBranchCode) : (function_exists("ordesk_branch_label") ? ordesk_branch_label($jobHighestBranchCode) : $jobHighestBranchCode)) : "No data";
$jobBusiestWorkspaceCode = count($jobWorkspaceCounts) > 0 ? array_keys($jobWorkspaceCounts)[0] : "";
$jobBusiestWorkspaceCount = $jobBusiestWorkspaceCode !== "" ? intval($jobWorkspaceCounts[$jobBusiestWorkspaceCode] ?? 0) : 0;
$jobBusiestWorkspaceLabel = $jobBusiestWorkspaceCode !== "" ? ordesk_goldsmith_workspace_label($jobBusiestWorkspaceCode) : "No data";

$jobCompletedThisMonth = 0;
$jobProcessingDaySamples = [];
$currentReportMonth = date("Y-m");
foreach ($jobRows as $jobRow) {
    $status = strtoupper(trim((string)($jobRow["status"] ?? "")));
    if ($status === "COMPLETED") {
        $completedDate = trim((string)($jobRow["final_date"] ?? ""));
        if ($completedDate === "") $completedDate = trim((string)($jobRow["updated_at"] ?? ""));
        if ($completedDate !== "" && substr($completedDate, 0, 7) === $currentReportMonth) $jobCompletedThisMonth++;
    }

    $createdTs = reportJobsSafeDateTimestamp($jobRow["created_at"] ?? "");
    $goldsmithDoneTs = reportJobsSafeDateTimestamp($jobRow["goldsmith_completion_date"] ?? "");
    if ($createdTs && $goldsmithDoneTs) {
        $createdDayTs = strtotime(date("Y-m-d", $createdTs) . " 00:00:00");
        $goldsmithDoneDayTs = strtotime(date("Y-m-d", $goldsmithDoneTs) . " 00:00:00");
        if ($goldsmithDoneDayTs >= $createdDayTs) {
            $jobProcessingDaySamples[] = max(0, ($goldsmithDoneDayTs - $createdDayTs) / 86400);
        }
    }
}
$jobAverageProcessingDays = count($jobProcessingDaySamples) > 0 ? round(array_sum($jobProcessingDaySamples) / count($jobProcessingDaySamples), 1) : null;

$jobQueryString = http_build_query([
    "type" => "jobs",
    "search" => $job_search,
    "status_filter" => $useStockCompactJobStatusFilter ? "" : $job_status_filter,
    "job_status_group" => $useStockCompactJobStatusFilter ? $job_stock_status_groups : [],
    "branch_filter" => $useStockJobsMultiFilters ? "" : $job_branch_filter,
    "job_branch_multi" => $useStockJobsMultiFilters ? $job_branch_filters : [],
    "job_item_category" => $job_item_category_filter,
    "job_service" => $useStockJobsMultiFilters ? "" : $job_service_filter,
    "job_service_multi" => $useStockJobsMultiFilters ? $job_service_filters : [],
    "job_payment_status" => $job_payment_filter,
    "job_process_goldsmith" => $useStockJobsMultiFilters ? "" : $job_process_goldsmith_filter,
    "job_process_goldsmith_multi" => $useStockJobsMultiFilters ? $job_process_goldsmith_filters : [],
    "job_actual_goldsmith" => $useStockJobsMultiFilters ? "" : $job_actual_goldsmith_filter,
    "job_actual_goldsmith_multi" => $useStockJobsMultiFilters ? $job_actual_goldsmith_filters : [],
    "date_from" => $date_from,
    "date_to" => $date_to,
    "export" => "csv"
]);

$jobXlsxQueryString = http_build_query([
    "type" => "jobs",
    "search" => $job_search,
    "status_filter" => $useStockCompactJobStatusFilter ? "" : $job_status_filter,
    "job_status_group" => $useStockCompactJobStatusFilter ? $job_stock_status_groups : [],
    "branch_filter" => $useStockJobsMultiFilters ? "" : $job_branch_filter,
    "job_branch_multi" => $useStockJobsMultiFilters ? $job_branch_filters : [],
    "job_item_category" => $job_item_category_filter,
    "job_service" => $useStockJobsMultiFilters ? "" : $job_service_filter,
    "job_service_multi" => $useStockJobsMultiFilters ? $job_service_filters : [],
    "job_payment_status" => $job_payment_filter,
    "job_process_goldsmith" => $useStockJobsMultiFilters ? "" : $job_process_goldsmith_filter,
    "job_process_goldsmith_multi" => $useStockJobsMultiFilters ? $job_process_goldsmith_filters : [],
    "job_actual_goldsmith" => $useStockJobsMultiFilters ? "" : $job_actual_goldsmith_filter,
    "job_actual_goldsmith_multi" => $useStockJobsMultiFilters ? $job_actual_goldsmith_filters : [],
    "date_from" => $date_from,
    "date_to" => $date_to,
    "export" => "xlsx"
]);
if ($isCeoJobsDash) { // V2.991 exports mirror the dashboard period selection
    $ceoPeriodParams = ["cp_mode" => $_GET["cp_mode"] ?? "M"];
    if (isset($_GET["cp_set"])) { $ceoPeriodParams["cp_set"] = 1; $ceoPeriodParams["cp"] = is_array($_GET["cp"] ?? null) ? $_GET["cp"] : []; }
    $jobQueryString .= "&" . http_build_query($ceoPeriodParams);
    $jobXlsxQueryString .= "&" . http_build_query($ceoPeriodParams);
}

if ($isBillingReport && isset($_GET["export"]) && $_GET["export"] === "csv") {
    $filename = "billing_report_" . date("Ymd_His") . ".csv";
    header("Content-Type: text/csv; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");

    $output = fopen("php://output", "w");
    fputcsv($output, ["ORDESK Billing Report"]);
    fputcsv($output, ["Generated By", $full_name ?: $email]);
    fputcsv($output, ["Period", ($date_from ?: "All") . " to " . ($date_to ?: "All")]);
    fputcsv($output, []);
    fputcsv($output, ["Summary", "Count"]);
    fputcsv($output, ["Total Tickets", $billingTotal]);
    fputcsv($output, ["Pending Review", intval($billingRequestStatusCounts["PENDING"] ?? 0)]);
    fputcsv($output, ["For Billing Receive", intval($billingRequestStatusCounts["APPROVED"] ?? 0)]);
    fputcsv($output, ["Need Revision", intval($billingRequestStatusCounts["NEED REVISION"] ?? 0)]);
    fputcsv($output, ["Ready for Dispatch", intval($billingDispatchStatusCounts["READY FOR DISPATCH"] ?? 0)]);
    fputcsv($output, ["In Transit / Awaiting Branch Receive", intval($billingDispatchStatusCounts["IN TRANSIT"] ?? 0)]);
    fputcsv($output, ["Received / For Completion", intval($billingStatusCounts["RECEIVED"] ?? 0)]);
    fputcsv($output, ["Completed", intval($billingStatusCounts["COMPLETED"] ?? 0)]);
    fputcsv($output, ["4+ Days Open", intval($billingActionCounts["4+ Days Open"] ?? 0)]);
    fputcsv($output, []);
    fputcsv($output, ["Ticket No", "Created", "Direction", "Branch", "Status", "Items", "Age Days", "Remarks"]);

    foreach ($billingRows as $billingRow) {
        $status = strtoupper(trim((string)($billingRow["status"] ?? "")));
        $isClosed = in_array($status, ["COMPLETED", "CANCELLED"], true);
        fputcsv($output, [
            $billingRow["ticket_no"] ?? "",
            $billingRow["created_at"] ?? "",
            reportBillingDirectionLabel($billingRow),
            reportBillingCounterpartBranch($billingRow),
            reportBillingStatusLabel($status),
            intval($billingRow["item_count"] ?? 0),
            $isClosed ? "" : reportBillingAgeDays($billingRow["created_at"] ?? ""),
            $billingRow["remarks"] ?? "",
        ]);
    }

    fclose($output);
    exit;
}

if ($isJobsReport && isset($_GET["export"]) && $_GET["export"] === "csv") {
    $filename = "jobs_report_" . date("Ymd_His") . ".csv";
    header("Content-Type: text/csv; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");

    $output = fopen("php://output", "w");
    fputcsv($output, ["ORDESK Jobs Report"]);
    fputcsv($output, ["Generated By", $full_name ?: $email]);
    fputcsv($output, ["Role", $role . ($department ? " - " . $department : "")]);
    fputcsv($output, []);
    fputcsv($output, ["Summary", "Count"]);
    fputcsv($output, ["Total Jobs", $jobFilteredTotal]);
    fputcsv($output, ["Total Item Qty", $jobTotalQty]);

    if ($isJobsBilling && !$isJobsAdmin) {
        fputcsv($output, ["For Billing", $jobForBillingTotal]);
        fputcsv($output, ["Billing Done", $jobBillingDoneTotal]);
        fputcsv($output, ["For Branch Release", $jobForBranchReleaseTotal]);
    } elseif ($isJobsSM && !$isJobsAdmin) {
        fputcsv($output, ["Goldsmith Process", $jobSmProcessTotal]);
        fputcsv($output, ["Forwarded to Billing", $jobForBillingTotal]);
    } elseif ($isJobsAdmin) {
        fputcsv($output, ["Goldsmith Process", $jobSmProcessTotal]);
        fputcsv($output, ["For Billing", $jobForBillingTotal]);
        fputcsv($output, ["For Branch Release", $jobForBranchReleaseTotal]);
    } else {
        fputcsv($output, ["Goldsmith Process", $jobSmProcessTotal]);
        fputcsv($output, ["For Branch Release", $jobForBranchReleaseTotal]);
    }
    fputcsv($output, ["Completed", $jobCompletedTotal]);

    fputcsv($output, []);
    fputcsv($output, ["Job Services Breakdown"]);
    fputcsv($output, ["Job Service", "Total Count"]);
    foreach ($jobServiceCounts as $service => $qty) {
        fputcsv($output, [$service, $qty]);
    }

    fputcsv($output, []);
    fputcsv($output, ["Jobs List - One Row Per Job Service"]);
    $jobCsvHeaders = ["Job No", "Created"];
    if ($isAdlReportUser) $jobCsvHeaders = array_merge($jobCsvHeaders, ["Report Branch Group", "Original Branch"]);
    else $jobCsvHeaders[] = "Branch";
    $jobCsvHeaders = array_merge($jobCsvHeaders, ["Customer", "Contact #", "LWF #", "Alliance Number", "Item Category", "Item No.", "Job Service", "Goldsmith Workspace", "Handled By Workspace", "Actual Goldsmith", "Status", "Payment Status", "Billing Status", "Final / Legacy Status", "Updated"]);
    fputcsv($output, $jobCsvHeaders);
    foreach ($jobServiceRows as $jobRow) {
        $jobCsvRow = [
            $jobRow["job_no"] ?? "",
            substr((string)($jobRow["created_at"] ?? ""), 0, 10),
        ];
        if ($isAdlReportUser) {
            $jobCsvRow[] = reportAdlGroupBranch($jobRow["request_branch"] ?? "");
            $jobCsvRow[] = $jobRow["request_branch"] ?? "";
        } else {
            $jobCsvRow[] = $jobRow["request_branch"] ?? "";
        }
        $jobCsvRow = array_merge($jobCsvRow, [
            $jobRow["customer_name"] ?? "",
            $jobRow["contact_no"] ?? "",
            $jobRow["rr_no"] ?? "",
            $jobRow["alliance_no"] ?? "",
            ($jobRow["_item_category"] ?? $jobRow["item_category"] ?? ""),
            $jobRow["_service_line_no"] ?? "",
            $jobRow["_service_name"] ?? "",
            ordesk_goldsmith_workspace_label($jobRow["process_goldsmith"] ?? ""),
            !empty($jobRow["report_support_handler"]) ? ordesk_goldsmith_workspace_label($jobRow["report_support_handler"]) : "",
            $jobRow["report_actual_goldsmith"] ?? "",
            reportJobsDisplayStatus($jobRow["status"] ?? ""),
            $jobRow["payment_status"] ?? "",
            $jobRow["billing_status"] ?? "",
            $jobRow["final_status_white_copy"] ?? "",
            substr((string)($jobRow["updated_at"] ?? ""), 0, 10)
        ]);
        fputcsv($output, $jobCsvRow);
    }

    fclose($output);
    exit;
}

if ($isJobsReport && isset($_GET["export"]) && $_GET["export"] === "xlsx") {
    $headers = ["Job No", "Created"];
    if ($isAdlReportUser) $headers = array_merge($headers, ["Report Branch Group", "Original Branch"]);
    else $headers[] = "Branch";
    $headers = array_merge($headers, ["Customer", "Contact #", "LWF #", "Alliance Number", "Item Category", "Item No.", "Job Service", "Goldsmith Workspace", "Handled By Workspace", "Actual Goldsmith", "Status", "Payment Status", "Billing Status", "Final / Legacy Status", "Updated"]);

    $allJobRowsForXlsx = [$headers];
    $rowsByService = [];

    foreach ($jobServiceRows as $jobRow) {
        $serviceName = trim((string)($jobRow["_service_name"] ?? ""));
        if ($serviceName === "") $serviceName = "Unspecified";

        $xlsxRow = [
            $jobRow["job_no"] ?? "",
            substr((string)($jobRow["created_at"] ?? ""), 0, 10),
        ];
        if ($isAdlReportUser) {
            $xlsxRow[] = reportAdlGroupBranch($jobRow["request_branch"] ?? "");
            $xlsxRow[] = $jobRow["request_branch"] ?? "";
        } else {
            $xlsxRow[] = $jobRow["request_branch"] ?? "";
        }
        $xlsxRow = array_merge($xlsxRow, [
            $jobRow["customer_name"] ?? "",
            $jobRow["contact_no"] ?? "",
            $jobRow["rr_no"] ?? "",
            $jobRow["alliance_no"] ?? "",
            ($jobRow["_item_category"] ?? $jobRow["item_category"] ?? ""),
            $jobRow["_service_line_no"] ?? "",
            $serviceName,
            ordesk_goldsmith_workspace_label($jobRow["process_goldsmith"] ?? ""),
            !empty($jobRow["report_support_handler"]) ? ordesk_goldsmith_workspace_label($jobRow["report_support_handler"]) : "",
            $jobRow["report_actual_goldsmith"] ?? "",
            reportJobsDisplayStatus($jobRow["status"] ?? ""),
            $jobRow["payment_status"] ?? "",
            $jobRow["billing_status"] ?? "",
            $jobRow["final_status_white_copy"] ?? "",
            substr((string)($jobRow["updated_at"] ?? ""), 0, 10)
        ]);

        $allJobRowsForXlsx[] = $xlsxRow;

        if (!isset($rowsByService[$serviceName])) {
            $rowsByService[$serviceName] = [$headers];
        }
        $rowsByService[$serviceName][] = $xlsxRow;
    }

    ksort($rowsByService, SORT_NATURAL | SORT_FLAG_CASE);

    $summaryRows = [
        ["ORDESK Jobs Report"],
        ["Generated By", $full_name ?: $email],
        ["Role", $role . ($department ? " - " . $department : "")],
        ["Generated At", date("Y-m-d H:i:s")],
        [],
        ["Summary", "Count"],
        ["Total Jobs", $jobFilteredTotal],
        ["Total Item Qty", $jobTotalQty],
        ["Total Job Service Rows", count($jobServiceRows)]
    ];

    if ($isJobsBilling && !$isJobsAdmin) {
        $summaryRows[] = ["For Billing", $jobForBillingTotal];
        $summaryRows[] = ["Billing Done", $jobBillingDoneTotal];
        $summaryRows[] = ["For Branch Release", $jobForBranchReleaseTotal];
    } elseif ($isJobsSM && !$isJobsAdmin) {
        $summaryRows[] = ["Goldsmith Process", $jobSmProcessTotal];
        $summaryRows[] = ["Forwarded to Billing", $jobForBillingTotal];
    } elseif ($isJobsAdmin) {
        $summaryRows[] = ["Goldsmith Process", $jobSmProcessTotal];
        $summaryRows[] = ["For Billing", $jobForBillingTotal];
        $summaryRows[] = ["For Branch Release", $jobForBranchReleaseTotal];
    }

    $summaryRows[] = ["Completed", $jobCompletedTotal];
    $summaryRows[] = [];
    $summaryRows[] = ["Job Service", "Total Count"];

    foreach ($jobServiceCounts as $service => $qty) {
        $summaryRows[] = [$service, $qty];
    }

    $sheets = [
        "Summary" => $summaryRows,
        "All Jobs" => $allJobRowsForXlsx
    ];

    foreach ($rowsByService as $serviceName => $serviceRows) {
        $sheets[$serviceName] = $serviceRows;
    }

    reportSendXlsx("jobs_report_by_service_" . date("Ymd_His") . ".xlsx", $sheets);
}


$filtered_total = count($rows);
$statusCounts = [];
foreach ($statuses as $s) {
    $statusCounts[$s] = 0;
}

$total_items_qty = 0;
$on_time_total = 0;
$late_received_total = 0;
$transit_overdue_total = 0;
$in_transit_on_time_total = 0;
$awaiting_pickup_total = 0;
$not_tracked_total = 0;
$total_receive_hours = 0;
$total_receive_count = 0;
$branchPouchCounts = [];
$courierStats = [];
$agingBuckets = ["0-24 hrs" => 0, "24-48 hrs" => 0, "48-72 hrs" => 0, "72+ hrs" => 0];
$needsAttentionRows = [];

foreach ($rows as &$row) {
    $status = strtoupper((string)($row["status"] ?? ""));
    if (isset($statusCounts[$status])) $statusCounts[$status]++;
    $total_items_qty += intval($row["total_quantity"] ?? 0);

    $timeliness = $row["timeliness_timeliness"] ?? "Not Tracked";
    if ($timeliness === "Received On Time") $on_time_total++;
    elseif ($timeliness === "Late Received") $late_received_total++;
    elseif ($timeliness === "Transit Overdue") $transit_overdue_total++;
    elseif ($timeliness === "In Transit – On Time") $in_transit_on_time_total++;
    elseif ($timeliness === "Awaiting Pickup") $awaiting_pickup_total++;
    else $not_tracked_total++;

    $sentTs = reportPouchParseTimestamp($row["timeliness_sent_at"] ?? "");
    $receivedTs = reportPouchParseTimestamp($row["timeliness_received_at"] ?? "");
    if ($sentTs && $receivedTs && $receivedTs >= $sentTs) {
        $total_receive_hours += (($receivedTs - $sentTs) / 3600);
        $total_receive_count++;
    }

    $branchKey = $isAdlReportUser ? reportAdlPouchGroupBranch($row) : reportPouchPrimaryBranch($row);
    if ($branchKey !== "UNASSIGNED") $branchPouchCounts[$branchKey] = ($branchPouchCounts[$branchKey] ?? 0) + 1;

    $courierCode = strtoupper(trim((string)($row["delivery_courier"] ?? "")));
    $courierKey = $courierCode !== "" ? $courierCode : "NOT_SET";
    if (!isset($courierStats[$courierKey])) {
        $courierStats[$courierKey] = ["total" => 0, "completed" => 0, "open" => 0, "delivery_hours" => 0.0, "delivery_count" => 0];
    }
    $courierStats[$courierKey]["total"]++;
    if (in_array($status, ["COMPLETED", "IN_USE"], true)) $courierStats[$courierKey]["completed"]++;
    else if (!in_array($status, ["DRAFT", "CANCELLED"], true)) $courierStats[$courierKey]["open"]++;
    $deliveryHours = reportPouchDeliveryHours($row);
    if ($deliveryHours !== null && $receivedTs) {
        $courierStats[$courierKey]["delivery_hours"] += $deliveryHours;
        $courierStats[$courierKey]["delivery_count"]++;
    }

    if (!in_array($status, ["DRAFT", "COMPLETED", "IN_USE", "CANCELLED"], true)) {
        $activeHours = reportPouchDeliveryHours($row);
        if ($activeHours !== null) {
            if ($activeHours < 24) $agingBuckets["0-24 hrs"]++;
            elseif ($activeHours < 48) $agingBuckets["24-48 hrs"]++;
            elseif ($activeHours < 72) $agingBuckets["48-72 hrs"]++;
            else $agingBuckets["72+ hrs"]++;
        }
    }

    $attentionReason = reportPouchAttentionReason($row);
    $row["report_attention_reason"] = $attentionReason;
    $row["report_delivery_time"] = reportPouchDeliveryTimeLabel($row);
    if ($attentionReason !== "") $needsAttentionRows[] = $row;
}
unset($row);

arsort($branchPouchCounts);
uasort($courierStats, function ($a, $b) { return ($b["total"] ?? 0) <=> ($a["total"] ?? 0); });
usort($needsAttentionRows, function ($a, $b) {
    $aOver = ($a["timeliness_timeliness"] ?? "") === "Transit Overdue" ? 1 : 0;
    $bOver = ($b["timeliness_timeliness"] ?? "") === "Transit Overdue" ? 1 : 0;
    if ($aOver !== $bOver) return $bOver <=> $aOver;
    return strcmp((string)($b["updated_at"] ?? ""), (string)($a["updated_at"] ?? ""));
});

$pending_total = ($statusCounts["FOR_PMMD_PICKUP"] ?? 0)
    + ($statusCounts["IN_TRANSIT"] ?? 0)
    + ($statusCounts["HANDED_OVER"] ?? 0)
    + ($statusCounts["SENT_TO_SM"] ?? 0)
    + ($statusCounts["FOR_RECEIVE"] ?? 0);
$completed_total = ($statusCounts["COMPLETED"] ?? 0) + ($statusCounts["IN_USE"] ?? 0);
$in_transit_total = ($statusCounts["IN_TRANSIT"] ?? 0) + ($statusCounts["HANDED_OVER"] ?? 0);
$for_receive_total = $statusCounts["FOR_RECEIVE"] ?? 0;
$average_receive_hours = $total_receive_count > 0 ? round($total_receive_hours / $total_receive_count, 1) : 0;
$tracked_received_total = $on_time_total + $late_received_total;
$on_time_rate = $tracked_received_total > 0 ? round(($on_time_total / $tracked_received_total) * 100, 1) : 0;
$needs_attention_total = count($needsAttentionRows);
$agingActiveTotal = array_sum($agingBuckets);
$topBranchPouchCounts = array_slice($branchPouchCounts, 0, 7, true);
$maxBranchPouchCount = max(1, count($topBranchPouchCounts) > 0 ? max($topBranchPouchCounts) : 1);
$pouchHighestBranchCode = count($branchPouchCounts) > 0 ? array_key_first($branchPouchCounts) : "";
$pouchHighestBranchCount = $pouchHighestBranchCode !== "" ? intval($branchPouchCounts[$pouchHighestBranchCode] ?? 0) : 0;
$pouchHighestBranchLabel = $pouchHighestBranchCode !== ""
    ? ($isAdlReportUser ? reportAdlGroupBranchLabel($pouchHighestBranchCode) : (function_exists("ordesk_branch_label") ? ordesk_branch_label($pouchHighestBranchCode) : $pouchHighestBranchCode))
    : "No data";
$pouchBusiestCourierCode = count($courierStats) > 0 ? array_key_first($courierStats) : "";
$pouchBusiestCourierCount = $pouchBusiestCourierCode !== "" ? intval($courierStats[$pouchBusiestCourierCode]["total"] ?? 0) : 0;
$pouchBusiestCourierLabel = $pouchBusiestCourierCode !== ""
    ? ($pouchBusiestCourierCode === "NOT_SET" ? "Courier Not Set" : reportPouchCourierLabel($pouchBusiestCourierCode))
    : "No data";
$pouchForDispatchTotal = intval($statusCounts["FOR_PMMD_PICKUP"] ?? 0);

$pouchExecutiveSummary = "72-hour performance: "
    . ($tracked_received_total > 0 ? number_format($on_time_rate, 1) . "% on time" : "no completed tracked deliveries")
    . " • " . intval($transit_overdue_total) . " overdue"
    . " • Average receive time " . ($average_receive_hours > 0 ? number_format($average_receive_hours, 1) . " hrs" : "not available") . ".";

$pouchFilterParams = [
    "type" => "pouch",
    "search" => $search,
    "status_filter" => $status_filter,
    "branch_filter" => $branch_filter,
    "courier_filter" => $courier_filter,
    "aging_filter" => $aging_filter,
    "date_from" => $date_from,
    "date_to" => $date_to,
    "timeliness_filter" => $timeliness_filter,
    "period" => $pouch_period,
];
$queryString = http_build_query(array_merge($pouchFilterParams, ["export" => "csv"]));
$pouchXlsxQueryString = http_build_query(array_merge($pouchFilterParams, ["export" => "xlsx"]));

if ($isPouchReport && isset($_GET["export"]) && $_GET["export"] === "xlsx") {
    $pouchXlsxHeaders = ["Pouch Code", "Status"];
    if ($isAdlReportUser) $pouchXlsxHeaders[] = "Report Branch Group";
    $pouchXlsxHeaders = array_merge($pouchXlsxHeaders, ["Source", "Current", "Target", "Courier", "Item Count", "Total Quantity", "Delivery Start", "In Transit At", "72-Hour Deadline", "Receipt No", "Receiver", "Received At", "Delivery Status", "Delivery Time", "Created At", "Updated At"]);
    $pouchXlsxRows = [$pouchXlsxHeaders];
    foreach ($rows as $row) {
        $line = [$row["pouch_code"] ?? "", reportPouchStatusLabel($row["status"] ?? "")];
        if ($isAdlReportUser) $line[] = reportAdlPouchGroupBranch($row);
        $line = array_merge($line, [
            $row["source_branch"] ?? "", $row["current_branch"] ?? "", $row["target_branch"] ?? "",
            reportPouchCourierLabel($row["delivery_courier"] ?? "", $row["delivery_courier_name"] ?? ""),
            intval($row["item_count"] ?? 0), intval($row["total_quantity"] ?? 0),
            reportPouchFormatTimestamp(reportPouchOperationalStartTimestamp($row)),
            $row["timeliness_sent_at"] ?? "-", $row["timeliness_deadline_at"] ?? "-",
            $row["receipt_no"] ?? "", $row["receiver_name"] ?? "", $row["timeliness_received_at"] ?? "-",
            reportPouchTimelinessLabel($row["timeliness_timeliness"] ?? "Not Tracked"),
            reportPouchDeliveryTimeLabel($row), $row["created_at"] ?? "", $row["updated_at"] ?? ""
        ]);
        $pouchXlsxRows[] = $line;
    }
    $pouchSummaryRows = [
        ["ORDESK Pouch Delivery Report"],
        ["Generated By", $full_name ?: $email],
        ["Generated At", date("Y-m-d H:i:s")],
        ["Period", ($date_from ?: "All") . " to " . ($date_to ?: "All")],
        [],
        ["Summary", "Count"],
        ["Total Pouches", $filtered_total],
        ["For Dispatch", $pouchForDispatchTotal],
        ["In Transit", $in_transit_total],
        ["For Receive", $for_receive_total],
        ["Completed", $completed_total],
        ["Overdue Deliveries", $transit_overdue_total],
        ["Needs Attention", $needs_attention_total],
        ["Highest Volume Branch", $pouchHighestBranchLabel . " - " . $pouchHighestBranchCount],
        ["Average Receive Time", $average_receive_hours > 0 ? number_format($average_receive_hours, 1) . " hrs" : "-"]
    ];
    reportSendXlsx("pouch_report_" . date("Ymd_His") . ".xlsx", ["Summary" => $pouchSummaryRows, "Pouches" => $pouchXlsxRows]);
}

$pouchTimelinessLabels = ["Received On Time", "Late Received", "Transit Overdue", "In Transit – On Time", "Awaiting Pickup", "Not Tracked"];
$pouchTimelinessValues = [$on_time_total, $late_received_total, $transit_overdue_total, $in_transit_on_time_total, $awaiting_pickup_total, $not_tracked_total];
$chartLabelsJson = $isAdminReport ? json_encode($adminChartLabels) : ($isJobsReport ? json_encode(array_keys($jobWorkflowCounts)) : json_encode($pouchTimelinessLabels));
$chartValuesJson = $isAdminReport ? json_encode($adminChartValues) : ($isJobsReport ? json_encode(array_values($jobWorkflowCounts)) : json_encode($pouchTimelinessValues));
$adminQueryString = http_build_query([
    "report_from" => $report_from,
    "report_to" => $report_to,
    "export" => "csv"
]);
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
    <title><?php echo $isAdminReport ? "Admin Weekly Activity Report" : ($isBillingReport ? "Billing Reports" : ($isStockRequestReport ? "Stock Reports" : ($isJobsReport ? ($isCeoJobsDash ? "Jobs Dashboard" : "Jobs Reports") : "Reports"))); ?> | ORDESK</title>
    <?php if ($isCeoJobsDash && $isJobsReport): ?><link rel="stylesheet" href="assets/ceo_jobs_dashboard.css?v=2.991"><?php endif; ?>
    <style>
        * { box-sizing: border-box; font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
        body { margin: 0; background: #f4f7fb; color: #0b2453; }
        .sidebar { width: 260px; height: 100vh; position: fixed; left: 0; top: 0; background: linear-gradient(180deg, #2e5dbd, #244a95); color: white; padding: 25px 18px; }
        .sidebar h2 { margin: 0 0 30px; font-size: 20px; }
        .sidebar a { display: block; color: white; text-decoration: none; padding: 12px 14px; margin-bottom: 8px; border-radius: 10px; font-size: 14px; }
        .sidebar a:hover, .sidebar a.active { background: rgba(255,255,255,0.18); }
        .main { margin-left: 260px; padding: 30px; }
        .page-header { background: white; padding: 26px; border-radius: 18px; box-shadow: 0 8px 25px rgba(0,0,0,0.06); margin-bottom: 22px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
        .page-header h1 { margin: 0; color: #244a95; font-size: 34px; }
        .page-header p { margin: 8px 0 0; color: #667085; }
        .btn { border: none; min-height: 46px; padding: 11px 16px; border-radius: 10px; cursor: pointer; font-weight: bold; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; text-align: center; font-size: 13px; }
        .btn-primary { background: linear-gradient(135deg, #2e5dbd, #244a95); color: white; }
        .btn-light { background: #eef2f7; color: #244a95; }
        .btn-success { background: #16a34a; color: white; }
        .report-switch { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; }
        .report-switch a { text-decoration: none; min-height: 42px; display: inline-flex; align-items: center; justify-content: center; padding: 10px 14px; border-radius: 12px; background: #eef3fb; color: #244a95; font-weight: 900; border: 1px solid #dce7fa; }
        .report-switch a.active { background: linear-gradient(135deg, #2e5dbd, #244a95); color: #fff; box-shadow: 0 10px 20px rgba(36,74,149,.18); }
        .adl-page-footer { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
        .adl-pagination { display:inline-flex; align-items:center; gap:10px; }
        .adl-pagination .btn { min-height:34px; padding:7px 11px; }
        .adl-readonly-detail { margin:18px; padding:18px; border:1px solid #dbe7fb; border-radius:16px; background:#f8fbff; }
        .adl-detail-head { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:14px; }
        .adl-detail-head h3 { margin:0; color:#153f8f; font-size:18px; }
        .adl-detail-head p { margin:4px 0 0; color:#667085; font-size:12px; }
        .adl-detail-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; }
        .adl-detail-grid > div { background:#fff; border:1px solid #e6edf8; border-radius:12px; padding:11px; min-width:0; }
        .adl-detail-grid small { display:block; color:#667085; font-size:10px; font-weight:800; text-transform:uppercase; margin-bottom:4px; }
        .adl-detail-grid b { color:#173f86; font-size:12px; overflow-wrap:anywhere; }
        .pouch-workflow-panel { margin:18px 0; }
        .pouch-workflow-row { justify-content:center; }
        .pouch-management-grid { margin-top:18px; margin-bottom:18px; }
        @media(max-width:1000px){.adl-detail-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
        @media(max-width:600px){.adl-detail-grid{grid-template-columns:1fr;}}
        .pill {
            max-width: 100%;
            min-width: 0;
            white-space: normal;
            word-break: normal;
            overflow-wrap: anywhere;
            line-height: 1.2;
            text-align: center;
        }
        .jobs-service-grid { display: grid; grid-template-columns: repeat(5, minmax(140px, 1fr)); gap: 12px; }
        .service-card { border: 1px solid #edf2ff; border-radius: 14px; background: #fbfdff; padding: 14px; }
        .service-card h3 { margin: 0 0 6px; color: #667085; font-size: 12px; text-transform: uppercase; }
        .service-card p { margin: 0; color: #244a95; font-size: 24px; font-weight: 900; }
        .card:has(.report-table) { overflow: hidden; }
        /* PATCH V2 309: Manager report lists fit the page and reflow into cards on smaller screens. */
        .manager-readonly { font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
        .manager-report-wrap { overflow:visible!important; scrollbar-gutter:auto!important; }
        .manager-jobs-report-table { width:100%!important; min-width:0!important; table-layout:fixed!important; }
        .manager-jobs-report-table th,.manager-jobs-report-table td { min-width:0!important; padding:10px 8px!important; white-space:normal!important; overflow-wrap:anywhere!important; vertical-align:middle!important; }
        .manager-jobs-report-table th { font-size:9.5px!important; letter-spacing:.025em; }
        .manager-jobs-report-table td { font-size:11px!important; line-height:1.35; }
        .manager-jobs-report-table th:nth-child(1){width:16%}.manager-jobs-report-table th:nth-child(2){width:10%}.manager-jobs-report-table th:nth-child(3){width:8%}.manager-jobs-report-table th:nth-child(4){width:15%}.manager-jobs-report-table th:nth-child(5){width:11%}.manager-jobs-report-table th:nth-child(6){width:15%}.manager-jobs-report-table th:nth-child(7){width:13%}.manager-jobs-report-table th:nth-child(8){width:7%}.manager-jobs-report-table th:nth-child(9){width:5%}
        .manager-jobs-report-table small { display:block; margin-top:3px; color:#667085; font-size:9px; font-weight:700; }
        .manager-jobs-report-table .pill { font-size:9px; padding:5px 7px; white-space:normal; min-width:0; }
        .manager-jobs-report-table .btn { min-width:0; width:100%; min-height:34px; padding:7px 6px; font-size:10px; }
        @media(max-width:980px){.manager-report-wrap{border:0!important;background:transparent!important}.manager-jobs-report-table,.manager-jobs-report-table tbody,.manager-jobs-report-table tr,.manager-jobs-report-table td{display:block;width:100%!important}.manager-jobs-report-table thead{display:none}.manager-jobs-report-table tr{background:#fff;border:1px solid #e4eaf4;border-radius:15px;padding:12px 14px;margin-bottom:12px}.manager-jobs-report-table td{display:grid!important;grid-template-columns:100px minmax(0,1fr);gap:10px;border:0!important;padding:6px 0!important;background:transparent!important}.manager-jobs-report-table td::before{content:attr(data-label);font-size:9px;text-transform:uppercase;color:#667085;font-weight:900;letter-spacing:.05em}.manager-jobs-report-table td.action-cell{display:block!important;padding-top:10px!important}.manager-jobs-report-table td.action-cell::before{display:none}.manager-jobs-report-table .btn{width:100%}}

        .report-table-wrap {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            overflow-y: hidden;
            border: 1px solid #edf2ff;
            border-radius: 16px;
            background: #fff;
            scrollbar-gutter: stable;
        }
        .report-table {
            width: max-content;
            min-width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }
        .report-table th,
        .report-table td {
            vertical-align: top;
            overflow-wrap: normal;
            word-break: normal;
        }
        .report-table th {
            white-space: nowrap;
            line-height: 1.15;
        }
        .report-table td {
            line-height: 1.3;
        }
        .report-table .pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            max-width: 100%;
            min-width: 0;
            white-space: normal;
            word-break: normal;
            overflow-wrap: anywhere;
            line-height: 1.2;
            text-align: center;
        }
        .report-table .status-cell {
            min-width: 170px;
            width: 170px;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .report-table .job-code-cell {
            min-width: 170px;
            width: 170px;
        }
        .report-table .job-code-cell .code {
            display: inline-block;
            max-width: 155px;
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: break-word;
            line-height: 1.25;
        }
        .report-table .customer-cell {
            min-width: 190px;
            width: 190px;
            white-space: normal;
        }
        .report-table .service-cell {
            min-width: 170px;
            width: 170px;
            white-space: normal;
            overflow-wrap: anywhere;
            line-height: 1.35;
        }
        .report-table .process-cell {
            min-width: 180px;
            width: 180px;
            white-space: normal;
            overflow-wrap: anywhere;
            line-height: 1.3;
        }
        .report-table .final-cell {
            min-width: 130px;
            width: 130px;
            white-space: nowrap;
        }
        .report-table .updated-cell {
            min-width: 120px;
            width: 120px;
            white-space: nowrap;
        }
        .report-table .action-cell {
            min-width: 105px;
            width: 105px;
            text-align: center;
            white-space: nowrap;
        }
        .report-table .action-cell .btn {
            min-height: 36px;
            padding: 8px 12px;
            white-space: nowrap;
        }
        .report-table .short-cell {
            min-width: 90px;
            width: 90px;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .report-table .medium-cell {
            min-width: 125px;
            width: 125px;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .report-table .wide-cell {
            min-width: 150px;
            width: 150px;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .report-table td.nowrap,
        .report-table th.nowrap { white-space: nowrap; }
        @media(max-width:900px) {
            .report-table { min-width: 1200px; }
        }
        .btn-small { min-height: 34px; padding: 8px 10px; font-size: 12px; border-radius: 8px; }
        .alert { border-radius: 14px; padding: 14px 18px; margin-bottom: 18px; font-weight: 800; border: 1px solid transparent; }
        .alert-success { background: #e8f8ed; color: #147a32; border-color: #bfe8ca; }
        .alert-error { background: #ffe5e5; color: #b00020; border-color: #ffcaca; }
        .summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 22px; }
        .summary-grid.admin-summary { grid-template-columns: repeat(5, minmax(0, 1fr)); }
        .summary-card { background: white; padding: 20px; border-radius: 16px; box-shadow: 0 8px 25px rgba(0,0,0,0.06); }
        .summary-card h3 { margin: 0; font-size: 13px; color: #667085; }
        .summary-card p { margin: 10px 0 0; font-size: 30px; font-weight: bold; color: #244a95; }
        .card { background: white; padding: 22px; border-radius: 18px; box-shadow: 0 8px 25px rgba(0,0,0,0.06); margin-bottom: 22px; }
        .card h2 { margin: 0 0 16px; color: #244a95; font-size: 20px; }
        .filter-card { overflow: hidden; }
        .filter-row { display: grid; grid-template-columns: minmax(240px, 1.35fr) minmax(170px, .95fr) minmax(170px, .95fr) minmax(155px, .8fr) minmax(155px, .8fr); gap: 14px; align-items: end; margin-bottom: 0; }
        .form-group { min-width: 0; }
        .form-group label { display: block; font-size: 12px; font-weight: bold; margin-bottom: 6px; color: #0b2453; white-space: nowrap; }
        input, select { width: 100%; min-height: 54px; padding: 12px 14px; border: 1px solid #d5d9e2; border-radius: 10px; outline: none; background: white; font-size: 14px; }
        input:focus, select:focus { border-color: #2e5dbd; }
        .filter-actions { grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 12px; flex-wrap: wrap; padding-top: 2px; }
        .filter-actions .btn { min-width: 150px; }
        .chart-card { background: #f8fbff; border: 1px solid #e1e8f7; border-radius: 16px; padding: 18px; }
        .bar-chart { height: 300px; display: flex; align-items: flex-end; gap: 14px; padding: 28px 10px 10px; border-radius: 14px; background: repeating-linear-gradient(to top, transparent 0, transparent 58px, #e4ecff 59px, transparent 60px), #ffffff; border: 1px solid #e9effb; overflow-x: auto; }
        .bar-item { height: 100%; min-width: 85px; flex: 1; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: 8px; }
        .bar { width: 60px; min-height: 8px; border-radius: 16px 16px 8px 8px; background: linear-gradient(180deg, #7dc8f0, #2e5dbd); position: relative; box-shadow: 0 10px 18px rgba(46,93,189,.18); }
        .bar.zero { background: #dce7fb; box-shadow: none; }
        .bar-value { position: absolute; top: -28px; left: 50%; transform: translateX(-50%); color: #244a95; font-size: 18px; font-weight: 900; }
        .bar-label { font-size: 12px; font-weight: 900; color: #244a95; text-align: center; white-space: nowrap; }

        /* PATCH 232/233: Professional SM Jobs Reports workspace */
        .sm-jobs-dashboard { display: grid; gap: 18px; }
        .sm-jobs-header { background: #fff; border: 1px solid #e7edf7; border-radius: 18px; padding: 20px 22px; box-shadow: 0 8px 24px rgba(36,74,149,.06); display: flex; align-items: flex-start; justify-content: space-between; gap: 18px; flex-wrap: wrap; }
        .sm-jobs-header h1 { margin: 0; color: #173f88; font-size: 30px; }
        .sm-jobs-header p { margin: 7px 0 0; color: #667085; font-size: 13px; font-weight: 700; line-height: 1.45; }
        .sm-header-right { display:grid; justify-items:end; gap:8px; max-width:100%; }
        .sm-header-actions { display:flex; flex-wrap:wrap; gap:8px; justify-content:flex-end; }
        .sm-header-actions .btn { min-width:0; min-height:40px; padding:9px 13px; }
        .sm-last-updated { color:#7b8799; font-size:11px; font-weight:800; }
        .sm-filter-card { background: #fff; border: 1px solid #e7edf7; border-radius: 18px; padding: 16px 18px; box-shadow: 0 8px 24px rgba(36,74,149,.06); }
        .sm-filter-grid { display: grid; grid-template-columns: repeat(7, minmax(125px, 1fr)); gap: 12px; align-items: end; }
        /* PATCH 350: Audit-style check filter, scoped to Stock Control Jobs Reports. */
        .sm-status-check { position: relative; min-width: 0; }
        .sm-status-check > summary { list-style: none; width: 100%; height: 46px; border: 1px solid #ccd9eb; border-radius: 10px; background: #fff; padding: 0 12px; display: flex; align-items: center; justify-content: space-between; gap: 8px; color: #183e78; font-size: 13px; cursor: pointer; user-select: none; }
        .sm-status-check > summary::-webkit-details-marker { display: none; }
        .sm-status-check[open] > summary { border-color: #2c68c8; box-shadow: 0 0 0 3px rgba(44,104,200,.08); }
        .sm-status-check-summary { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
        .sm-status-check-chevron { color: #71829b; font-size: 12px; transition: transform .15s ease; }
        .sm-status-check[open] .sm-status-check-chevron { transform: rotate(180deg); }
        .sm-status-check-menu { position: absolute; top: calc(100% + 6px); left: 0; z-index: 80; width: max(100%, 230px); max-height: 320px; overflow-y: auto; padding: 8px; border: 1px solid #d7e1ef; border-radius: 12px; background: #fff; box-shadow: 0 16px 34px rgba(28,61,116,.18); }
        .sm-status-check-option { display: flex !important; align-items: center; gap: 9px; margin: 0 !important; padding: 9px 8px; border-radius: 8px; color: #314e79 !important; font-size: 12px !important; font-weight: 800 !important; cursor: pointer; text-transform: none !important; letter-spacing: 0 !important; }
        .sm-status-check-option:hover { background: #f2f7fd; }
        .sm-status-check-option input { width: 16px; height: 16px; margin: 0; accent-color: #1d62cb; flex: 0 0 auto; }
        .sm-status-check-note { padding: 7px 8px 4px; border-top: 1px solid #edf2f8; color: #7a8799; font-size: 10px; font-weight: 700; line-height: 1.35; }
        .sm-advanced-filters { margin-top: 12px; border: 1px solid #e5ebf5; border-radius: 12px; background: #f8fbff; overflow: hidden; }
        .sm-advanced-filters summary { cursor: pointer; padding: 12px 14px; font-size: 12px; font-weight: 900; color: #244a95; list-style: none; }
        .sm-advanced-filters summary::-webkit-details-marker { display:none; }
        .sm-advanced-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 12px; padding: 0 14px 14px; }
        .sm-kpi-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; }
        /* PATCH 302: Jobs KPI strip stays on one desktop row (7 cards, including No Charge). */
        .sm-kpi-grid.sm-job-kpi-grid { grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 10px; }
        .sm-panel-head .pill { white-space: nowrap; flex: none; }
        .sm-breakdown-table { gap: 8px; }
        .sm-breakdown-table .sm-bd-head,
        .sm-breakdown-table .sm-breakdown-row { display: grid; grid-template-columns: minmax(96px, 1.1fr) minmax(56px, 1.2fr) 42px 50px 64px; gap: 10px; align-items: center; }
        .sm-bd-head { padding-bottom: 6px; border-bottom: 1px solid #e9eef7; color: #8794a8; font-size: 10px; font-weight: 900; text-transform: uppercase; letter-spacing: .3px; }
        .sm-bd-head span:nth-child(n+3) { text-align: right; }
        .sm-breakdown-table .sm-breakdown-name { overflow-wrap: normal; word-break: normal; line-height: 1.25; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .sm-bd-jobs { color: #173f88; font-size: 13px; font-weight: 900; text-align: right; font-variant-numeric: tabular-nums; }
        .sm-bd-pct { color: #8794a8; font-size: 11px; font-weight: 800; text-align: right; font-variant-numeric: tabular-nums; }
        .sm-bd-done { justify-self: end; min-width: 44px; padding: 2px 8px; border-radius: 999px; background: #e8f6ee; color: #15864a; font-size: 11px; font-weight: 900; text-align: center; font-variant-numeric: tabular-nums; }
        .sm-bd-done::before { content: "✓ "; }
        @media (max-width: 900px) {
            .sm-breakdown-table .sm-bd-head,
            .sm-breakdown-table .sm-breakdown-row { grid-template-columns: minmax(90px, 1.2fr) minmax(48px, 1fr) 40px 62px; }
            .sm-bd-head span:nth-child(4), .sm-bd-pct { display: none; }
        }
        @media (max-width: 560px) {
            .sm-breakdown-table .sm-bd-head,
            .sm-breakdown-table .sm-breakdown-row { grid-template-columns: minmax(80px, 1fr) 38px 64px; }
            .sm-breakdown-table .sm-breakdown-track, .sm-bd-head span:nth-child(2) { display: none; }
        }
        .sm-kpi-card { background:#fff; border:1px solid #e7edf7; border-radius:16px; padding:14px; min-height:112px; box-shadow:0 7px 22px rgba(36,74,149,.055); display:grid; grid-template-columns:48px minmax(0,1fr); gap:12px; align-items:center; min-width:0; }
        .sm-kpi-icon { width:48px; height:48px; border-radius:14px; display:flex; align-items:center; justify-content:center; }
        .sm-kpi-icon svg { width:27px; height:27px; }
        .sm-kpi-card.tone-total .sm-kpi-icon { background:#eaf2ff; color:#2866cf; }
        .sm-kpi-card.tone-pending .sm-kpi-icon { background:#fff3dc; color:#e88914; }
        .sm-kpi-card.tone-progress .sm-kpi-icon { background:#e5fbfb; color:#0b9da7; }
        .sm-kpi-card.tone-billing .sm-kpi-icon { background:#f1ebff; color:#6c3bd9; }
        .sm-kpi-card.tone-release .sm-kpi-icon { background:#eaf3ff; color:#1670df; }
        .sm-kpi-card.tone-completed .sm-kpi-icon { background:#eaf8ee; color:#15833c; }
        .sm-kpi-label { color:#344054; font-size:12px; font-weight:900; line-height:1.2; }
        .sm-kpi-value { margin-top:5px; color:#173f88; font-size:28px; line-height:1; font-weight:900; }
        .sm-kpi-card.tone-pending .sm-kpi-value { color:#d97600; }
        .sm-kpi-card.tone-progress .sm-kpi-value { color:#0b8d96; }
        .sm-kpi-card.tone-billing .sm-kpi-value { color:#6332d2; }
        .sm-kpi-card.tone-release .sm-kpi-value { color:#1267cf; }
        .sm-kpi-card.tone-completed .sm-kpi-value { color:#147737; }
        .sm-kpi-note { margin-top:6px; color:#7b8799; font-size:10.5px; font-weight:800; line-height:1.3; }
        .sm-dashboard-grid { display:grid; grid-template-columns:minmax(0,1.25fr) minmax(360px,.75fr); gap:18px; }
        .sm-panel { background:#fff; border:1px solid #e7edf7; border-radius:18px; padding:18px; box-shadow:0 8px 24px rgba(36,74,149,.055); min-width:0; }
        .sm-panel-head { display:flex; justify-content:space-between; gap:12px; align-items:flex-start; margin-bottom:14px; }
        .sm-panel-head h2 { margin:0; font-size:18px; color:#173f88; }
        .sm-panel-head p { margin:5px 0 0; color:#7b8799; font-size:12px; font-weight:700; line-height:1.35; }
        .sm-workflow { display:flex; gap:28px; align-items:stretch; }
        .sm-stage { flex:1 1 0; position:relative; border:1px solid #e5ebf5; border-radius:14px; padding:13px 9px; background:#fbfdff; text-align:center; min-width:0; }
        .sm-stage:not(:last-child)::after { content:"→"; position:absolute; right:-21px; top:50%; transform:translateY(-50%); color:#8a96a8; font-size:19px; font-weight:900; }
        .sm-stage-icon { width:34px; height:34px; border-radius:11px; display:flex; align-items:center; justify-content:center; margin:0 auto 7px; }
        .sm-stage-icon svg { width:20px; height:20px; }
        .sm-stage.pending { background:#fffaf1; border-color:#ffe1b5; } .sm-stage.pending .sm-stage-icon { color:#df850d; background:#fff0cf; }
        .sm-stage.progress { background:#f0fcfc; border-color:#cdeff1; } .sm-stage.progress .sm-stage-icon { color:#0b969f; background:#dff8f8; }
        .sm-stage.billing { background:#f8f4ff; border-color:#e4d8ff; } .sm-stage.billing .sm-stage-icon { color:#6736d6; background:#eee7ff; }
        .sm-stage.release { background:#f3f8ff; border-color:#d5e7ff; } .sm-stage.release .sm-stage-icon { color:#146bd5; background:#e4f0ff; }
        .sm-stage.completed { background:#f1fbf4; border-color:#d4eedb; } .sm-stage.completed .sm-stage-icon { color:#147837; background:#e4f6e9; }
        .sm-stage-value { font-size:23px; font-weight:900; color:#173f88; }
        .sm-stage-label { margin-top:4px; min-height:28px; color:#475467; font-size:11px; line-height:1.25; font-weight:900; }
        .sm-aging-grid { display:grid; grid-template-columns:repeat(4,1fr); border:1px solid #e5ebf5; border-radius:14px; overflow:hidden; }
        .sm-aging-card { padding:14px 10px; background:#fff; text-align:center; border-right:1px solid #e8edf5; }
        .sm-aging-card:last-child { border-right:0; }
        .sm-aging-label { color:#667085; font-size:11px; font-weight:900; }
        .sm-aging-value { margin-top:8px; color:#173f88; font-size:24px; font-weight:900; }
        .sm-aging-share { margin-top:4px; color:#7b8799; font-size:10px; font-weight:800; }
        .sm-aging-card.attention .sm-aging-value { color:#d56d00; }
        .sm-aging-card.danger .sm-aging-value { color:#c62828; }
        .sm-aging-overdue { margin-top:10px; border:1px solid #ffd4d8; border-radius:12px; background:#fff5f5; padding:12px 14px; display:flex; justify-content:space-between; align-items:center; gap:12px; color:#b42318; }
        .sm-aging-overdue strong { font-size:12px; }
        .sm-aging-overdue b { font-size:20px; }
        .sm-aging-overdue-note { text-align:right; font-size:10px; font-weight:900; line-height:1.25; }
        .sm-breakdown-list { display:grid; gap:10px; }
        .sm-breakdown-row { display:grid; grid-template-columns:minmax(105px,.85fr) minmax(120px,1.6fr) auto; gap:10px; align-items:center; }
        .sm-breakdown-name { color:#344054; font-size:12px; font-weight:900; overflow-wrap:anywhere; }
        .sm-breakdown-track { height:8px; border-radius:999px; background:#e9eef7; overflow:hidden; }
        .sm-breakdown-track span { display:block; height:100%; border-radius:999px; background:linear-gradient(90deg,#2e5dbd,#4c86ef); }
        .sm-three-grid > .sm-panel:nth-child(2) .sm-breakdown-track span { background:linear-gradient(90deg,#6750d8,#8e6df2); }
        .sm-three-grid > .sm-panel:nth-child(3) .sm-breakdown-track span { background:linear-gradient(90deg,#1b8c50,#38ae70); }
        .sm-breakdown-value { color:#173f88; font-size:12px; font-weight:900; min-width:50px; text-align:right; }
        .sm-three-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:18px; }
        .sm-branch-chart { height:245px; display:flex; align-items:stretch; gap:12px; padding:12px 8px 0 34px; border-left:1px solid #dfe7f3; border-bottom:1px solid #dfe7f3; background:repeating-linear-gradient(to top,#ffffff 0,#ffffff 47px,#edf2f8 48px,#ffffff 49px); }
        .sm-branch-item { flex:1 1 0; min-width:0; display:flex; flex-direction:column; justify-content:flex-end; align-items:center; gap:7px; text-decoration:none; color:inherit; }
        .sm-branch-plot { width:100%; height:190px; display:flex; flex-direction:column; justify-content:flex-end; align-items:center; gap:5px; }
        .sm-branch-count { color:#173f88; font-size:12px; font-weight:900; }
        .sm-branch-bar { width:min(54px,72%); min-height:6px; border-radius:7px 7px 2px 2px; background:linear-gradient(180deg,#3f83ec,#2462c7); box-shadow:0 5px 12px rgba(36,98,199,.15); transition:filter .15s ease, transform .15s ease; }
        .sm-branch-item:hover .sm-branch-bar { filter:brightness(.96); transform:translateY(-2px); }
        .sm-branch-label { width:100%; min-height:30px; color:#475467; font-size:10px; font-weight:900; line-height:1.15; text-align:center; overflow-wrap:anywhere; }
        .sm-overdue-table { width:100%; table-layout:fixed; }
        .sm-overdue-table th, .sm-overdue-table td { padding:9px 8px; font-size:10.5px; }
        .sm-overdue-table th { white-space:nowrap; }
        .sm-overdue-table td { overflow-wrap:anywhere; }
        .sm-overdue-days { color:#c62828; font-weight:900; text-align:center; }
        .sm-severity { display:inline-flex; align-items:center; justify-content:center; border-radius:999px; padding:4px 7px; font-size:9px; font-weight:900; border:1px solid transparent; white-space:nowrap; }
        .sm-severity.mild { color:#087b8f; background:#e8fbff; border-color:#c7f3fb; }
        .sm-severity.attention { color:#a14b00; background:#fff4dd; border-color:#ffdfaa; }
        .sm-severity.critical { color:#b42318; background:#feecec; border-color:#ffd1d1; }
        .sm-management-report-grid { display:grid; grid-template-columns:minmax(0,1.15fr) minmax(360px,.85fr); gap:18px; }
        .sm-management-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; }
        .sm-insight { border:1px solid #e7edf7; border-radius:13px; padding:12px; background:#fbfdff; display:grid; grid-template-columns:34px minmax(0,1fr); gap:9px; align-items:center; min-width:0; }
        .sm-insight-icon { width:34px; height:34px; border-radius:10px; display:flex; align-items:center; justify-content:center; background:#eaf2ff; color:#2866cf; }
        .sm-insight-icon svg { width:19px; height:19px; }
        .sm-insight:nth-child(2) .sm-insight-icon { background:#e5fbfb; color:#0b939c; }
        .sm-insight:nth-child(3) .sm-insight-icon { background:#eaf8ee; color:#16813c; }
        .sm-insight:nth-child(4) .sm-insight-icon { background:#f1ebff; color:#6c3bd9; }
        .sm-insight-label { color:#7b8799; font-size:9.5px; font-weight:900; line-height:1.2; }
        .sm-insight-value { margin-top:3px; color:#173f88; font-size:15px; font-weight:900; line-height:1.15; overflow-wrap:anywhere; }
        .sm-insight-note { margin-top:3px; color:#65758b; font-size:9.5px; font-weight:800; }
        .sm-summary-callout { background:linear-gradient(135deg,#f6f9ff,#eef5ff); border:1px solid #d9e7ff; border-radius:18px; padding:18px; display:grid; grid-template-columns:auto 1fr; gap:13px; align-items:start; height:100%; }
        .sm-summary-icon { width:40px; height:40px; border-radius:12px; display:flex; align-items:center; justify-content:center; background:#e5efff; color:#244a95; }
        .sm-summary-icon svg { width:22px; height:22px; }
        .sm-summary-callout h3 { margin:0 0 7px; color:#173f88; font-size:16px; }
        .sm-summary-callout p { margin:0; color:#53627a; font-size:12px; font-weight:700; line-height:1.55; }
        .sm-details-card { background:#fff; border:1px solid #e7edf7; border-radius:18px; box-shadow:0 8px 24px rgba(36,74,149,.055); padding:18px; overflow:hidden; }
        .sm-details-head { display:flex; justify-content:space-between; gap:12px; align-items:center; margin-bottom:12px; }
        .sm-details-head h2 { margin:0; color:#173f88; font-size:18px; }
        .sm-inline-note { margin-top:4px; color:#7b8799; font-size:11px; font-weight:700; }
        .sm-compact-table { width:100%; table-layout:fixed; border-collapse:collapse; }
        .sm-compact-table th, .sm-compact-table td {
            padding:10px 9px !important;
            font-size:11px !important;
            line-height:1.3 !important;
            vertical-align:middle !important;
            white-space:normal !important;
            word-break:normal !important;
            overflow-wrap:anywhere !important;
        }
        .sm-compact-table th { line-height:1.2 !important; }
        .sm-compact-table th:nth-child(1), .sm-compact-table td:nth-child(1) { width:15%; }
        .sm-compact-table th:nth-child(2), .sm-compact-table td:nth-child(2) { width:9%; }
        .sm-compact-table th:nth-child(3), .sm-compact-table td:nth-child(3) { width:17%; }
        .sm-compact-table th:nth-child(4), .sm-compact-table td:nth-child(4) { width:15%; }
        .sm-compact-table th:nth-child(5), .sm-compact-table td:nth-child(5) { width:18%; }
        .sm-compact-table th:nth-child(6), .sm-compact-table td:nth-child(6) { width:13%; }
        .sm-compact-table th:nth-child(7), .sm-compact-table td:nth-child(7) { width:5%; text-align:center; }
        .sm-compact-table th:nth-child(8), .sm-compact-table td:nth-child(8) { width:8%; text-align:center; }
        .sm-compact-table td:nth-child(3) .pill {
            display:inline-flex;
            align-items:center;
            justify-content:center;
            max-width:100%;
            min-width:0;
            white-space:normal !important;
            word-break:normal;
            overflow-wrap:anywhere;
            line-height:1.15;
            text-align:center;
            padding:6px 9px;
        }
        .sm-compact-table td:nth-child(4),
        .sm-compact-table td:nth-child(5),
        .sm-compact-table td:nth-child(6) {
            white-space:normal !important;
            overflow-wrap:anywhere !important;
        }
        .sm-compact-table .btn { min-width:62px !important; min-height:32px !important; padding:7px 9px !important; font-size:10px !important; }
        .sm-table-footer { margin-top:10px; color:#7b8799; font-size:10px; font-weight:800; }

        /* PATCH 234: Billing report additions reuse the ORDESK reporting standard. */
        .sm-kpi-card.tone-received .sm-kpi-icon { background:#eef2ff; color:#4d5fd4; }
        .sm-kpi-card.tone-received .sm-kpi-value { color:#4656c9; }
        .sm-stage.received { background:#f6f6ff; border-color:#dedfff; }
        .sm-stage.received .sm-stage-icon { color:#4f5fd0; background:#ebecff; }
        .billing-action-list { display:grid; gap:8px; }
        .billing-action-row { display:grid; grid-template-columns:minmax(0,1fr) auto auto; gap:10px; align-items:center; padding:9px 10px; border:1px solid #e7edf7; border-radius:11px; background:#fbfdff; }
        .billing-action-label { color:#344054; font-size:11px; font-weight:900; }
        .billing-action-count { color:#173f88; font-size:14px; font-weight:900; min-width:28px; text-align:right; }
        .billing-direction-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }
        .billing-direction-card { border:1px solid #e7edf7; border-radius:13px; padding:13px; background:#fbfdff; }
        .billing-direction-card b { display:block; color:#173f88; font-size:22px; margin-top:5px; }
        .billing-direction-card span { color:#667085; font-size:10px; font-weight:900; }
        /* PATCH 236: Friendly Billing process lanes keep incoming requests separate from outgoing dispatches. */
        .billing-process-lanes { display:grid; gap:12px; }
        .billing-process-lane { border:1px solid #e7edf7; border-radius:14px; padding:12px; background:#fbfdff; }
        .billing-lane-head { display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:10px; }
        .billing-lane-head strong { color:#173f88; font-size:12px; }
        .billing-lane-head span { color:#7b8799; font-size:10px; font-weight:800; }
        .billing-lane-flow { display:flex; gap:22px; align-items:stretch; }
        .billing-lane-flow .sm-stage { padding:10px 7px; }
        .billing-lane-flow .sm-stage:not(:last-child)::after { right:-17px; font-size:17px; }
        .billing-lane-flow .sm-stage-icon { width:30px; height:30px; border-radius:10px; margin-bottom:5px; }
        .billing-lane-flow .sm-stage-icon svg { width:18px; height:18px; }
        .billing-lane-flow .sm-stage-label { min-height:26px; font-size:10px; }
        .billing-lane-flow .sm-stage-value { font-size:20px; }
        .billing-exception-strip { margin-top:12px; display:flex; align-items:center; gap:8px; flex-wrap:wrap; padding:10px 12px; border:1px solid #f1dfdf; border-radius:12px; background:#fffafa; }
        .billing-exception-strip > strong { color:#667085; font-size:10px; text-transform:uppercase; letter-spacing:.04em; margin-right:2px; }
        .billing-exception-chip { display:inline-flex; align-items:center; gap:6px; padding:6px 9px; border-radius:999px; background:#fff; border:1px solid #f0d4d4; color:#8b3131; font-size:10px; font-weight:900; }
        .billing-exception-chip b { color:#b42318; font-size:12px; }
        .billing-section-divider { height:1px; background:#e7edf7; margin:13px 0; }
        .billing-subhead { display:flex; justify-content:space-between; gap:10px; align-items:flex-start; margin-bottom:8px; }
        .billing-subhead h3 { margin:0; color:#173f88; font-size:13px; }
        .billing-subhead p { margin:3px 0 0; color:#7b8799; font-size:10px; font-weight:700; line-height:1.35; }
        .billing-friendly-empty { display:flex; align-items:center; gap:9px; padding:12px; border:1px solid #d9eee1; border-radius:12px; background:#f5fbf7; color:#247044; font-size:11px; font-weight:900; }
        .billing-friendly-empty .empty-icon { width:28px; height:28px; border-radius:9px; display:flex; align-items:center; justify-content:center; background:#e5f6eb; color:#188044; flex:0 0 28px; }
        .billing-friendly-empty svg { width:17px; height:17px; }
        .billing-monitor-list { display:grid; gap:7px; }
        .billing-monitor-row { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:10px; align-items:center; padding:9px 10px; border:1px solid #e7edf7; border-radius:11px; background:#fbfdff; }
        .billing-monitor-label { color:#344054; font-size:11px; font-weight:900; }
        .billing-monitor-count { color:#173f88; font-size:14px; font-weight:900; min-width:28px; text-align:right; }
        .billing-compact-table { width:100%; table-layout:fixed; border-collapse:collapse; }
        .billing-compact-table th, .billing-compact-table td { padding:10px 9px !important; font-size:11px !important; vertical-align:middle !important; overflow-wrap:anywhere; }
        .billing-compact-table th:nth-child(1), .billing-compact-table td:nth-child(1) { width:18%; }
        .billing-compact-table th:nth-child(2), .billing-compact-table td:nth-child(2) { width:11%; }
        .billing-compact-table th:nth-child(3), .billing-compact-table td:nth-child(3) { width:15%; }
        .billing-compact-table th:nth-child(4), .billing-compact-table td:nth-child(4) { width:12%; }
        .billing-compact-table th:nth-child(5), .billing-compact-table td:nth-child(5) { width:18%; }
        .billing-compact-table th:nth-child(6), .billing-compact-table td:nth-child(6) { width:8%; text-align:center; }
        .billing-compact-table th:nth-child(7), .billing-compact-table td:nth-child(7) { width:8%; text-align:center; }
        .billing-compact-table th:nth-child(8), .billing-compact-table td:nth-child(8) { width:10%; text-align:center; }
        .billing-compact-table .btn { min-width:62px !important; min-height:32px !important; padding:7px 9px !important; font-size:10px !important; }
        @media (max-width:1450px) {
            .sm-kpi-grid { grid-template-columns:repeat(3,minmax(0,1fr)); }
            .sm-kpi-grid.sm-job-kpi-grid { grid-template-columns:repeat(7,minmax(0,1fr)); gap:8px; }
            .sm-job-kpi-grid .sm-kpi-card { grid-template-columns:40px minmax(0,1fr); gap:8px; padding:11px; }
            .sm-job-kpi-grid .sm-kpi-icon { width:40px; height:40px; border-radius:12px; }
            .sm-job-kpi-grid .sm-kpi-icon svg { width:23px; height:23px; }
            .sm-job-kpi-grid .sm-kpi-value { font-size:24px; }
            .sm-job-kpi-grid .sm-kpi-label { font-size:11px; }
            .sm-job-kpi-grid .sm-kpi-note { font-size:9.5px; }
            .sm-filter-grid { grid-template-columns:repeat(4,minmax(0,1fr)); }
            .sm-three-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .sm-management-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
        }
        @media (max-width:1200px) {
            .sm-kpi-grid.sm-job-kpi-grid { grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; }
        }
        @media (max-width:1120px) {
            .sm-dashboard-grid, .sm-three-grid, .sm-management-report-grid { grid-template-columns:1fr; }
            .sm-workflow { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; }
            .sm-stage::after { display:none; }
            .billing-lane-flow { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:8px; }
            .billing-lane-flow .sm-stage::after { display:none; }
            .sm-filter-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .sm-compact-table th:nth-child(5), .sm-compact-table td:nth-child(5), .sm-compact-table th:nth-child(6), .sm-compact-table td:nth-child(6) { display:none; }
            .sm-compact-table th:nth-child(1), .sm-compact-table td:nth-child(1) { width:22%; }
            .sm-compact-table th:nth-child(2), .sm-compact-table td:nth-child(2) { width:13%; }
            .sm-compact-table th:nth-child(3), .sm-compact-table td:nth-child(3) { width:20%; }
            .sm-compact-table th:nth-child(4), .sm-compact-table td:nth-child(4) { width:25%; }
            .sm-compact-table th:nth-child(7), .sm-compact-table td:nth-child(7) { width:8%; }
            .sm-compact-table th:nth-child(8), .sm-compact-table td:nth-child(8) { width:12%; }
        }
        @media (max-width:760px) {
            .sm-kpi-grid, .sm-filter-grid, .sm-advanced-grid, .sm-aging-grid, .sm-workflow, .sm-management-grid { grid-template-columns:1fr; }
            .sm-kpi-grid.sm-job-kpi-grid { grid-template-columns:1fr; }
            .billing-lane-flow { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .sm-header-right { justify-items:stretch; width:100%; }
            .sm-header-actions { justify-content:flex-start; }
            .sm-last-updated { text-align:left; }
            .sm-branch-chart { height:210px; padding-left:10px; gap:6px; }
            .sm-branch-plot { height:160px; }
            .sm-branch-bar { width:min(42px,72%); }
            .sm-breakdown-row { grid-template-columns:minmax(95px,.8fr) 1fr auto; }
            .sm-compact-table th:nth-child(2), .sm-compact-table td:nth-child(2), .sm-compact-table th:nth-child(4), .sm-compact-table td:nth-child(4) { display:none; }
            .sm-compact-table th:nth-child(1), .sm-compact-table td:nth-child(1) { width:30%; }
            .sm-compact-table th:nth-child(3), .sm-compact-table td:nth-child(3) { width:30%; }
            .sm-compact-table th:nth-child(7), .sm-compact-table td:nth-child(7) { width:12%; }
            .sm-compact-table th:nth-child(8), .sm-compact-table td:nth-child(8) { width:28%; }
        }
        table { width: 100%; border-collapse: collapse; overflow: hidden; border-radius: 14px; }
        th { background: #edf3ff; color: #244a95; text-align: left; padding: 13px; font-size: 12px; text-transform: uppercase; }
        td { padding: 13px; border-bottom: 1px solid #eef1f5; font-size: 14px; color: #333; vertical-align: top; }
        tr:hover { background: #f8fbff; }
        .pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            max-width: 100%;
            min-width: 0;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: bold;
            border: 1px solid transparent;
            white-space: normal;
            word-break: normal;
            overflow-wrap: anywhere;
            line-height: 1.2;
            text-align: center;
        }
        .gray { background: #eef1f6; color:#334155; border-color:#dbe3ef; }
        .orange { background: #fff0e6; color:#a14b00; border-color:#ffd7bb; }
        .green { background: #e9fff0; color:#0f7a3b; border-color:#c9f5d7; }
        .blue { background: #e9f1ff; color:#1f4ea8; border-color:#cfe0ff; }
        .cyan { background: #e8fbff; color:#087b8f; border-color:#c7f3fb; }
        .red { background: #ffe9e9; color:#9b1c1c; border-color:#ffd1d1; }
        .delay-small { display: block; margin-top: 4px; font-size: 11px; color: #64748b; font-weight: 800; white-space: nowrap; }
        .timeliness-cell { min-width: 150px; }
        /* PATCH 269: executive Pouch Reports UI — compact, no desktop horizontal scroll. */
        .pouch-report-table { width:100%; min-width:0; table-layout:fixed; }
        .pouch-report-table th, .pouch-report-table td { padding:11px 9px; font-size:11px; line-height:1.3; vertical-align:middle; overflow-wrap:anywhere; }
        .pouch-report-table th { white-space:nowrap; }
        .pouch-report-table th:nth-child(1), .pouch-report-table td:nth-child(1) { width:15%; }
        .pouch-report-table th:nth-child(2), .pouch-report-table td:nth-child(2) { width:10%; }
        .pouch-report-table th:nth-child(3), .pouch-report-table td:nth-child(3) { width:10%; }
        .pouch-report-table th:nth-child(4), .pouch-report-table td:nth-child(4) { width:14%; }
        .pouch-report-table th:nth-child(5), .pouch-report-table td:nth-child(5) { width:13%; }
        .pouch-report-table th:nth-child(6), .pouch-report-table td:nth-child(6) { width:8%; text-align:center; }
        .pouch-report-table th:nth-child(7), .pouch-report-table td:nth-child(7) { width:11%; }
        .pouch-report-table th:nth-child(8), .pouch-report-table td:nth-child(8) { width:11%; }
        .pouch-report-table th:nth-child(9), .pouch-report-table td:nth-child(9) { width:8%; text-align:center; }
        .pouch-report-table .pill { white-space:nowrap !important; padding:5px 8px; font-size:10px; }
        .pouch-report-table .btn { min-height:34px; padding:7px 10px; font-size:11px; white-space:nowrap; }
        .pouch-subtext { display:block; margin-top:3px; color:#7a8799; font-size:9.5px; font-weight:700; line-height:1.25; }
        .pouch-report-table-wrap { overflow:hidden; }
        .pouch-exec-header { margin-bottom:16px; }
        .pouch-exec-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; justify-content:flex-end; }
        .pouch-period-bar { display:flex; gap:7px; align-items:center; flex-wrap:wrap; margin-bottom:16px; }
        .pouch-period-bar .period-label { color:#667085; font-size:11px; font-weight:900; margin-right:2px; }
        .pouch-period-link { min-height:34px; display:inline-flex; align-items:center; justify-content:center; border-radius:10px; padding:7px 11px; text-decoration:none; border:1px solid #dbe6f7; background:#fff; color:#244a95; font-size:11px; font-weight:900; }
        .pouch-period-link.active { background:#eaf2ff; border-color:#bcd3fb; color:#17458f; }
        .pouch-summary-callout { display:flex; align-items:center; gap:10px; border:1px solid #d8e6ff; background:#f1f6ff; border-radius:13px; padding:11px 14px; margin-bottom:16px; color:#31598f; font-size:11px; font-weight:800; line-height:1.4; }
        .pouch-summary-callout .summary-dot { width:28px; height:28px; min-width:28px; border-radius:9px; display:flex; align-items:center; justify-content:center; color:#2866cf; background:#e2edff; }
        .pouch-summary-callout svg { width:17px; height:17px; }
        .pouch-exec-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; margin-bottom:16px; }
        .pouch-kpi { background:#fff; border:1px solid #e4ebf5; border-radius:15px; padding:14px; display:grid; grid-template-columns:36px minmax(0,1fr); gap:10px; align-items:center; min-width:0; box-shadow:0 6px 18px rgba(36,74,149,.045); }
        .pouch-kpi-icon { width:36px; height:36px; border-radius:11px; display:flex; align-items:center; justify-content:center; color:#2a64c4; background:#eaf2ff; }
        .pouch-kpi:nth-child(2) .pouch-kpi-icon, .pouch-kpi:nth-child(7) .pouch-kpi-icon { color:#14813c; background:#e8f7ed; }
        .pouch-kpi:nth-child(3) .pouch-kpi-icon { color:#1766c2; background:#e8f3ff; }
        .pouch-kpi:nth-child(4) .pouch-kpi-icon { color:#b45e00; background:#fff2df; }
        .pouch-kpi:nth-child(5) .pouch-kpi-icon { color:#c62828; background:#ffecec; }
        .pouch-kpi:nth-child(6) .pouch-kpi-icon { color:#5d43c5; background:#f0ecff; }
        .pouch-kpi:nth-child(8) .pouch-kpi-icon { color:#087b8f; background:#e8f9fc; }
        .pouch-kpi-icon svg { width:20px; height:20px; }
        .pouch-kpi-label { color:#667085; font-size:10px; font-weight:900; line-height:1.2; }
        .pouch-kpi-value { margin-top:4px; color:#173f88; font-size:22px; font-weight:900; line-height:1.05; white-space:nowrap; }
        .pouch-kpi-note { margin-top:3px; color:#7b8799; font-size:9px; font-weight:800; }
        .pouch-dashboard-grid { display:grid; grid-template-columns:minmax(0,1.25fr) minmax(270px,.75fr); gap:16px; margin-bottom:16px; }
        .pouch-secondary-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; margin-bottom:16px; }
        .pouch-panel { background:#fff; border:1px solid #e4ebf5; border-radius:16px; padding:16px; box-shadow:0 6px 18px rgba(36,74,149,.045); min-width:0; }
        .pouch-panel-head { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; margin-bottom:12px; }
        .pouch-panel-head h2 { margin:0; color:#173f88; font-size:16px; }
        .pouch-panel-head small { color:#7b8799; font-size:9.5px; font-weight:800; line-height:1.3; }
        .pouch-branch-chart { height:250px; display:flex; align-items:stretch; gap:12px; padding:12px 8px 0 34px; border-left:1px solid #dfe7f3; border-bottom:1px solid #dfe7f3; background:repeating-linear-gradient(to top,#fff 0,#fff 48px,#edf2f8 49px,#fff 50px); }
        .pouch-branch-item { flex:1 1 0; min-width:0; display:flex; flex-direction:column; justify-content:flex-end; align-items:center; gap:7px; text-decoration:none; color:inherit; }
        .pouch-branch-plot { width:100%; height:195px; display:flex; flex-direction:column; justify-content:flex-end; align-items:center; gap:5px; }
        .pouch-branch-count { color:#173f88; font-size:11px; font-weight:900; }
        .pouch-branch-bar { width:min(52px,72%); min-height:6px; border-radius:7px 7px 2px 2px; background:linear-gradient(180deg,#3f83ec,#2462c7); box-shadow:0 5px 12px rgba(36,98,199,.14); transition:transform .15s ease, filter .15s ease; }
        .pouch-branch-item:hover .pouch-branch-bar { transform:translateY(-2px); filter:brightness(.96); }
        .pouch-branch-label { width:100%; min-height:30px; text-align:center; color:#58677b; font-size:9.5px; font-weight:900; line-height:1.15; overflow-wrap:anywhere; }
        .pouch-aging-list { display:grid; gap:12px; }
        .pouch-aging-link { text-decoration:none; color:inherit; display:block; }
        .pouch-aging-row { display:grid; grid-template-columns:minmax(75px,.8fr) minmax(110px,1.5fr) auto; gap:9px; align-items:center; }
        .pouch-aging-label { color:#475467; font-size:11px; font-weight:900; }
        .pouch-aging-track { height:8px; border-radius:999px; background:#edf1f7; overflow:hidden; }
        .pouch-aging-track span { display:block; height:100%; border-radius:999px; background:linear-gradient(90deg,#4b84e8,#2e5dbd); }
        .pouch-aging-link:nth-child(2) .pouch-aging-track span { background:linear-gradient(90deg,#58b983,#2f9c62); }
        .pouch-aging-link:nth-child(3) .pouch-aging-track span { background:linear-gradient(90deg,#f3b64b,#e99418); }
        .pouch-aging-link:nth-child(4) .pouch-aging-track span { background:linear-gradient(90deg,#ef6b6b,#c93333); }
        .pouch-aging-value { min-width:52px; text-align:right; color:#173f88; font-size:11px; font-weight:900; }
        .pouch-courier-list, .pouch-attention-list { display:grid; gap:0; }
        .pouch-courier-row { display:grid; grid-template-columns:minmax(120px,1.2fr) auto minmax(95px,.8fr); gap:12px; align-items:center; padding:10px 0; border-bottom:1px solid #edf1f7; text-decoration:none; color:inherit; }
        .pouch-courier-row:last-child { border-bottom:0; }
        .pouch-courier-name { color:#344054; font-size:11px; font-weight:900; overflow-wrap:anywhere; }
        .pouch-courier-meta { color:#7b8799; font-size:9.5px; font-weight:800; margin-top:2px; }
        .pouch-courier-count { color:#173f88; font-size:11px; font-weight:900; text-align:right; white-space:nowrap; }
        .pouch-courier-progress { height:7px; border-radius:999px; background:#edf1f7; overflow:hidden; }
        .pouch-courier-progress span { display:block; height:100%; border-radius:999px; background:linear-gradient(90deg,#43ae70,#218b52); }
        .pouch-attention-row { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:10px; padding:10px 0; border-bottom:1px solid #edf1f7; text-decoration:none; color:inherit; }
        .pouch-attention-row:last-child { border-bottom:0; }
        .pouch-attention-code { color:#17458f; font-size:11px; font-weight:900; }
        .pouch-attention-route { margin-top:3px; color:#667085; font-size:9.5px; font-weight:800; line-height:1.25; }
        .pouch-attention-reason { color:#b42318; font-size:9.5px; font-weight:900; text-align:right; white-space:nowrap; }
        .pouch-filter-details { background:#fff; border:1px solid #e4ebf5; border-radius:16px; box-shadow:0 6px 18px rgba(36,74,149,.045); margin-bottom:16px; overflow:hidden; }
        .pouch-filter-details summary { cursor:pointer; list-style:none; padding:14px 16px; display:flex; justify-content:space-between; align-items:center; gap:12px; color:#173f88; font-size:14px; font-weight:900; }
        .pouch-filter-details summary::-webkit-details-marker { display:none; }
        .pouch-filter-details summary small { color:#7b8799; font-size:10px; font-weight:800; }
        .pouch-filter-details[open] summary { border-bottom:1px solid #edf1f7; }
        .pouch-filter-body { padding:15px 16px 16px; }
        .pouch-filter-grid { display:grid; grid-template-columns:1.35fr repeat(5,minmax(120px,1fr)); gap:10px; align-items:end; }
        .pouch-filter-grid .form-group { min-width:0; }
        .pouch-filter-actions { grid-column:1/-1; display:flex; justify-content:flex-end; gap:8px; flex-wrap:wrap; }
        .pouch-filter-actions .btn { min-height:38px; padding:8px 14px; }
        .pouch-detailed-card { background:#fff; border:1px solid #e4ebf5; border-radius:16px; padding:16px; box-shadow:0 6px 18px rgba(36,74,149,.045); margin-bottom:22px; overflow:hidden; }
        .pouch-detailed-head { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:12px; }
        .pouch-detailed-head h2 { margin:0; color:#173f88; font-size:18px; }
        .pouch-detailed-head small { color:#7b8799; font-size:10px; font-weight:800; }
        .manager-readonly .pouch-report-table-wrap { overflow:visible!important; }
        .manager-readonly .pouch-report-table { width:100%!important; min-width:0!important; table-layout:fixed!important; }
        .manager-readonly .pouch-report-table th,.manager-readonly .pouch-report-table td { min-width:0!important; padding:9px 7px!important; white-space:normal!important; overflow-wrap:anywhere!important; font-size:10.5px!important; line-height:1.3; }
        .manager-readonly .pouch-report-table th { font-size:9px!important; }
        .manager-readonly .pouch-report-table .btn { min-height:34px; padding:7px 8px; font-size:10px; }
        @media(max-width:980px){.manager-readonly .pouch-report-table-wrap{border:0!important}.manager-readonly .pouch-report-table,.manager-readonly .pouch-report-table tbody,.manager-readonly .pouch-report-table tr,.manager-readonly .pouch-report-table td{display:block;width:100%!important}.manager-readonly .pouch-report-table thead{display:none}.manager-readonly .pouch-report-table tr{background:#fff;border:1px solid #e4eaf4;border-radius:15px;padding:12px 14px;margin-bottom:12px}.manager-readonly .pouch-report-table td{border:0!important;padding:6px 0!important;background:transparent!important}.manager-readonly .pouch-report-table .btn{width:100%}}

        @media (max-width: 1320px) {
            .pouch-exec-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .pouch-filter-grid { grid-template-columns:repeat(3,minmax(0,1fr)); }
        }
        @media (max-width: 1050px) {
            .pouch-dashboard-grid, .pouch-secondary-grid { grid-template-columns:1fr; }
            .pouch-branch-chart { gap:8px; padding-left:20px; }
        }
        @media (max-width: 760px) {
            .pouch-exec-grid, .pouch-filter-grid { grid-template-columns:1fr; }
            .pouch-report-table { min-width:900px; }
            .pouch-report-table-wrap { overflow-x:auto; }
        }
        .code { font-weight: bold; color: #244a95; overflow-wrap: anywhere; }
        .empty { text-align: center; color: #777; padding: 24px; }
        .report-meta { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .report-grid { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(360px, .8fr); gap: 18px; margin-bottom: 22px; }
        .table-wrap { overflow-x: auto; border: 1px solid #edf2ff; border-radius: 14px; }
        .admin-table { min-width: 760px; }
        .admin-table td small { display: block; margin-top: 4px; color: #667085; font-size: 12px; line-height: 1.35; font-weight: 700; }
        .admin-table a { color: #244a95; font-weight: 900; text-decoration: none; }
        .admin-table a:hover { text-decoration: underline; }
        .focus-grid { display: grid; grid-template-columns: minmax(0, .75fr) minmax(0, 1.25fr); gap: 18px; margin-bottom: 22px; }
        .focus-card { background: #f8fbff; border: 1px solid #dce7fa; border-radius: 16px; padding: 16px; }
        .focus-card h3 { margin: 0 0 10px; color: #244a95; font-size: 16px; }
        .focus-stat { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid #e6edf9; }
        .focus-stat:last-child { border-bottom: 0; }
        .focus-stat span { color: #667085; font-size: 13px; font-weight: 800; }
        .focus-stat b { color: #244a95; font-size: 22px; }
        .issue-actions { min-width: 280px; }
        .issue-action-row { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
        .issue-form { display: grid; grid-template-columns: 1fr auto auto; gap: 8px; align-items: center; }
        .issue-form input[type="text"] { min-height: 34px; padding: 8px 10px; font-size: 12px; }
        .section-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .section-head h2 { margin-bottom: 6px; }
        .section-head p { margin: 0; color: #667085; font-size: 13px; line-height: 1.4; font-weight: 700; }
        details.report-details { padding: 0; overflow: hidden; }
        details.report-details > summary { list-style: none; cursor: pointer; display: flex; justify-content: space-between; align-items: center; gap: 14px; padding: 20px 22px; }
        details.report-details > summary::-webkit-details-marker { display: none; }
        details.report-details > summary h2 { margin: 0 0 6px; color: #244a95; font-size: 20px; }
        details.report-details > summary p { margin: 0; color: #667085; font-size: 13px; line-height: 1.4; font-weight: 700; }
        details.report-details > summary::after { content: "Open"; background: #edf3ff; color: #244a95; border: 1px solid #dce7fa; border-radius: 999px; padding: 8px 12px; font-size: 12px; font-weight: 900; white-space: nowrap; }
        details.report-details[open] > summary::after { content: "Hide"; }
        .details-body { padding: 0 22px 22px; }
        .print-title { display: none; }
        @page { size: landscape; margin: 8mm; }
        @media print {
            html, body { width: 100% !important; background: #fff !important; color: #111827 !important; }
            .sidebar, .page-header, .filter-card, .btn, .chart-section, .no-print { display: none !important; }
            .main { margin: 0 !important; padding: 0 !important; width: 100% !important; max-width: 100% !important; }
            .print-title { display: block !important; margin: 0 0 8px !important; color: #123f8c !important; font-size: 13pt !important; font-weight: 900 !important; }
            .summary-grid { display: grid !important; grid-template-columns: repeat(4, 1fr) !important; gap: 6px !important; margin: 0 0 8px !important; page-break-inside: avoid !important; break-inside: avoid !important; }
            .summary-grid.admin-summary { grid-template-columns: repeat(5, 1fr) !important; }
            .jobs-service-grid { display: grid !important; grid-template-columns: repeat(5, 1fr) !important; gap: 6px !important; margin-bottom: 8px !important; }
            .summary-card { min-height: 0 !important; padding: 7px 8px !important; border: 1px solid #d9e2f0 !important; border-radius: 6px !important; box-shadow: none !important; }
            .summary-card h3 { margin: 0 0 2px !important; font-size: 8.5pt !important; line-height: 1.2 !important; color: #334155 !important; }
            .summary-card p { margin: 0 !important; font-size: 14pt !important; line-height: 1.1 !important; color: #123f8c !important; }
            .card { margin: 0 !important; padding: 8px 0 0 !important; border: 0 !important; border-radius: 0 !important; box-shadow: none !important; overflow: visible !important; }
            .card h2 { margin: 0 0 6px !important; font-size: 12pt !important; color: #123f8c !important; }
            table.report-table { width: 100% !important; table-layout: fixed !important; border-collapse: collapse !important; border-radius: 0 !important; page-break-inside: auto !important; }
            .report-table th, .report-table td { padding: 4px 5px !important; border: 1px solid #dbe3ef !important; font-size: 7.2pt !important; line-height: 1.15 !important; color: #111827 !important; vertical-align: top !important; word-break: normal !important; overflow-wrap: break-word !important; white-space: normal !important; }
            .report-table th { background: #edf3ff !important; color: #123f8c !important; font-size: 6.8pt !important; text-transform: uppercase !important; }
            .report-table th:nth-child(1), .report-table td:nth-child(1) { width: 12% !important; }
            .report-table th:nth-child(2), .report-table td:nth-child(2) { width: 10% !important; }
            .report-table th:nth-child(3), .report-table td:nth-child(3),
            .report-table th:nth-child(4), .report-table td:nth-child(4),
            .report-table th:nth-child(5), .report-table td:nth-child(5) { width: 7% !important; }
            .report-table th:nth-child(6), .report-table td:nth-child(6),
            .report-table th:nth-child(7), .report-table td:nth-child(7) { width: 5% !important; text-align: center !important; }
            .report-table th:nth-child(8), .report-table td:nth-child(8) { width: 12% !important; }
            .report-table th:nth-child(9), .report-table td:nth-child(9) { width: 12% !important; }
            .report-table th:nth-child(10), .report-table td:nth-child(10) { width: 11% !important; }
            .report-table th:nth-child(11), .report-table td:nth-child(11) { display: none !important; }
            .report-grid { display: block !important; margin: 0 !important; }
            .focus-grid { display: block !important; margin: 0 !important; }
            .table-wrap { border: 0 !important; border-radius: 0 !important; overflow: visible !important; }
            details.report-details { display: block !important; padding: 8px 0 0 !important; }
            details.report-details > summary { display: block !important; padding: 0 !important; cursor: default !important; }
            details.report-details > summary::after { display: none !important; }
            .details-body { padding: 0 !important; display: block !important; }
            table.admin-table { width: 100% !important; min-width: 0 !important; table-layout: fixed !important; border-collapse: collapse !important; page-break-inside: auto !important; }
            .admin-table th, .admin-table td { padding: 4px 5px !important; border: 1px solid #dbe3ef !important; font-size: 7.2pt !important; line-height: 1.15 !important; color: #111827 !important; vertical-align: top !important; overflow-wrap: break-word !important; white-space: normal !important; }
            .admin-table th { background: #edf3ff !important; color: #123f8c !important; font-size: 6.8pt !important; text-transform: uppercase !important; }
            .admin-table td small { font-size: 6.5pt !important; color: #475467 !important; }
            .pill { display: inline-block !important; padding: 2px 4px !important; border-radius: 4px !important; font-size: 6.8pt !important; line-height: 1.1 !important; white-space: normal !important; }
            .code { color: #123f8c !important; font-weight: 800 !important; overflow-wrap: anywhere !important; }
            tr { page-break-inside: avoid !important; break-inside: avoid !important; }
        }
        @media (max-width: 1250px) { .filter-row { grid-template-columns: repeat(2, minmax(0, 1fr)); } .filter-actions { justify-content: stretch; } .filter-actions .btn { flex: 1 1 150px; } .summary-grid, .summary-grid.admin-summary { grid-template-columns: repeat(2, 1fr); } .report-grid, .focus-grid { grid-template-columns: 1fr; } }
        @media (max-width: 760px) { .sidebar { position: relative; width: 100%; height: auto; } .main { margin-left: 0; padding: 18px; } .summary-grid, .summary-grid.admin-summary, .filter-row, .issue-form { grid-template-columns: 1fr; } .filter-actions { display: grid; grid-template-columns: 1fr; } .filter-actions .btn { width: 100%; min-width: 0; } }

        /* PATCH 313: Stock Request / Inventory report — desktop-fit, responsive, no sideways scrolling. */
        .stock-report-shell{font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}.stock-report-top{display:flex;justify-content:space-between;gap:18px;align-items:flex-start;margin-bottom:16px}.stock-report-top h1{margin:0;color:#123f8c;font-size:28px}.stock-report-top p{margin:5px 0 0;color:#667085;font-weight:650}.stock-report-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.stock-filter-card{padding:16px}.stock-filter-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.stock-filter-grid label{display:block;color:#173f82;font-size:11px;font-weight:900;margin-bottom:5px}.stock-filter-grid input,.stock-filter-grid select{width:100%;min-width:0}.stock-filter-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:end}.stock-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin:16px 0}.stock-kpi{background:#fff;border:1px solid #dfe7f3;border-radius:16px;padding:16px;min-width:0}.stock-kpi small{display:block;color:#667085;font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.04em}.stock-kpi strong{display:block;color:#123f8c;font-size:27px;margin-top:4px}.stock-kpi span{display:block;color:#667085;font-size:10px;font-weight:700;margin-top:3px}.stock-report-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(300px,.65fr);gap:16px;margin-bottom:16px}.stock-panel{background:#fff;border:1px solid #dfe7f3;border-radius:18px;padding:17px;min-width:0}.stock-panel h2{margin:0;color:#123f8c;font-size:19px}.stock-panel .sub{margin:4px 0 14px;color:#667085;font-size:11px;font-weight:650}.stock-flow-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.stock-flow-step{border:1px solid #dfe7f3;border-radius:13px;padding:12px;background:#f8fbff;min-width:0}.stock-flow-step b{display:block;color:#123f8c;font-size:16px}.stock-flow-step span{display:block;color:#667085;font-size:10px;font-weight:750;margin-top:3px}.stock-branch-row{display:grid;grid-template-columns:72px minmax(0,1fr) 42px;gap:9px;align-items:center;margin:10px 0;font-size:11px;font-weight:850;color:#173f82}.stock-branch-bar{height:8px;border-radius:999px;background:#eaf0f9;overflow:hidden}.stock-branch-bar i{display:block;height:100%;background:#2e5dbd;border-radius:999px}.stock-item-table,.stock-detail-table,.stock-movement-table{width:100%;min-width:0;table-layout:fixed;border-collapse:collapse}.stock-item-table th,.stock-item-table td,.stock-detail-table th,.stock-detail-table td,.stock-movement-table th,.stock-movement-table td{padding:9px 7px;border-bottom:1px solid #edf1f7;white-space:normal;overflow-wrap:anywhere;vertical-align:top;font-size:10.5px}.stock-item-table th,.stock-detail-table th,.stock-movement-table th{color:#17418b;background:#eef4ff;font-size:9px;text-transform:uppercase;letter-spacing:.025em}.stock-item-table td b,.stock-detail-table td b,.stock-movement-table td b{color:#123f8c}.stock-positive{color:#067647;font-weight:900}.stock-negative{color:#b42318;font-weight:900}.stock-muted{color:#667085;font-size:9px;font-weight:700}.stock-section-head{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:10px}.stock-section-head h2{margin:0;color:#123f8c}.stock-section-head span{color:#667085;font-size:10px;font-weight:750}.stock-detail-box{margin-top:14px;border:1px solid #cfe0fb;border-radius:16px;background:#f7faff;padding:15px}.stock-detail-meta{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.stock-detail-meta div{background:#fff;border:1px solid #e2eaf5;border-radius:11px;padding:10px;min-width:0}.stock-detail-meta small{display:block;color:#667085;font-size:9px;font-weight:850;text-transform:uppercase}.stock-detail-meta b{display:block;color:#123f8c;margin-top:3px;overflow-wrap:anywhere}.stock-timeline{margin-top:12px}.stock-timeline-row{border-left:3px solid #b8cced;padding:6px 0 6px 12px;margin-left:5px}.stock-timeline-row b{color:#123f8c;font-size:10px}.stock-timeline-row span{display:block;color:#667085;font-size:9px;margin-top:2px}.stock-readonly{display:inline-flex;padding:5px 9px;border-radius:999px;background:#eef4ff;color:#17418b;font-size:9px;font-weight:900}.stock-report-note{background:#eef4ff;border:1px solid #d6e4fb;border-radius:13px;padding:11px 13px;color:#31517f;font-size:10.5px;font-weight:700;margin-bottom:14px}.stock-table-card{background:#fff;border:1px solid #dfe7f3;border-radius:18px;padding:16px;margin-bottom:16px;min-width:0;overflow:hidden}.stock-table-wrap{width:100%;overflow:visible}.stock-detail-table th:nth-child(1){width:15%}.stock-detail-table th:nth-child(2){width:15%}.stock-detail-table th:nth-child(3){width:15%}.stock-detail-table th:nth-child(4){width:12%}.stock-detail-table th:nth-child(5){width:14%}.stock-detail-table th:nth-child(6){width:13%}.stock-detail-table th:nth-child(7){width:10%}.stock-detail-table th:nth-child(8){width:6%}
        @media(max-width:1250px){.stock-filter-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.stock-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}.stock-report-grid{grid-template-columns:1fr}.stock-detail-meta{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:900px){.stock-report-top{display:block}.stock-report-actions{justify-content:flex-start;margin-top:10px}.stock-filter-grid,.stock-kpis,.stock-flow-grid{grid-template-columns:1fr 1fr}.stock-detail-table,.stock-detail-table tbody,.stock-detail-table tr,.stock-detail-table td,.stock-movement-table,.stock-movement-table tbody,.stock-movement-table tr,.stock-movement-table td{display:block;width:100%!important}.stock-detail-table thead,.stock-movement-table thead{display:none}.stock-detail-table tr,.stock-movement-table tr{border:1px solid #e1e8f2;border-radius:13px;padding:10px;margin-bottom:10px}.stock-detail-table td,.stock-movement-table td{border:0;padding:5px 0;display:grid!important;grid-template-columns:105px minmax(0,1fr);gap:8px}.stock-detail-table td::before,.stock-movement-table td::before{content:attr(data-label);color:#667085;font-size:9px;font-weight:900;text-transform:uppercase}.stock-detail-table td.stock-action::before{display:none}.stock-detail-table td.stock-action{display:block!important}.stock-item-table{font-size:9px}.stock-item-table th,.stock-item-table td{padding:7px 5px}}
        @media(max-width:620px){.stock-filter-grid,.stock-kpis,.stock-flow-grid,.stock-detail-meta{grid-template-columns:1fr}.stock-item-table,.stock-item-table tbody,.stock-item-table tr,.stock-item-table td{display:block;width:100%!important}.stock-item-table thead{display:none}.stock-item-table tr{border:1px solid #e1e8f2;border-radius:13px;padding:10px;margin-bottom:10px}.stock-item-table td{border:0;padding:4px 0;display:grid!important;grid-template-columns:115px minmax(0,1fr);gap:8px}.stock-item-table td::before{content:attr(data-label);color:#667085;font-size:9px;font-weight:900;text-transform:uppercase}}
    </style>
</head>
<body class="<?php echo $isManagerOversight ? 'manager-readonly' : ''; ?>">

<?php include "sidebar.php"; ?>

<div class="main">
    <?php /* PATCH 235: Never expose another department's report tabs. Billing owns Billing Reports only. */ ?>
    <?php if (!$isBillingDepartmentUser && !$isCeoJobsDash): ?>
    <div class="report-switch no-print">
        <?php if ($role === "ADMIN"): ?>
            <a class="<?php echo $isAdminReport ? "active" : ""; ?>" href="reports.php?type=admin">Admin Weekly</a>
        <?php endif; ?>
        <?php if (!$isSwAsiaReportUser && in_array("pouch", $allowedReportTypes, true)): ?><a class="<?php echo $isPouchReport ? "active" : ""; ?>" href="reports.php?type=pouch">Pouch Reports</a><?php endif; ?>
        <?php if ($canViewJobsReport): ?>
            <a class="<?php echo $isJobsReport ? "active" : ""; ?>" href="reports.php?type=jobs">Jobs Reports</a>
        <?php endif; ?>
        <?php if ($canViewStockRequestReport): ?>
            <a class="<?php echo $isStockRequestReport ? "active" : ""; ?>" href="reports.php?type=stock">Stock Reports</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($isAdminReport): ?>
    <?php $successMessage = reportGetFlash("success"); $errorMessage = reportGetFlash("error"); ?>
    <div class="print-title">
        ORDESK Admin Weekly Activity Report | <?php echo h($report_from); ?> to <?php echo h($report_to); ?>
    </div>

    <?php if ($successMessage !== ""): ?>
        <div class="alert alert-success"><?php echo h($successMessage); ?></div>
    <?php endif; ?>

    <?php if ($errorMessage !== ""): ?>
        <div class="alert alert-error"><?php echo h($errorMessage); ?></div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1>Admin Weekly Activity Report</h1>
            <p>System Admin work summary for user actions, ticket monitoring, file access, issue checks, and department health.</p>
            <div class="report-meta">
                <span class="pill blue"><?php echo h($report_from); ?> to <?php echo h($report_to); ?></span>
                <span class="pill gray"><?php echo h($full_name ?: $email ?: "System Admin"); ?></span>
                <span class="pill green">ADMIN</span>
            </div>
        </div>

        <div>
            <a href="reports.php?<?php echo h($adminQueryString); ?>" class="btn btn-success">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-light">Print</button>
        </div>
    </div>

    <div class="summary-grid admin-summary">
        <div class="summary-card"><h3>Admin Actions</h3><p><?php echo intval($adminActionsTotal); ?></p></div>
        <div class="summary-card"><h3>File Access Actions</h3><p><?php echo intval($adminFileActionsTotal); ?></p></div>
        <div class="summary-card"><h3>Tickets Monitored</h3><p><?php echo intval($adminTicketsMonitored); ?></p></div>
        <div class="summary-card"><h3>Issues Detected</h3><p><?php echo intval($adminIssuesTotal); ?></p></div>
        <div class="summary-card"><h3>Issue Reviews / Fixes</h3><p><?php echo intval($adminResolvedThisWeek); ?></p></div>
    </div>

    <div class="card filter-card">
        <h2>Weekly Coverage</h2>

        <form method="GET" class="filter-row">
            <div class="form-group">
                <label>Date From</label>
                <input type="date" name="report_from" value="<?php echo h($report_from); ?>">
            </div>

            <div class="form-group">
                <label>Date To</label>
                <input type="date" name="report_to" value="<?php echo h($report_to); ?>">
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="reports.php?type=pouch" class="btn btn-light">Clear</a>
                <a href="reports.php?<?php echo h($adminQueryString); ?>" class="btn btn-success">CSV</a>
            </div>
        </form>
    </div>

    <div class="focus-grid">
        <div class="focus-card">
            <h3>This Week Focus</h3>
            <div class="focus-stat">
                <span>Critical / High Issues</span>
                <b><?php echo intval($adminCriticalHigh); ?></b>
            </div>
            <div class="focus-stat">
                <span>System Checks</span>
                <b><?php echo intval($adminSystemChecks); ?></b>
            </div>
            <div class="focus-stat">
                <span>Reviewed / Fixed</span>
                <b><?php echo intval($adminResolvedThisWeek); ?></b>
            </div>
            <div class="focus-stat">
                <span>Files Checked</span>
                <b><?php echo intval($adminFileActionsTotal); ?></b>
            </div>
        </div>

        <div class="card">
            <div class="section-head">
                <div>
                    <h2>Priority Issue Watch</h2>
                    <p>Current detected issues that need review first.</p>
                </div>
                <span class="pill <?php echo $adminCriticalHigh > 0 ? "red" : "green"; ?>"><?php echo intval($adminCriticalHigh); ?> critical/high</span>
            </div>

            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Severity</th>
                            <th>Issue</th>
                            <th>Ticket</th>
                            <th>Module</th>
                            <th>Latest Review</th>
                            <th class="no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($adminIssues) > 0): ?>
                            <?php foreach (array_slice($adminIssues, 0, 5) as $issue): ?>
                                <?php $ticket = $issue["ticket"] ?? []; $issuePayload = adminControlIssuePayload($issue); $latestReview = $adminIssueResolutionMap[$issuePayload["issue_key"]] ?? null; ?>
                                <tr>
                                    <td><span class="pill <?php echo reportToneClass($issue["severity"] ?? "INFO"); ?>"><?php echo h($issue["severity"] ?? "INFO"); ?></span></td>
                                    <td>
                                        <b><?php echo h($issue["type"] ?? "Issue"); ?></b>
                                        <small><?php echo h($issue["message"] ?? ""); ?></small>
                                    </td>
                                    <td><a href="<?php echo h($ticket["link"] ?? "#"); ?>"><?php echo h($ticket["code"] ?? "-"); ?></a></td>
                                    <td><?php echo h($ticket["module"] ?? "-"); ?></td>
                                    <td>
                                        <?php if ($latestReview): ?>
                                            <span class="pill <?php echo ($latestReview["resolution_status"] ?? "") === "FIXED" ? "green" : "blue"; ?>"><?php echo h($latestReview["resolution_status"] ?? "REVIEWED"); ?></span>
                                            <small><?php echo h(adminControlFormatDate($latestReview["created_at"] ?? "")); ?></small>
                                        <?php else: ?>
                                            <span class="pill orange">NEW</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="issue-actions no-print">
                                        <div class="issue-action-row">
                                            <a class="btn btn-small btn-light" href="<?php echo h($ticket["link"] ?? "#"); ?>">Open Fix</a>
                                        </div>
                                        <form method="POST" class="issue-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="mark_admin_issue">
                                            <?php echo adminControlIssueHiddenFields($issue); ?>
                                            <input type="text" name="resolution_remarks" placeholder="Fix note / action taken">
                                            <button type="submit" class="btn btn-small btn-light" name="resolution_status" value="REVIEWED">Reviewed</button>
                                            <button type="submit" class="btn btn-small btn-success" name="resolution_status" value="FIXED">Fixed</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="empty">No priority issues detected.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <details class="card report-details">
        <summary>
            <div>
                <h2>Activity Breakdown</h2>
                <p>Chart view of this week's admin activity by module.</p>
            </div>
        </summary>
        <div class="details-body chart-section">
        <div class="chart-card">
            <div class="bar-chart" id="barChart"></div>
        </div>
        </div>
    </details>

    <details class="card report-details">
        <summary>
            <div>
                <h2>Issue Review / Fix Log</h2>
                <p><?php echo intval($adminResolvedThisWeek); ?> issue review or fix action(s) in the selected week.</p>
            </div>
        </summary>
        <div class="details-body">
        <div class="table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Ticket</th>
                        <th>Module</th>
                        <th>Issue</th>
                        <th>Admin</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($adminResolvedRows) > 0): ?>
                        <?php foreach ($adminResolvedRows as $row): ?>
                            <tr>
                                <td><?php echo h(adminControlFormatDate($row["created_at"] ?? "")); ?></td>
                                <td><span class="pill <?php echo ($row["resolution_status"] ?? "") === "FIXED" ? "green" : "blue"; ?>"><?php echo h($row["resolution_status"] ?? "REVIEWED"); ?></span></td>
                                <td><a href="<?php echo h($row["ticket_link"] ?? "#"); ?>"><?php echo h($row["ticket_code"] ?? "-"); ?></a></td>
                                <td><?php echo h($row["module"] ?? "-"); ?></td>
                                <td>
                                    <b><?php echo h($row["issue_type"] ?? "Issue"); ?></b>
                                    <small><?php echo h($row["issue_message"] ?? ""); ?></small>
                                </td>
                                <td><?php echo h($row["resolved_by_name"] ?: ($row["resolved_by_email"] ?? "-")); ?></td>
                                <td><?php echo h($row["remarks"] ?: "-"); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="empty">No issue review or fix log found for this week.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        </div>
    </details>

    <details class="card report-details">
        <summary>
            <div>
                <h2>Admin Actions Log</h2>
                <p><?php echo count($adminActivityRows); ?> recorded action(s) in the selected week.</p>
            </div>
        </summary>
        <div class="details-body">
        <div class="table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Admin / User</th>
                        <th>Module</th>
                        <th>Action</th>
                        <th>Reference</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($adminActivityRows) > 0): ?>
                        <?php foreach ($adminActivityRows as $row): ?>
                            <tr>
                                <td><?php echo h(adminControlFormatDate($row["created_at"] ?? "")); ?></td>
                                <td>
                                    <b><?php echo h($row["user_email"] ?? "-"); ?></b>
                                    <small><?php echo h(trim(($row["role"] ?? "") . " " . ($row["branch"] ?? "")) ?: "-"); ?></small>
                                </td>
                                <td><?php echo h($row["module"] ?? "-"); ?></td>
                                <td><span class="pill <?php echo reportToneClass($row["action"] ?? "INFO"); ?>"><?php echo h($row["action"] ?? "-"); ?></span></td>
                                <td><span class="code"><?php echo h($row["reference_code"] ?? "-"); ?></span></td>
                                <td><?php echo h($row["details"] ?? "-"); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="empty">No admin activity logs found for this week.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        </div>
    </details>

    <details class="card report-details">
        <summary>
            <div>
                <h2>Tickets Monitored This Week</h2>
                <p><?php echo intval($adminTicketsMonitored); ?> ticket movement record(s) in the selected week.</p>
            </div>
        </summary>

        <div class="details-body">
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Ticket</th>
                            <th>Module</th>
                            <th>Owner</th>
                            <th>Status</th>
                            <th>Last Movement</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($adminTicketRows) > 0): ?>
                            <?php foreach (array_slice($adminTicketRows, 0, 12) as $ticket): ?>
                                <tr>
                                    <td><a href="<?php echo h($ticket["link"] ?? "#"); ?>"><?php echo h($ticket["code"] ?? "-"); ?></a></td>
                                    <td><?php echo h($ticket["module"] ?? "-"); ?></td>
                                    <td><?php echo h($ticket["owner"] ?? "-"); ?></td>
                                    <td><span class="pill <?php echo reportToneClass($ticket["status"] ?? "INFO"); ?>"><?php echo h($ticket["status"] ?? "-"); ?></span></td>
                                    <td><?php echo h(adminControlFormatDate($ticket["updated_at"] ?: ($ticket["created_at"] ?? ""))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="empty">No ticket movement found for this week.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </details>

    <details class="card report-details">
        <summary>
            <div>
                <h2>File Access Logs</h2>
                <p><?php echo intval($adminFileActionsTotal); ?> secure storage action(s) in the selected week.</p>
            </div>
        </summary>

        <div class="details-body">
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Scope</th>
                            <th>Action</th>
                            <th>User</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($adminFileRows) > 0): ?>
                            <?php foreach ($adminFileRows as $row): ?>
                                <tr>
                                    <td><?php echo h(adminControlFormatDate($row["created_at"] ?? "")); ?></td>
                                    <td><?php echo h($row["storage_scope"] ?? "-"); ?></td>
                                    <td><span class="pill <?php echo reportToneClass($row["action"] ?? "INFO"); ?>"><?php echo h($row["action"] ?? "-"); ?></span></td>
                                    <td>
                                        <b><?php echo h($row["user_email"] ?? "-"); ?></b>
                                        <small><?php echo h($row["department"] ?? ($row["role"] ?? "-")); ?></small>
                                    </td>
                                    <td><?php echo h($row["details"] ?? "-"); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="empty">No admin file access logs found for this week.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </details>

    <details class="card report-details">
        <summary>
            <div>
                <h2>Department Monitoring</h2>
                <p><?php echo count($adminDepartmentRows); ?> monitored module(s) with current workload status.</p>
            </div>
        </summary>

        <div class="details-body">
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Module</th>
                            <th>Active</th>
                            <th>Final</th>
                            <th>Issues</th>
                            <th>Last Activity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($adminDepartmentRows) > 0): ?>
                            <?php foreach (array_slice($adminDepartmentRows, 0, 12) as $row): ?>
                                <?php $issueCount = intval($row["issues"] ?? 0); ?>
                                <tr>
                                    <td>
                                        <b><?php echo h($row["module"] ?? "-"); ?></b>
                                        <small><?php echo h($row["department"] ?? "-"); ?></small>
                                    </td>
                                    <td><span class="pill blue"><?php echo intval($row["active"] ?? 0); ?></span></td>
                                    <td><span class="pill green"><?php echo intval($row["completed"] ?? 0); ?></span></td>
                                    <td><span class="pill <?php echo $issueCount > 0 ? "red" : "green"; ?>"><?php echo $issueCount; ?></span></td>
                                    <td><?php echo h($row["last_activity"] ?? "-"); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="empty">No department monitoring records available.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </details>

    <?php elseif ($isBillingReport): ?>
    <div class="sm-jobs-dashboard">
        <div class="sm-jobs-header">
            <div>
                <h1>Billing Reports</h1>
                <p>Billing reporting workspace for branch requests, dispatches, turnaround, aging, and action-required monitoring.</p>
            </div>
            <div class="sm-header-right no-print">
                <div class="sm-header-actions">
                    <button type="submit" form="billingReportFilterForm" class="btn btn-primary">Apply</button>
                    <a href="reports.php?type=billing" class="btn btn-light">Clear</a>
                    <a href="reports.php?<?php echo h($billingExportQueryString); ?>" class="btn btn-light">Export CSV</a>
                    <button type="button" onclick="window.print()" class="btn btn-light">Summary Report</button>
                </div>
                <div class="sm-last-updated">Last updated: <?php echo h(date("M d, Y • h:i A")); ?></div>
            </div>
        </div>

        <form method="GET" class="sm-filter-card" id="billingReportFilterForm">
            <input type="hidden" name="type" value="billing">
            <div class="sm-filter-grid">
                <div class="form-group">
                    <label>Date From</label>
                    <input type="date" name="date_from" value="<?php echo h($date_from); ?>">
                </div>
                <div class="form-group">
                    <label>Date To</label>
                    <input type="date" name="date_to" value="<?php echo h($date_to); ?>">
                </div>
                <div class="form-group">
                    <label>Branch</label>
                    <select name="billing_branch">
                        <option value="">All Branches</option>
                        <?php foreach ($billingBranches as $billingBranchOption): ?>
                            <option value="<?php echo h($billingBranchOption); ?>" <?php echo $billing_branch_filter === $billingBranchOption ? "selected" : ""; ?>><?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($billingBranchOption) : $billingBranchOption); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="billing_status">
                        <option value="">All Status</option>
                        <?php foreach ($billingStatuses as $billingStatusOption): ?>
                            <option value="<?php echo h($billingStatusOption); ?>" <?php echo $billing_status_filter === $billingStatusOption ? "selected" : ""; ?>><?php echo h(reportBillingStatusLabel($billingStatusOption)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Direction</label>
                    <select name="billing_direction">
                        <option value="">All Directions</option>
                        <option value="request" <?php echo $billing_direction_filter === "request" ? "selected" : ""; ?>>Branch Request</option>
                        <option value="dispatch" <?php echo $billing_direction_filter === "dispatch" ? "selected" : ""; ?>>Billing Dispatch</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Search</label>
                    <input type="text" name="billing_search" placeholder="Ticket, branch, particulars..." value="<?php echo h($billing_search); ?>">
                </div>
            </div>
        </form>

        <?php
            // PATCH 236: Friendly KPIs focus on Billing-owned work, while dispatch detail stays in monitoring.
            $billingPendingCount = intval($billingRequestStatusCounts["PENDING"] ?? 0);
            $billingForReceiveCount = intval($billingRequestStatusCounts["APPROVED"] ?? 0);
            $billingNeedRevisionCount = intval($billingRequestStatusCounts["NEED REVISION"] ?? 0);
            $billingTransitCount = intval($billingDispatchStatusCounts["IN TRANSIT"] ?? 0);
            $billingReceivedCount = intval($billingStatusCounts["RECEIVED"] ?? 0);
            $billingCompletedCount = intval($billingStatusCounts["COMPLETED"] ?? 0);
            $billingRequestCompletedCount = intval($billingRequestStatusCounts["COMPLETED"] ?? 0);
            $billingDispatchCompletedCount = intval($billingDispatchStatusCounts["COMPLETED"] ?? 0);
            $billingActionNowTotal = intval($billingActionCounts["Pending Review"] ?? 0)
                + intval($billingActionCounts["For Billing Receive"] ?? 0)
                + intval($billingActionCounts["Received / For Completion"] ?? 0)
                + intval($billingActionCounts["Need Revision"] ?? 0)
                + intval($billingActionCounts["4+ Days Open"] ?? 0);
            $billingDispatchMonitorTotal = array_sum($billingDispatchMonitoringCounts);
        ?>
        <div class="sm-kpi-grid">
            <div class="sm-kpi-card tone-total">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("total"); ?></div>
                <div><div class="sm-kpi-label">Total Tickets</div><div class="sm-kpi-value"><?php echo intval($billingTotal); ?></div><div class="sm-kpi-note">100% of filtered records</div></div>
            </div>
            <div class="sm-kpi-card tone-pending">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("pending"); ?></div>
                <div><div class="sm-kpi-label">Pending Review</div><div class="sm-kpi-value"><?php echo $billingPendingCount; ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($billingPendingCount, $billingTotal); ?>% of total</div></div>
            </div>
            <div class="sm-kpi-card tone-received">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("received"); ?></div>
                <div><div class="sm-kpi-label">For Billing Receive</div><div class="sm-kpi-value"><?php echo $billingForReceiveCount; ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($billingForReceiveCount, $billingTotal); ?>% of total</div></div>
            </div>
            <div class="sm-kpi-card tone-pending">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("warning"); ?></div>
                <div><div class="sm-kpi-label">Need Revision</div><div class="sm-kpi-value"><?php echo $billingNeedRevisionCount; ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($billingNeedRevisionCount, $billingTotal); ?>% of total</div></div>
            </div>
            <div class="sm-kpi-card tone-release">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("release"); ?></div>
                <div><div class="sm-kpi-label">In Transit</div><div class="sm-kpi-value"><?php echo $billingTransitCount; ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($billingTransitCount, $billingTotal); ?>% of total</div></div>
            </div>
            <div class="sm-kpi-card tone-completed">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("completed"); ?></div>
                <div><div class="sm-kpi-label">Completed</div><div class="sm-kpi-value"><?php echo $billingCompletedCount; ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($billingCompletedCount, $billingTotal); ?>% of total</div></div>
            </div>
        </div>

        <div class="sm-dashboard-grid">
            <section class="sm-panel billing-process-panel">
                <div class="sm-panel-head">
                    <div>
                        <h2>Billing Process Overview</h2>
                        <p>Two simple flows show incoming Branch Requests and outgoing Billing Dispatches separately.</p>
                    </div>
                    <span class="pill blue"><?php echo intval($billingActiveTotal); ?> active</span>
                </div>
                <div class="billing-process-lanes">
                    <div class="billing-process-lane">
                        <div class="billing-lane-head"><strong>Branch Requests</strong><span>Branch → Billing</span></div>
                        <?php $billingRequestWorkflow = [
                            ["Pending Review", $billingPendingCount, "pending", "pending"],
                            ["Approved", $billingForReceiveCount, "progress", "progress"],
                            ["Received by Billing", intval($billingRequestStatusCounts["RECEIVED"] ?? 0), "received", "received"],
                            ["Completed", $billingRequestCompletedCount, "completed", "completed"],
                        ]; ?>
                        <div class="billing-lane-flow">
                            <?php foreach ($billingRequestWorkflow as $billingStage): ?>
                                <div class="sm-stage <?php echo h($billingStage[2]); ?>">
                                    <div class="sm-stage-icon"><?php echo reportSmIcon($billingStage[3]); ?></div>
                                    <div class="sm-stage-label"><?php echo h($billingStage[0]); ?></div>
                                    <div class="sm-stage-value"><?php echo intval($billingStage[1]); ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="billing-process-lane">
                        <div class="billing-lane-head"><strong>Billing Dispatches</strong><span>Billing → Branch</span></div>
                        <?php $billingDispatchWorkflow = [
                            ["Ready for Dispatch", intval($billingDispatchStatusCounts["READY FOR DISPATCH"] ?? 0), "release", "release"],
                            ["In Transit", $billingTransitCount, "release", "release"],
                            ["Received by Branch", intval($billingDispatchStatusCounts["RECEIVED"] ?? 0), "received", "received"],
                            ["Completed", $billingDispatchCompletedCount, "completed", "completed"],
                        ]; ?>
                        <div class="billing-lane-flow">
                            <?php foreach ($billingDispatchWorkflow as $billingStage): ?>
                                <div class="sm-stage <?php echo h($billingStage[2]); ?>">
                                    <div class="sm-stage-icon"><?php echo reportSmIcon($billingStage[3]); ?></div>
                                    <div class="sm-stage-label"><?php echo h($billingStage[0]); ?></div>
                                    <div class="sm-stage-value"><?php echo intval($billingStage[1]); ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="billing-exception-strip">
                    <strong>Exceptions</strong>
                    <span class="billing-exception-chip">Need Revision <b><?php echo $billingNeedRevisionCount; ?></b></span>
                    <span class="billing-exception-chip">Cancelled <b><?php echo intval($billingStatusCounts["CANCELLED"] ?? 0); ?></b></span>
                </div>
            </section>

            <section class="sm-panel">
                <div class="sm-panel-head">
                    <div>
                        <h2>Billing Aging & Attention</h2>
                        <p>Age of open Billing tickets from creation. Shorter buckets highlight tickets that are taking longer to move.</p>
                    </div>
                    <span class="pill blue"><?php echo intval($billingActiveTotal); ?> open</span>
                </div>
                <div class="sm-aging-grid">
                    <?php $billingAgingIndex = 0; foreach ($billingAgingCounts as $agingLabel => $agingCount): $billingAgingIndex++; ?>
                        <div class="sm-aging-card <?php echo $billingAgingIndex === 3 ? "attention" : ($billingAgingIndex === 4 ? "danger" : ""); ?>">
                            <div class="sm-aging-label"><?php echo h($agingLabel); ?></div>
                            <div class="sm-aging-value"><?php echo intval($agingCount); ?></div>
                            <div class="sm-aging-share"><?php echo reportJobsPercent($agingCount, $billingActiveTotal); ?>%</div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="sm-aging-overdue">
                    <div><strong>Needs Attention</strong><br><b><?php echo intval($billingAttentionTotal); ?></b></div>
                    <div class="sm-aging-overdue-note">Need Revision or 4+ days open<br><?php echo reportJobsPercent($billingAttentionTotal, $billingActiveTotal); ?>% of open tickets</div>
                </div>
            </section>
        </div>

        <div class="sm-dashboard-grid">
            <section class="sm-panel">
                <div class="sm-panel-head">
                    <div>
                        <h2>Tickets by Branch</h2>
                        <p>Filtered Billing activity by the branch on the other side of the transaction.</p>
                    </div>
                </div>
                <?php if (count($billingBranchChartCounts) > 0): ?>
                    <?php $billingBranchMax = max(array_values($billingBranchChartCounts)); ?>
                    <div class="sm-branch-chart">
                        <?php foreach ($billingBranchChartCounts as $billingBranchCode => $billingBranchCount):
                            $billingBranchDisplay = $billingBranchCode === "__OTHERS__" ? "Others" : (function_exists("ordesk_branch_label") ? ordesk_branch_label($billingBranchCode) : $billingBranchCode);
                            $billingBranchHeight = $billingBranchMax > 0 ? max(6, round(($billingBranchCount / $billingBranchMax) * 175)) : 6;
                            $billingBranchLink = "reports.php?" . http_build_query([
                                "type" => "billing",
                                "date_from" => $date_from,
                                "date_to" => $date_to,
                                "billing_branch" => $billingBranchCode === "__OTHERS__" ? "" : $billingBranchCode,
                                "billing_status" => $billing_status_filter,
                                "billing_direction" => $billing_direction_filter,
                                "billing_search" => $billing_search,
                            ]);
                        ?>
                            <a class="sm-branch-item" href="<?php echo h($billingBranchLink); ?>" title="Filter to <?php echo h($billingBranchDisplay); ?>">
                                <div class="sm-branch-plot">
                                    <div class="sm-branch-count"><?php echo intval($billingBranchCount); ?></div>
                                    <div class="sm-branch-bar" style="height:<?php echo intval($billingBranchHeight); ?>px"></div>
                                </div>
                                <div class="sm-branch-label"><?php echo h($billingBranchDisplay); ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty">No branch activity for the selected filters.</div>
                <?php endif; ?>
            </section>

            <section class="sm-panel">
                <div class="sm-panel-head">
                    <div>
                        <h2>Action Required & Dispatch Monitoring</h2>
                        <p>Billing actions are separated from dispatch statuses so users can see what to do now versus what to monitor.</p>
                    </div>
                </div>
                <div class="billing-subhead">
                    <div><h3>Action Required</h3><p>Items that Billing can review, receive, complete, or follow up.</p></div>
                    <span class="pill orange"><?php echo intval($billingActionNowTotal); ?> attention</span>
                </div>
                <?php
                    $billingActionDisplay = [
                        ["Pending Review", intval($billingActionCounts["Pending Review"] ?? 0), "Review", "attention"],
                        ["For Billing Receive", intval($billingActionCounts["For Billing Receive"] ?? 0), "Receive", "mild"],
                        ["Received / For Completion", intval($billingActionCounts["Received / For Completion"] ?? 0), "Complete", "attention"],
                        ["Need Revision Follow-up", intval($billingActionCounts["Need Revision"] ?? 0), "Follow-up", "attention"],
                        ["4+ Days Open", intval($billingActionCounts["4+ Days Open"] ?? 0), "Priority", "critical"],
                    ];
                ?>
                <?php if ($billingActionNowTotal > 0): ?>
                    <div class="billing-action-list">
                        <?php foreach ($billingActionDisplay as $actionItem): ?>
                            <?php if (intval($actionItem[1]) <= 0) continue; ?>
                            <div class="billing-action-row">
                                <div class="billing-action-label"><?php echo h($actionItem[0]); ?></div>
                                <div class="billing-action-count"><?php echo intval($actionItem[1]); ?></div>
                                <span class="sm-severity <?php echo h($actionItem[3]); ?>"><?php echo h($actionItem[2]); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="billing-friendly-empty"><span class="empty-icon"><?php echo reportSmIcon("completed"); ?></span><span>No items need Billing action right now.</span></div>
                <?php endif; ?>

                <div class="billing-section-divider"></div>
                <div class="billing-subhead">
                    <div><h3>Dispatch Monitoring</h3><p>Outgoing Billing dispatches that are moving to a branch.</p></div>
                    <span class="pill blue"><?php echo intval($billingDispatchMonitorTotal); ?> active</span>
                </div>
                <?php if ($billingDispatchMonitorTotal > 0): ?>
                    <div class="billing-monitor-list">
                        <?php foreach ($billingDispatchMonitoringCounts as $monitorLabel => $monitorCount): ?>
                            <?php if (intval($monitorCount) <= 0) continue; ?>
                            <div class="billing-monitor-row">
                                <div class="billing-monitor-label"><?php echo h($monitorLabel); ?></div>
                                <div class="billing-monitor-count"><?php echo intval($monitorCount); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="billing-friendly-empty"><span class="empty-icon"><?php echo reportSmIcon("release"); ?></span><span>No active Billing dispatches to monitor.</span></div>
                <?php endif; ?>

                <div class="billing-direction-grid" style="margin-top:12px">
                    <div class="billing-direction-card"><span>Total Branch Requests</span><b><?php echo intval($billingRequestTotal); ?></b></div>
                    <div class="billing-direction-card"><span>Total Billing Dispatches</span><b><?php echo intval($billingDispatchTotal); ?></b></div>
                </div>
            </section>
        </div>

        <div class="sm-management-report-grid">
            <section class="sm-panel">
                <div class="sm-panel-head">
                    <div><h2>Management Summary</h2><p>Quick operational indicators for Billing reporting and manager review.</p></div>
                </div>
                <div class="sm-management-grid">
                    <div class="sm-insight">
                        <div class="sm-insight-icon"><?php echo reportSmIcon("branch"); ?></div>
                        <div><div class="sm-insight-label">Highest Volume Branch</div><div class="sm-insight-value"><?php echo h($billingHighestBranchLabel); ?></div><div class="sm-insight-note"><?php echo intval($billingHighestBranchCount); ?> tickets (<?php echo reportJobsPercent($billingHighestBranchCount, $billingTotal); ?>%)</div></div>
                    </div>
                    <div class="sm-insight">
                        <div class="sm-insight-icon"><?php echo reportSmIcon("completed"); ?></div>
                        <div><div class="sm-insight-label">Completed This Month</div><div class="sm-insight-value"><?php echo intval($billingCompletedThisMonth); ?></div><div class="sm-insight-note">Current calendar month</div></div>
                    </div>
                    <div class="sm-insight">
                        <div class="sm-insight-icon"><?php echo reportSmIcon("clock"); ?></div>
                        <div><div class="sm-insight-label">Average Turnaround</div><div class="sm-insight-value"><?php echo $billingAverageTurnaroundDays !== null ? h(number_format($billingAverageTurnaroundDays, 1) . " days") : "—"; ?></div><div class="sm-insight-note">Creation to completion</div></div>
                    </div>
                    <div class="sm-insight">
                        <div class="sm-insight-icon"><?php echo reportSmIcon("warning"); ?></div>
                        <div><div class="sm-insight-label">Oldest Open Ticket</div><div class="sm-insight-value"><?php echo $billingOldestOpenTicket !== "" ? h($billingOldestOpenDays . " days") : "—"; ?></div><div class="sm-insight-note"><?php echo $billingOldestOpenTicket !== "" ? h($billingOldestOpenTicket) : "No open ticket"; ?></div></div>
                    </div>
                </div>
            </section>

            <div class="sm-summary-callout">
                <div class="sm-summary-icon"><?php echo reportSmIcon("report"); ?></div>
                <div>
                    <h3>Report Summary</h3>
                    <p><b><?php echo intval($billingTotal); ?></b> Billing tickets match the selected filters. <b><?php echo intval($billingPendingCount); ?></b> Branch Request<?php echo intval($billingPendingCount) === 1 ? " is" : "s are"; ?> pending review, <b><?php echo intval($billingForReceiveCount); ?></b> <?php echo intval($billingForReceiveCount) === 1 ? "is" : "are"; ?> ready for Billing receive, <b><?php echo intval($billingTransitCount); ?></b> Billing dispatch<?php echo intval($billingTransitCount) === 1 ? " is" : "es are"; ?> in transit, and <b><?php echo intval($billingAttentionTotal); ?></b> open ticket<?php echo intval($billingAttentionTotal) === 1 ? " needs" : "s need"; ?> attention due to revision or aging.</p>
                </div>
            </div>
        </div>

        <section class="sm-details-card">
            <div class="sm-details-head">
                <div>
                    <h2>Detailed Billing Report</h2>
                    <div class="sm-inline-note">Compact report view. Open a ticket for complete particulars, attachments, remarks, and history.</div>
                </div>
                <span class="pill blue"><?php echo intval($billingTotal); ?> ticket<?php echo intval($billingTotal) === 1 ? "" : "s"; ?></span>
            </div>
            <table class="billing-compact-table">
                <thead>
                    <tr><th>Ticket No.</th><th>Created</th><th>Direction</th><th>Branch</th><th>Status</th><th>Items</th><th>Age</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php if (count($billingRows) > 0): ?>
                        <?php foreach (array_slice($billingRows, 0, 25) as $billingRow):
                            $billingRowStatus = strtoupper(trim((string)($billingRow["status"] ?? "")));
                            $billingRowClosed = in_array($billingRowStatus, ["COMPLETED", "CANCELLED"], true);
                            $billingRowDirection = reportBillingDirection($billingRow);
                            $billingRowMode = $billingRowDirection === "dispatch" ? "dispatches" : "branch_requests";
                        ?>
                            <tr>
                                <td><span class="code"><?php echo h($billingRow["ticket_no"] ?? "-"); ?></span></td>
                                <td><?php echo h(substr((string)($billingRow["created_at"] ?? "-"), 0, 10)); ?></td>
                                <td><?php echo h(reportBillingDirectionLabel($billingRow)); ?></td>
                                <td><?php echo h(reportBillingCounterpartBranch($billingRow) ?: "-"); ?></td>
                                <td><span class="pill <?php echo h(reportBillingStatusClass($billingRowStatus)); ?>"><?php echo h(reportBillingStatusLabel($billingRowStatus)); ?></span></td>
                                <td><?php echo intval($billingRow["item_count"] ?? 0); ?></td>
                                <td><?php echo $billingRowClosed ? "Closed" : h(reportBillingAgeDays($billingRow["created_at"] ?? "") . "d"); ?></td>
                                <td><a class="btn btn-light" href="billing_ticketing.php?mode=<?php echo h($billingRowMode); ?>&ticket_id=<?php echo intval($billingRow["id"] ?? 0); ?>">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="empty">No Billing tickets found for the selected filters.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <div class="sm-table-footer">Showing <?php echo min(25, intval($billingTotal)); ?> of <?php echo intval($billingTotal); ?> filtered Billing tickets.</div>
        </section>
    </div>


    <?php elseif ($isStockRequestReport): ?>
    <?php
        $stockBaseParams = $_GET; unset($stockBaseParams['export'],$stockBaseParams['stock_detail']);
        $stockSummaryParams = array_merge($stockBaseParams,['type'=>'stock','export'=>'stock_summary_csv']);
        $stockDetailParamsExport = array_merge($stockBaseParams,['type'=>'stock','export'=>'stock_detail_csv']);
        $maxBranchCount = count($stockBranchStats) ? max($stockBranchStats) : 1;
        $requestTypeOptions=['BRANCH_MATERIAL'=>'Branch Materials','BRANCH_SOLUTION'=>'Goldsmith Items / Solutions','STOCK_REPLENISHMENT'=>'Stock Control Replenishment'];
        $movementOptions=['RESERVE'=>'Reserved','UNRESERVE'=>'Reservation Released','OUT_TO_POUCH'=>'Outgoing to Branch','REPLENISHMENT_RECEIVED'=>'Replenishment Received','MANUAL_STOCK_IN'=>'Manual Stock In','PHYSICAL_COUNT'=>'Physical Count Adjustment','ADMIN_ADJUSTMENT'=>'System Admin Adjustment'];
        $statusOptions=['SUBMITTED','PENDING_MANAGER_APPROVAL','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','MANAGER_DECLINED','STOCK_PREPARING','READY_FOR_POUCH','IN_POUCH','IN_TRANSIT','ADMIN_PROCESSING','READY_FOR_RELEASE','RELEASED','COMPLETED','CANCELLED'];
        $catalog = array_merge(stockreq_material_catalog(),stockreq_solution_catalog());
        $branchOptions=[]; foreach($stockRequestRows as $rr){$bb=strtoupper(trim((string)$rr['branch']));if($bb!=='')$branchOptions[$bb]=1;} if($isManagerOversight&&$role!=='ADMIN')$branchOptions=array_fill_keys($stockManagerBranches,1); ksort($branchOptions);
        $reqUnique=[];foreach($stockRequestRows as $rr)$reqUnique[(int)$rr['id']]=$rr; $requestList=array_values($reqUnique);
        $stockPage=max(1,(int)($_GET['stock_page']??1));$stockPageSize=35;$stockPageCount=max(1,(int)ceil(max(1,count($requestList))/$stockPageSize));if($stockPage>$stockPageCount)$stockPage=$stockPageCount;$stockPageRows=array_slice($requestList,($stockPage-1)*$stockPageSize,$stockPageSize);
        $movementPage=max(1,(int)($_GET['movement_page']??1));$movementPageSize=30;$movementPageCount=max(1,(int)ceil(max(1,count($stockMovementRows))/$movementPageSize));if($movementPage>$movementPageCount)$movementPage=$movementPageCount;$movementPageRows=array_slice($stockMovementRows,($movementPage-1)*$movementPageSize,$movementPageSize);
    ?>
    <div class="stock-report-shell">
        <div class="stock-report-top">
            <div><h1>Stock Request & Inventory Reports <?php if($isStockReportReadOnly):?><span class="stock-readonly">MANAGER • READ ONLY</span><?php endif;?></h1><p><?php echo $isStockReportReadOnly ? 'Goldsmith Branch oversight for OGAL, OMOA, OFAR plus Stock Control replenishment and inventory adjustments.' : 'Complete Stock Control reporting for Branch requests, replenishment, reservations, incoming stock, outgoing stock, and adjustments.'; ?></p></div>
            <div class="stock-report-actions no-print"><a class="btn btn-success" href="reports.php?<?php echo h(http_build_query($stockSummaryParams)); ?>">Summary Excel (.csv)</a><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($stockDetailParamsExport)); ?>">Detailed Excel (.csv)</a><button type="button" class="btn btn-light" onclick="window.print()">Summary Report</button></div>
        </div>
        <div class="stock-report-note">Accuracy rule: Incoming = physical Stock Control receive, Outgoing = actual pouch release/deduction, Reserved = Branch demand not yet physically released. Cancelled requests stay visible in history but are never counted as outgoing stock. Different units (pcs / g / Liter) are never added together.</div>
        <form class="card stock-filter-card no-print" method="get"><input type="hidden" name="type" value="stock"><div class="stock-filter-grid">
            <div><label>Date From</label><input type="date" name="stock_from" value="<?php echo h($stockReportFrom); ?>"></div><div><label>Date To</label><input type="date" name="stock_to" value="<?php echo h($stockReportTo); ?>"></div>
            <div><label>Request Type</label><select name="stock_request_type"><option value="">All Request Types</option><?php foreach($requestTypeOptions as $v=>$l):?><option value="<?php echo h($v); ?>" <?php echo $stockRequestTypeFilter===$v?'selected':''; ?>><?php echo h($l); ?></option><?php endforeach;?></select></div>
            <div><label>Branch</label><select name="stock_branch"><option value="">All Branches</option><?php foreach(array_keys($branchOptions) as $b):?><option value="<?php echo h($b); ?>" <?php echo $stockBranchFilter===$b?'selected':''; ?>><?php echo h(function_exists('ordesk_branch_label')?ordesk_branch_label($b):$b); ?></option><?php endforeach;?></select></div>
            <div><label>Item</label><select name="stock_item"><option value="">All Items</option><?php foreach($catalog as $code=>$cfg):?><option value="<?php echo h($code); ?>" <?php echo $stockItemFilter===$code?'selected':''; ?>><?php echo h($cfg['name']); ?></option><?php endforeach;?></select></div>
            <div><label>Status</label><select name="stock_status"><option value="">All Statuses</option><?php foreach($statusOptions as $v):?><option value="<?php echo h($v); ?>" <?php echo $stockStatusFilter===$v?'selected':''; ?>><?php echo h(stockreq_status_label($v)); ?></option><?php endforeach;?></select></div>
            <div><label>Movement</label><select name="stock_movement"><option value="">All Movements</option><?php foreach($movementOptions as $v=>$l):?><option value="<?php echo h($v); ?>" <?php echo $stockMovementFilter===$v?'selected':''; ?>><?php echo h($l); ?></option><?php endforeach;?></select></div>
            <div><label>Search</label><input type="text" name="stock_search" value="<?php echo h($stockSearch); ?>" placeholder="Request no., pouch, branch, item..."></div>
        </div><div class="stock-filter-actions" style="margin-top:12px"><button class="btn btn-primary">Apply Filters</button><a class="btn btn-light" href="reports.php?type=stock">Clear</a></div></form>

        <div class="stock-kpis"><div class="stock-kpi"><small>Total Requests</small><strong><?php echo $stockSummary['requests']; ?></strong><span>Unique filtered requests</span></div><div class="stock-kpi"><small>Branch Requests</small><strong><?php echo $stockSummary['branch_requests']; ?></strong><span>Materials + Goldsmith items</span></div><div class="stock-kpi"><small>My Replenishment</small><strong><?php echo $stockSummary['replenishments']; ?></strong><span>Stock Control → Admin Office</span></div><div class="stock-kpi"><small>Incoming Movements</small><strong><?php echo $stockSummary['incoming_movements']; ?></strong><span>Physical stock added</span></div><div class="stock-kpi"><small>Outgoing Movements</small><strong><?php echo $stockSummary['outgoing_movements']; ?></strong><span>Physical stock deducted</span></div><div class="stock-kpi"><small>Reservations</small><strong><?php echo $stockSummary['reservation_movements']; ?></strong><span>Branch demand reserved</span></div><div class="stock-kpi"><small>Completed</small><strong><?php echo $stockSummary['completed']; ?></strong><span>Completed requests</span></div><div class="stock-kpi"><small>Cancelled / Declined</small><strong><?php echo $stockSummary['cancelled']; ?></strong><span>History only, no outgoing count</span></div><div class="stock-kpi"><small>Adjustments</small><strong><?php echo $stockSummary['adjustments']; ?></strong><span>System Admin / correction movements</span></div></div>

        <div class="stock-report-grid"><section class="stock-panel"><h2>Inventory Movement by Item</h2><p class="sub">Quantities stay separated by their real unit. Current On Hand / Reserved / Available are live inventory balances.</p><table class="stock-item-table"><thead><tr><th>Item</th><th>Incoming</th><th>Outgoing</th><th>Reserved Added</th><th>On Hand</th><th>Reserved Now</th><th>Available</th></tr></thead><tbody><?php foreach($stockItemStats as $st):$su=reportStockInventoryUnit($st);?><tr><td data-label="Item"><b><?php echo h($st['item_name']); ?></b><div class="stock-muted"><?php echo h($su); ?> • <?php echo (int)$st['movement_count']; ?> movements</div></td><td data-label="Incoming" class="stock-positive">+<?php echo h(reportStockNum(reportStockInventoryQty($st,$st['incoming']))); ?> <?php echo h($su); ?></td><td data-label="Outgoing" class="stock-negative">-<?php echo h(reportStockNum(reportStockInventoryQty($st,$st['outgoing']))); ?> <?php echo h($su); ?></td><td data-label="Reserved Added"><?php echo h(reportStockNum(reportStockInventoryQty($st,$st['reserved']))); ?> <?php echo h($su); ?></td><td data-label="On Hand"><b><?php echo h(reportStockNum(reportStockInventoryQty($st,$st['on_hand']??0))); ?> <?php echo h($su); ?></b></td><td data-label="Reserved Now"><?php echo h(reportStockNum(reportStockInventoryQty($st,$st['current_reserved']??0))); ?> <?php echo h($su); ?></td><td data-label="Available"><b><?php echo h(reportStockNum(reportStockInventoryQty($st,$st['available']??0))); ?> <?php echo h($su); ?></b></td></tr><?php endforeach;?></tbody></table></section>
        <section class="stock-panel"><h2>Requests by Branch</h2><p class="sub"><?php echo $isStockReportReadOnly?'Goldsmith Branch requests only.':'All originating Branch requests in the selected period.'; ?></p><?php if(count($stockBranchStats)):?><?php foreach($stockBranchStats as $b=>$count):$pct=$maxBranchCount>0?max(4,round(($count/$maxBranchCount)*100)):0;?><div class="stock-branch-row"><span><?php echo h($b); ?></span><div class="stock-branch-bar"><i style="width:<?php echo $pct; ?>%"></i></div><b><?php echo $count; ?></b></div><?php endforeach;?><?php else:?><div class="empty">No Branch requests match the filters.</div><?php endif;?><h2 style="margin-top:20px">Workflow Overview</h2><p class="sub">Request counts use unique requests, not item rows.</p><div class="stock-flow-grid"><div class="stock-flow-step"><b><?php echo $stockSummary['branch_requests']; ?></b><span>Branch Requests</span></div><div class="stock-flow-step"><b><?php echo $stockSummary['replenishments']; ?></b><span>Replenishments</span></div><div class="stock-flow-step"><b><?php echo $stockSummary['completed']; ?></b><span>Completed</span></div></div></section></div>

        <section class="stock-table-card"><div class="stock-section-head"><div><h2>Detailed Stock Request Report</h2><span>One request per row. Open View for all item quantities and complete activity history.</span></div><span><?php echo count($requestList); ?> requests</span></div><div class="stock-table-wrap"><table class="stock-detail-table"><thead><tr><th>Request / Date</th><th>Flow</th><th>Requested By</th><th>Status</th><th>Items</th><th>Pouch / Approval</th><th>Updated</th><th>Action</th></tr></thead><tbody><?php foreach($stockPageRows as $r):$items=stockreq_items($conn,(int)$r['id']);$itemNames=[];foreach($items as $it)$itemNames[]=$it['item_name'];?><tr><td data-label="Request / Date"><b><?php echo h($r['request_no']); ?></b><div class="stock-muted"><?php echo h(substr((string)$r['created_at'],0,16)); ?></div></td><td data-label="Flow"><b><?php echo h(reportStockRequestTypeLabel($r['request_type'])); ?></b><div class="stock-muted"><?php echo h($r['request_type']==='STOCK_REPLENISHMENT'?'Stock Control → Admin Office':(($r['branch']?:'-').' → Stock Control')); ?></div></td><td data-label="Requested By"><?php echo h(($r['requested_by_name']??'')?:($r['requested_by_email']??'-')); ?></td><td data-label="Status"><span class="pill <?php echo h(reportStockStatusClass($r['status'])); ?>"><?php echo h(stockreq_status_label($r['status'])); ?></span></td><td data-label="Items"><b><?php echo count($items); ?> item<?php echo count($items)==1?'':'s'; ?></b><div class="stock-muted"><?php echo h(implode(', ',array_slice($itemNames,0,3))); ?><?php echo count($itemNames)>3?' +'.(count($itemNames)-3).' more':''; ?></div></td><td data-label="Pouch / Approval"><?php echo h(($r['pouch_code']??'')?:'-'); ?><div class="stock-muted"><?php echo $r['manager_action_email']?'Approved/acted: '.h($r['manager_action_email']):'No Manager action'; ?></div></td><td data-label="Updated"><?php echo h(substr((string)$r['updated_at'],0,16)); ?></td><td data-label="Action" class="stock-action"><?php $dp=$stockBaseParams;$dp['type']='stock';$dp['stock_detail']=(int)$r['id'];?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($dp)); ?>#stock-request-detail">View</a></td></tr><?php endforeach;?><?php if(!count($stockPageRows)):?><tr><td colspan="8" class="empty">No Stock requests match the selected filters.</td></tr><?php endif;?></tbody></table></div><?php if($stockPageCount>1):?><div class="sm-table-footer"><span>Page <?php echo $stockPage; ?> / <?php echo $stockPageCount; ?></span><span><?php if($stockPage>1):$pp=$stockBaseParams;$pp['type']='stock';$pp['stock_page']=$stockPage-1;?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($pp)); ?>">Previous</a><?php endif;?> <?php if($stockPage<$stockPageCount):$np=$stockBaseParams;$np['type']='stock';$np['stock_page']=$stockPage+1;?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($np)); ?>">Next</a><?php endif;?></span></div><?php endif;?>
        <?php if($stockDetail):?><div class="stock-detail-box" id="stock-request-detail"><div class="stock-section-head"><div><h2><?php echo h($stockDetail['request_no']); ?> — Full Details</h2><span>Read-only transaction detail from the request record, item quantities, and audit timeline.</span></div><span class="pill <?php echo h(reportStockStatusClass($stockDetail['status'])); ?>"><?php echo h(stockreq_status_label($stockDetail['status'])); ?></span></div><div class="stock-detail-meta"><div><small>Request Type</small><b><?php echo h(reportStockRequestTypeLabel($stockDetail['request_type'])); ?></b></div><div><small>Branch / Source</small><b><?php echo h(($stockDetail['branch']??'')?:'Stock Control'); ?></b></div><div><small>Requested By</small><b><?php echo h(($stockDetail['requested_by_name']??'')?:($stockDetail['requested_by_email']??'-')); ?></b></div><div><small>Created</small><b><?php echo h($stockDetail['created_at']); ?></b></div><div><small>Manager</small><b><?php echo h(($stockDetail['manager_action_email']??'')?:'-'); ?></b></div><div><small>Pouch</small><b><?php echo h(($stockDetail['pouch_code']??'')?:'-'); ?></b></div><div><small>Purpose</small><b><?php echo h(($stockDetail['purpose']??'')?:'-'); ?></b></div><div><small>Completed</small><b><?php echo h(($stockDetail['completed_at']??'')?:'-'); ?></b></div></div><table class="stock-item-table" style="margin-top:12px"><thead><tr><th>Item</th><th>Requested</th><th>SC Release</th><th>Remaining</th><th>Admin Released</th><th>Received</th><th>Note / Decision</th></tr></thead><tbody><?php foreach($stockDetailItems as $it):?><tr><td data-label="Item"><b><?php echo h($it['item_name']); ?></b></td><td data-label="Requested"><?php echo h(reportStockQtyText($it,'requested_qty')); ?></td><td data-label="SC Release"><?php echo h(reportStockBranchReleaseText($it)); ?></td><td data-label="Remaining"><?php echo h(reportStockBranchRemainingText($it)); ?></td><td data-label="Admin Released"><?php echo h(reportStockQtyText($it,'released_qty')); ?></td><td data-label="Received"><?php echo h(reportStockQtyText($it,'received_qty')); ?></td><td data-label="Note / Decision"><?php echo h(($it['stock_control_note']??'')?:($it['manager_reason']??'')?:($it['manager_decision']??'')?:'-'); ?></td></tr><?php endforeach;?></tbody></table><div class="stock-timeline"><h3 style="color:#123f8c;margin:14px 0 6px">Activity Timeline</h3><?php foreach($stockDetailLogs as $lg):?><div class="stock-timeline-row"><b><?php echo h(str_replace('_',' ',$lg['action'])); ?> • <?php echo h($lg['created_at']); ?></b><span><?php echo h(($lg['actor_name']??'')?:($lg['actor_email']??'System')); ?><?php if(trim((string)($lg['details']??''))!==''):?> — <?php echo h($lg['details']); ?><?php endif;?></span></div><?php endforeach;?></div></div><?php endif;?></section>

        <section class="stock-table-card"><div class="stock-section-head"><div><h2>Inventory Movement Ledger</h2><span>Actual stock-in, stock-out, reservation, cancellation release, and adjustment transactions.</span></div><span><?php echo count($stockMovementRows); ?> movements</span></div><div class="stock-table-wrap"><table class="stock-movement-table"><thead><tr><th>Date / Movement</th><th>Item</th><th>Qty Change</th><th>Before → After</th><th>Request / Branch</th><th>Pouch</th><th>Actor</th><th>Note</th></tr></thead><tbody><?php foreach($movementPageRows as $m):$mu=reportStockInventoryUnit($m);?><tr><td data-label="Date / Movement"><b><?php echo h(reportStockMovementLabel($m['movement_type'])); ?></b><div class="stock-muted"><?php echo h(substr((string)$m['created_at'],0,16)); ?></div></td><td data-label="Item"><b><?php echo h($m['item_name']); ?></b><div class="stock-muted"><?php echo h($mu); ?></div></td><td data-label="Qty Change" class="<?php echo (float)$m['on_hand_change']<0?'stock-negative':((float)$m['on_hand_change']>0?'stock-positive':''); ?>"><?php echo h(reportStockMovementQty($m)); ?></td><td data-label="Before → After">On Hand <?php echo h(reportStockNum(reportStockInventoryQty($m,$m['on_hand_before']))); ?> → <?php echo h(reportStockNum(reportStockInventoryQty($m,$m['on_hand_after']))); ?> <?php echo h($mu); ?><div class="stock-muted">Reserved <?php echo h(reportStockNum(reportStockInventoryQty($m,$m['reserved_before']))); ?> → <?php echo h(reportStockNum(reportStockInventoryQty($m,$m['reserved_after']))); ?> <?php echo h($mu); ?></div></td><td data-label="Request / Branch"><?php echo h(($m['request_no']??'')?:'Manual Inventory'); ?><div class="stock-muted"><?php echo h(($m['branch']??'')?:'-'); ?></div></td><td data-label="Pouch"><?php echo h(($m['pouch_code']??'')?:'-'); ?></td><td data-label="Actor"><?php echo h(($m['actor_email']??'')?:'System'); ?></td><td data-label="Note"><?php echo h(($m['note']??'')?:'-'); ?></td></tr><?php endforeach;?><?php if(!count($movementPageRows)):?><tr><td colspan="8" class="empty">No inventory movements match the selected filters.</td></tr><?php endif;?></tbody></table></div><?php if($movementPageCount>1):?><div class="sm-table-footer"><span>Page <?php echo $movementPage; ?> / <?php echo $movementPageCount; ?></span><span><?php if($movementPage>1):$pp=$stockBaseParams;$pp['type']='stock';$pp['movement_page']=$movementPage-1;?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($pp)); ?>">Previous</a><?php endif;?> <?php if($movementPage<$movementPageCount):$np=$stockBaseParams;$np['type']='stock';$np['movement_page']=$movementPage+1;?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($np)); ?>">Next</a><?php endif;?></span></div><?php endif;?></section>
    </div>

    <?php elseif ($isJobsReport): ?>
    <?php if ($isCeoJobsDash): ?>
    <?php
        // V2.991 CEO Jobs Dashboard (read-only). Everything below is report-only: no writes, no links to jobs_ticketing.php.
        if (!is_array($ceoPeriod)) $ceoPeriod = ceojd_period_state($conn);
        $ceoD = ceojd_build($conn, $jobRows, $ceoPeriod, $ceoBaseWhere ?? [], $ceoBaseParams ?? [], $ceoBaseTypes ?? "");
        $ceoCtx = [
            "rows" => $jobRows,
            "export_csv" => "reports.php?" . $jobQueryString,
            "export_xlsx" => "reports.php?" . $jobXlsxQueryString,
            "branch_options" => $reportBranchOptions,
            "goldsmith_options" => $jobActualGoldsmithOptions,
            "status_groups" => $jobStockStatusGroups,
            "service_options" => $jobServiceOptions,
            "f_branch" => $job_branch_filters, "f_goldsmith" => $job_actual_goldsmith_filters, "f_status" => $job_stock_status_groups, "f_service" => $job_service_filters,
        ];
        $ceoView = strtolower(trim((string)($_GET["ceo_view"] ?? "")));
        if ($ceoView === "attention") ceojd_render_attention($ceoD, $ceoCtx);
        elseif ($ceoView === "job") ceojd_render_job($conn, $ceoCtx);
        elseif ($ceoView === "goldsmith") ceojd_render_goldsmith($ceoD, $ceoPeriod, $ceoCtx);
        elseif ($ceoView === "branch") ceojd_render_branch($ceoD, $ceoPeriod, $ceoCtx);
        else ceojd_render_dashboard($ceoD, $ceoPeriod, $ceoCtx);
    ?>
    <?php elseif ($isJobsSM && !$isJobsAdmin): ?>
    <div class="sm-jobs-dashboard">
        <div class="sm-jobs-header">
            <div>
                <h1><?php echo $isAdlReportUser ? "ADL Jobs Reports" : "Jobs Reports"; ?> <?php if ($isJobsReadOnly): ?><span class="pill blue" style="vertical-align:middle;font-size:11px;margin-left:8px;">Read Only</span><?php endif; ?></h1>
                <p><?php echo $isAdlReportUser ? "Branch reporting across OFAR, OGAL, OMEG, ORMI, OMOA (including SW Asia), and OBIC. Filters, summaries, read-only details, and exports only." : ($isStockReportViewer ? "Management reporting view only. Filters and exports are available; operational actions are disabled." : "SM / Stock Control reporting workspace and management summary."); ?></p>
            </div>
            <div class="sm-header-right no-print">
                <div class="sm-header-actions">
                    <button type="submit" form="smJobsFilterForm" class="btn btn-primary">Apply</button>
                    <a href="reports.php?type=jobs" class="btn btn-light">Clear</a>
                    <a href="reports.php?<?php echo h($jobQueryString); ?>" class="btn btn-light">Export CSV</a>
                    <a href="reports.php?<?php echo h($jobXlsxQueryString); ?>" class="btn btn-light">Excel by Service</a>
                    <button type="button" onclick="window.print()" class="btn btn-light">Summary Report</button>
                </div>
                <div class="sm-last-updated">Last updated: <?php echo h(date("M d, Y • h:i A")); ?></div>
            </div>
        </div>

        <form method="GET" class="sm-filter-card" id="smJobsFilterForm">
            <input type="hidden" name="type" value="jobs">
            <div class="sm-filter-grid">
                <div class="form-group">
                    <label>Date From</label>
                    <input type="date" name="date_from" value="<?php echo h($date_from); ?>">
                </div>
                <div class="form-group">
                    <label>Date To</label>
                    <input type="date" name="date_to" value="<?php echo h($date_to); ?>">
                </div>
                <div class="form-group">
                    <label>Branch</label>
                    <?php if ($useStockJobsMultiFilters): ?>
                        <?php $branchSummary = count($job_branch_filters) === 0 ? "All Branches" : (count($job_branch_filters) === 1 ? (function_exists("ordesk_branch_label") ? ordesk_branch_label($job_branch_filters[0]) : $job_branch_filters[0]) : count($job_branch_filters) . " Branches Selected"); ?>
                        <details class="sm-status-check" data-stock-multi-filter data-all-label="All Branches" data-plural-label="Branches Selected">
                            <summary><span class="sm-status-check-summary"><?php echo h($branchSummary); ?></span><span class="sm-status-check-chevron">▼</span></summary>
                            <div class="sm-status-check-menu">
                                <?php foreach ($reportBranchOptions as $b): ?>
                                    <label class="sm-status-check-option"><input type="checkbox" name="job_branch_multi[]" value="<?php echo h($b); ?>" <?php echo in_array($b, $job_branch_filters, true) ? "checked" : ""; ?>><span><?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($b) : $b); ?></span></label>
                                <?php endforeach; ?>
                                <div class="sm-status-check-note">Check one or more branches. Leave all unchecked for all branches.</div>
                            </div>
                        </details>
                    <?php else: ?>
                        <select name="branch_filter">
                            <option value="">All Branches</option>
                            <?php foreach ($reportBranchOptions as $b): ?>
                                <option value="<?php echo h($b); ?>" <?php echo $job_branch_filter === $b ? "selected" : ""; ?>><?php echo h($isAdlReportUser ? reportAdlGroupBranchLabel($b) : (function_exists("ordesk_branch_label") ? ordesk_branch_label($b) : $b)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Goldsmith Workspace</label>
                    <?php if ($useStockJobsMultiFilters): ?>
                        <?php $workspaceSummary = count($job_process_goldsmith_filters) === 0 ? "All Workspaces" : (count($job_process_goldsmith_filters) === 1 ? ordesk_goldsmith_workspace_label($job_process_goldsmith_filters[0]) : count($job_process_goldsmith_filters) . " Workspaces Selected"); ?>
                        <details class="sm-status-check" data-stock-multi-filter data-all-label="All Workspaces" data-plural-label="Workspaces Selected">
                            <summary><span class="sm-status-check-summary"><?php echo h($workspaceSummary); ?></span><span class="sm-status-check-chevron">▼</span></summary>
                            <div class="sm-status-check-menu">
                                <?php foreach ($jobProcessGoldsmithOptions as $processOption): ?>
                                    <label class="sm-status-check-option"><input type="checkbox" name="job_process_goldsmith_multi[]" value="<?php echo h($processOption); ?>" <?php echo in_array($processOption, $job_process_goldsmith_filters, true) ? "checked" : ""; ?>><span><?php echo h(ordesk_goldsmith_workspace_label($processOption)); ?></span></label>
                                <?php endforeach; ?>
                                <div class="sm-status-check-note">Check one or more workspaces. Leave all unchecked for all workspaces.</div>
                            </div>
                        </details>
                    <?php else: ?>
                        <select name="job_process_goldsmith">
                            <option value="">All Workspaces</option>
                            <?php foreach ($jobProcessGoldsmithOptions as $processOption): ?>
                                <option value="<?php echo h($processOption); ?>" <?php echo $job_process_goldsmith_filter === $processOption ? "selected" : ""; ?>><?php echo h(ordesk_goldsmith_workspace_label($processOption)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Actual Goldsmith</label>
                    <?php if ($useStockJobsMultiFilters): ?>
                        <?php $goldsmithSummary = count($job_actual_goldsmith_filters) === 0 ? "All Goldsmiths" : (count($job_actual_goldsmith_filters) === 1 ? $job_actual_goldsmith_filters[0] : count($job_actual_goldsmith_filters) . " Goldsmiths Selected"); ?>
                        <details class="sm-status-check" data-stock-multi-filter data-all-label="All Goldsmiths" data-plural-label="Goldsmiths Selected" <?php echo !$jobHasGoldsmithAccomplishments ? 'data-disabled="1"' : ''; ?>>
                            <summary <?php echo !$jobHasGoldsmithAccomplishments ? 'style="opacity:.55;pointer-events:none;"' : ''; ?>><span class="sm-status-check-summary"><?php echo h($goldsmithSummary); ?></span><span class="sm-status-check-chevron">▼</span></summary>
                            <div class="sm-status-check-menu">
                                <?php foreach ($jobActualGoldsmithOptions as $actualName): ?>
                                    <label class="sm-status-check-option"><input type="checkbox" name="job_actual_goldsmith_multi[]" value="<?php echo h($actualName); ?>" <?php echo in_array($actualName, $job_actual_goldsmith_filters, true) ? "checked" : ""; ?> <?php echo !$jobHasGoldsmithAccomplishments ? "disabled" : ""; ?>><span><?php echo h($actualName); ?></span></label>
                                <?php endforeach; ?>
                                <div class="sm-status-check-note">Check one or more goldsmiths. Leave all unchecked for all goldsmiths.</div>
                            </div>
                        </details>
                    <?php else: ?>
                        <select name="job_actual_goldsmith" <?php echo !$jobHasGoldsmithAccomplishments ? "disabled" : ""; ?>>
                            <option value="">All Goldsmiths</option>
                            <?php foreach ($jobActualGoldsmithOptions as $actualName): ?>
                                <option value="<?php echo h($actualName); ?>" <?php echo strcasecmp($job_actual_goldsmith_filter, $actualName) === 0 ? "selected" : ""; ?>><?php echo h($actualName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Job Status</label>
                    <?php if ($useStockCompactJobStatusFilter): ?>
                        <?php
                        $stockStatusSummary = "All Status";
                        if (count($job_stock_status_groups) === 1) {
                            $stockStatusSummary = $jobStockStatusGroups[$job_stock_status_groups[0]]["label"] ?? "1 Status Selected";
                        } elseif (count($job_stock_status_groups) > 1) {
                            $stockStatusSummary = count($job_stock_status_groups) . " Statuses Selected";
                        }
                        ?>
                        <details class="sm-status-check" data-stock-multi-filter data-all-label="All Status" data-plural-label="Statuses Selected">
                            <summary><span class="sm-status-check-summary"><?php echo h($stockStatusSummary); ?></span><span class="sm-status-check-chevron">▼</span></summary>
                            <div class="sm-status-check-menu">
                                <?php foreach ($jobStockStatusGroups as $groupKey => $groupInfo): ?>
                                    <label class="sm-status-check-option">
                                        <input type="checkbox" name="job_status_group[]" value="<?php echo h($groupKey); ?>" <?php echo in_array($groupKey, $job_stock_status_groups, true) ? "checked" : ""; ?>>
                                        <span><?php echo h($groupInfo["label"] ?? $groupKey); ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <div class="sm-status-check-note">Check one or more statuses, then click Apply. Leave all unchecked to show all jobs.</div>
                            </div>
                        </details>
                    <?php else: ?>
                        <select name="status_filter">
                            <option value="">All Status</option>
                            <optgroup label="Current Workflow">
                                <?php foreach ($jobOperationalStatuses as $s): ?>
                                    <option value="<?php echo h($s); ?>" <?php echo $job_status_filter === $s ? "selected" : ""; ?>><?php echo h(reportJobsDisplayStatus($s)); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <?php if (count($jobHistoricalStatuses) > 0): ?>
                                <optgroup label="Historical / Legacy">
                                    <?php foreach ($jobHistoricalStatuses as $s): ?>
                                        <option value="<?php echo h($s); ?>" <?php echo $job_status_filter === $s ? "selected" : ""; ?>><?php echo h(reportJobsDisplayStatus($s)); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Service</label>
                    <?php if ($useStockJobsMultiFilters): ?>
                        <?php $serviceSummary = count($job_service_filters) === 0 ? "All Services" : (count($job_service_filters) === 1 ? $job_service_filters[0] : count($job_service_filters) . " Services Selected"); ?>
                        <details class="sm-status-check" data-stock-multi-filter data-all-label="All Services" data-plural-label="Services Selected">
                            <summary><span class="sm-status-check-summary"><?php echo h($serviceSummary); ?></span><span class="sm-status-check-chevron">▼</span></summary>
                            <div class="sm-status-check-menu">
                                <?php foreach ($jobServiceOptions as $service): ?>
                                    <label class="sm-status-check-option"><input type="checkbox" name="job_service_multi[]" value="<?php echo h($service); ?>" <?php echo in_array($service, $job_service_filters, true) ? "checked" : ""; ?>><span><?php echo h($service); ?></span></label>
                                <?php endforeach; ?>
                                <div class="sm-status-check-note">Check one or more services. Leave all unchecked for all services.</div>
                            </div>
                        </details>
                    <?php else: ?>
                        <select name="job_service">
                            <option value="">All Services</option>
                            <?php foreach ($jobServiceOptions as $service): ?>
                                <option value="<?php echo h($service); ?>" <?php echo $job_service_filter === $service ? "selected" : ""; ?>><?php echo h($service); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
            </div>

            <details class="sm-advanced-filters" <?php echo ($job_search !== "" || $job_item_category_filter !== "" || $job_payment_filter !== "") ? "open" : ""; ?>>
                <summary>More filters: Search, Item Category, and Payment</summary>
                <div class="sm-advanced-grid">
                    <div class="form-group">
                        <label>Search</label>
                        <input type="text" name="search" placeholder="Job no., customer, LWF, Alliance..." value="<?php echo h($job_search); ?>">
                    </div>
                    <div class="form-group">
                        <label>Item Category</label>
                        <select name="job_item_category">
                            <option value="">All Categories</option>
                            <?php foreach ($jobItemCategories as $category): ?>
                                <option value="<?php echo h($category); ?>" <?php echo $job_item_category_filter === $category ? "selected" : ""; ?>><?php echo h($category); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Payment Status</label>
                        <select name="job_payment_status">
                            <option value="">All Payment Types</option>
                            <option value="PARTIAL PAYMENT" <?php echo $job_payment_filter === "PARTIAL PAYMENT" ? "selected" : ""; ?>>Partial Payment</option>
                            <option value="FULLY PAID" <?php echo $job_payment_filter === "FULLY PAID" ? "selected" : ""; ?>>Fully Paid</option>
                            <option value="NO CHARGE" <?php echo $job_payment_filter === "NO CHARGE" ? "selected" : ""; ?>>No Charge</option>
                        </select>
                    </div>
                </div>
            </details>
        </form>

        <div class="sm-kpi-grid sm-job-kpi-grid">
            <div class="sm-kpi-card tone-total">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("total"); ?></div>
                <div><div class="sm-kpi-label">Total Jobs</div><div class="sm-kpi-value"><?php echo intval($jobFilteredTotal); ?></div><div class="sm-kpi-note">100% of filtered jobs</div></div>
            </div>
            <div class="sm-kpi-card tone-pending">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("pending"); ?></div>
                <div><div class="sm-kpi-label">Pending Goldsmith</div><div class="sm-kpi-value"><?php echo intval($jobPendingGoldsmithTotal); ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($jobPendingGoldsmithTotal, $jobFilteredTotal); ?>% of filtered jobs</div></div>
            </div>
            <div class="sm-kpi-card tone-progress">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("progress"); ?></div>
                <div><div class="sm-kpi-label">In Progress</div><div class="sm-kpi-value"><?php echo intval($jobInProgressTotal); ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($jobInProgressTotal, $jobFilteredTotal); ?>% of filtered jobs</div></div>
            </div>
            <div class="sm-kpi-card tone-billing">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("billing"); ?></div>
                <div><div class="sm-kpi-label">For Billing</div><div class="sm-kpi-value"><?php echo intval($jobBillingCheckTotal); ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($jobBillingCheckTotal, $jobFilteredTotal); ?>% of filtered jobs</div></div>
            </div>
            <div class="sm-kpi-card tone-release">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("release"); ?></div>
                <div><div class="sm-kpi-label">Ready for Release</div><div class="sm-kpi-value"><?php echo intval($jobReadyReleaseTotal); ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($jobReadyReleaseTotal, $jobFilteredTotal); ?>% of filtered jobs</div></div>
            </div>
            <div class="sm-kpi-card tone-completed">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("completed"); ?></div>
                <div><div class="sm-kpi-label">Completed</div><div class="sm-kpi-value"><?php echo intval($jobCompletedTotal); ?></div><div class="sm-kpi-note"><?php echo reportJobsPercent($jobCompletedTotal, $jobFilteredTotal); ?>% of filtered jobs · incl. <?php echo intval($jobReadyReleaseTotal); ?> ready for release</div></div>
            </div>
            <div class="sm-kpi-card tone-release">
                <div class="sm-kpi-icon"><?php echo reportSmIcon("report"); ?></div>
                <div><div class="sm-kpi-label">No Charge</div><div class="sm-kpi-value"><?php echo intval($jobNoChargeTotal); ?></div><div class="sm-kpi-note">Reference value: ₱<?php echo number_format($jobNoChargeReferenceValue, 2); ?></div></div>
            </div>
        </div>

        <div class="sm-dashboard-grid">
            <section class="sm-panel">
                <div class="sm-panel-head">
                    <div><h2>Workflow Overview</h2><p>Operational stages only. Ready for Release also counts as Completed because Goldsmith work is finished. Legacy and cancelled states stay outside the main workflow.</p></div>
                    <span class="pill blue"><?php echo intval(array_sum($jobSmWorkflowCounts) - $jobReadyReleaseTotal); ?> operational</span>
                </div>
                <div class="sm-workflow">
                    <?php $stageIndex = 0; $stageClasses = ["pending","progress","billing","release","completed"]; $stageIcons = ["pending","progress","billing","release","completed"]; foreach ($jobSmWorkflowCounts as $workflowLabel => $workflowCount): ?>
                        <div class="sm-stage <?php echo h($stageClasses[$stageIndex] ?? ""); ?>">
                            <div class="sm-stage-icon"><?php echo reportSmIcon($stageIcons[$stageIndex] ?? "report"); ?></div>
                            <div class="sm-stage-label"><?php echo h($workflowLabel); ?></div>
                            <div class="sm-stage-value"><?php echo intval($workflowCount); ?></div>
                        </div>
                    <?php $stageIndex++; endforeach; ?>
                </div>
            </section>

            <section class="sm-panel">
                <div class="sm-panel-head"><div><h2>Job Aging &amp; Overdue</h2><p>Age of active jobs from ticket creation. Overdue follows Date Needed.</p></div><span class="pill blue"><?php echo intval($jobActiveAgingTotal); ?> active</span></div>
                <div class="sm-aging-grid">
                    <?php $agingIndex = 0; foreach ($jobAgingCounts as $agingLabel => $agingCount): $agingIndex++; ?>
                        <div class="sm-aging-card <?php echo $agingIndex === 3 ? "attention" : ($agingIndex === 4 ? "danger" : ""); ?>">
                            <div class="sm-aging-label"><?php echo h(str_replace("Days", "days", $agingLabel)); ?></div>
                            <div class="sm-aging-value"><?php echo intval($agingCount); ?></div>
                            <div class="sm-aging-share"><?php echo reportJobsPercent($agingCount, $jobActiveAgingTotal); ?>%</div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="sm-aging-overdue">
                    <div><strong>Overdue Jobs</strong><br><b><?php echo intval($jobOverdueTotal); ?></b></div>
                    <div class="sm-aging-overdue-note"><?php echo $jobOverdueTotal > 0 ? "Priority attention needed" : "No overdue jobs"; ?><br><?php echo reportJobsPercent($jobOverdueTotal, max(1, $jobActiveAgingTotal)); ?>% of active jobs</div>
                </div>
            </section>
        </div>

        <div class="sm-three-grid">
            <section class="sm-panel">
                <div class="sm-panel-head"><div><h2>Goldsmith Workspace</h2><p>Work distribution across assigned workspaces.</p></div></div>
                <div class="sm-breakdown-list sm-breakdown-table">
                <div class="sm-bd-head" aria-hidden="true"><span>Workspace</span><span></span><span>Jobs</span><span>Share</span><span>Completed</span></div>
                    <?php if (count($jobWorkspaceCounts) > 0): ?>
                        <?php $workspaceShown = 0; foreach ($jobWorkspaceCounts as $workspace => $count): $workspaceShown++; if ($workspaceShown > 5) break; $pct = floatval(reportJobsPercent($count, $jobFilteredTotal)); ?>
                            <div class="sm-breakdown-row"><div class="sm-breakdown-name" title="<?php echo h(ordesk_goldsmith_workspace_label($workspace)); ?>"><?php echo h(ordesk_goldsmith_workspace_label($workspace)); ?></div><div class="sm-breakdown-track"><span style="width:<?php echo min(100, max(2, $pct)); ?>%"></span></div><div class="sm-bd-jobs"><?php echo intval($count); ?></div><div class="sm-bd-pct"><?php echo number_format($pct,1); ?>%</div><div class="sm-bd-done" title="Completed (includes Ready for Release)"><?php echo intval($jobWorkspaceDoneCounts[$workspace] ?? 0); ?></div></div>
                        <?php endforeach; ?>
                    <?php else: ?><div class="empty">No workspace data for the selected filters.</div><?php endif; ?>
                </div>
            </section>

            <section class="sm-panel">
                <div class="sm-panel-head"><div><h2>Actual Goldsmith</h2><p>Actual processor recorded in Goldsmith Processing.</p></div></div>
                <div class="sm-breakdown-list sm-breakdown-table">
                <div class="sm-bd-head" aria-hidden="true"><span>Goldsmith</span><span></span><span>Jobs</span><span>Share</span><span>Completed</span></div>
                    <?php if (count($jobActualGoldsmithCounts) > 0): ?>
                        <?php $actualTotal = array_sum($jobActualGoldsmithCounts); $actualShown = 0; foreach ($jobActualGoldsmithCounts as $actualName => $count): $actualShown++; if ($actualShown > 5) break; $pct = floatval(reportJobsPercent($count, $actualTotal)); ?>
                            <div class="sm-breakdown-row"><div class="sm-breakdown-name" title="<?php echo h($actualName); ?>"><?php echo h($actualName); ?></div><div class="sm-breakdown-track"><span style="width:<?php echo min(100, max(2, $pct)); ?>%"></span></div><div class="sm-bd-jobs"><?php echo intval($count); ?></div><div class="sm-bd-pct"><?php echo number_format($pct,1); ?>%</div><div class="sm-bd-done" title="Completed (includes Ready for Release)"><?php echo intval($jobActualDoneCounts[$actualName] ?? 0); ?></div></div>
                        <?php endforeach; ?>
                    <?php else: ?><div class="empty">No actual Goldsmith assignment recorded for these jobs.</div><?php endif; ?>
                </div>
            </section>

            <section class="sm-panel">
                <div class="sm-panel-head"><div><h2>Top Services</h2><p>Most requested services within the selected filters.</p></div></div>
                <div class="sm-breakdown-list">
                    <?php if (count($jobServiceCounts) > 0): ?>
                        <?php $serviceMax = max(1, intval(reset($jobServiceCounts))); $serviceShown = 0; foreach ($jobServiceCounts as $service => $qty): $serviceShown++; if ($serviceShown > 5) break; $pct = ($qty / $serviceMax) * 100; ?>
                            <div class="sm-breakdown-row"><div class="sm-breakdown-name"><?php echo h($service); ?></div><div class="sm-breakdown-track"><span style="width:<?php echo min(100, max(2, $pct)); ?>%"></span></div><div class="sm-breakdown-value"><?php echo intval($qty); ?></div></div>
                        <?php endforeach; ?>
                    <?php else: ?><div class="empty">No service activity for the selected filters.</div><?php endif; ?>
                </div>
            </section>
        </div>

        <div class="sm-dashboard-grid">
            <section class="sm-panel">
                <div class="sm-panel-head"><div><h2>Jobs by Branch</h2><p>Job request volume by originating branch. Top branches are shown for a clean comparison.</p></div></div>
                <?php if (count($jobBranchChartCounts) > 0): ?>
                    <?php $branchChartMax = max(1, max(array_values($jobBranchChartCounts))); ?>
                    <div class="sm-branch-chart" role="img" aria-label="Jobs by Branch bar graph">
                        <?php foreach ($jobBranchChartCounts as $branchCode => $count): $heightPct = max(3, ($count / $branchChartMax) * 100); $branchLabel = $branchCode === "__OTHERS__" ? "Others" : ($isAdlReportUser ? reportAdlGroupBranchLabel($branchCode) : (function_exists("ordesk_branch_label") ? ordesk_branch_label($branchCode) : $branchCode)); ?>
                            <div class="sm-branch-item" title="<?php echo h($branchLabel . ': ' . intval($count) . ' jobs'); ?>">
                                <div class="sm-branch-plot"><div class="sm-branch-count"><?php echo intval($count); ?></div><div class="sm-branch-bar" style="height:<?php echo min(100, $heightPct); ?>%"></div></div>
                                <div class="sm-branch-label"><?php echo h($branchLabel); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><div class="empty">No branch activity for the selected filters.</div><?php endif; ?>
            </section>

            <section class="sm-panel">
                <div class="sm-panel-head"><div><h2>Overdue Jobs Attention</h2><p>Active tickets already past their Date Needed.</p></div><span class="pill <?php echo $jobOverdueTotal > 0 ? "red" : "green"; ?>"><?php echo intval($jobOverdueTotal); ?> overdue</span></div>
                <table class="sm-overdue-table">
                    <thead><tr><th>Job</th><th>Branch</th><th>Service</th><th>Days</th><th>Severity</th></tr></thead>
                    <tbody>
                        <?php if (count($jobOverdueRows) > 0): ?>
                            <?php foreach (array_slice($jobOverdueRows, 0, 5) as $overdue): $daysOverdue = intval($overdue["_days_overdue"] ?? 0); $severityClass = $daysOverdue >= 8 ? "critical" : ($daysOverdue >= 4 ? "attention" : "mild"); $severityLabel = $daysOverdue >= 8 ? "Critical" : ($daysOverdue >= 4 ? "Attention" : "Mild"); ?>
                                <tr>
                                    <td><?php if ($isJobsReadOnly): ?><span class="code"><?php echo h($overdue["job_no"] ?? "-"); ?></span><?php else: ?><a class="code" href="jobs_ticketing.php?view=<?php echo intval($overdue["id"] ?? 0); ?>"><?php echo h($overdue["job_no"] ?? "-"); ?></a><?php endif; ?></td>
                                    <td><?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($overdue["request_branch"] ?? "-") : ($overdue["request_branch"] ?? "-")); ?></td>
                                    <td><?php echo h($overdue["_first_service"] ?? "-"); ?></td>
                                    <td class="sm-overdue-days"><?php echo $daysOverdue; ?></td>
                                    <td><span class="sm-severity <?php echo h($severityClass); ?>"><?php echo h($severityLabel); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?><tr><td colspan="5" class="empty">No overdue active jobs for the selected filters.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </section>
        </div>

        <div class="sm-management-report-grid">
            <section class="sm-panel">
                <div class="sm-panel-head"><div><h2>Management Summary</h2><p>Quick management indicators from the selected report.</p></div></div>
                <div class="sm-management-grid">
                    <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("branch"); ?></div><div><div class="sm-insight-label">Highest Volume Branch</div><div class="sm-insight-value"><?php echo h($jobHighestBranchLabel); ?></div><div class="sm-insight-note"><?php echo intval($jobHighestBranchCount); ?> jobs (<?php echo reportJobsPercent($jobHighestBranchCount, $jobFilteredTotal); ?>%)</div></div></div>
                    <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("workspace"); ?></div><div><div class="sm-insight-label">Busiest Workspace</div><div class="sm-insight-value"><?php echo h($jobBusiestWorkspaceLabel); ?></div><div class="sm-insight-note"><?php echo intval($jobBusiestWorkspaceCount); ?> jobs (<?php echo reportJobsPercent($jobBusiestWorkspaceCount, $jobFilteredTotal); ?>%)</div></div></div>
                    <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("completed"); ?></div><div><div class="sm-insight-label">Completed This Month</div><div class="sm-insight-value"><?php echo intval($jobCompletedThisMonth); ?></div><div class="sm-insight-note">Current calendar month</div></div></div>
                    <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("clock"); ?></div><div><div class="sm-insight-label">Avg. Processing Time</div><div class="sm-insight-value"><?php echo $jobAverageProcessingDays !== null ? h(number_format($jobAverageProcessingDays, 1) . " days") : "—"; ?></div><div class="sm-insight-note">Creation to Goldsmith completion</div></div></div>
                </div>
            </section>

            <div class="sm-summary-callout">
                <div class="sm-summary-icon"><?php echo reportSmIcon("report"); ?></div>
                <div>
                    <h3>Report Summary</h3>
                    <p><b><?php echo intval($jobFilteredTotal); ?></b> jobs match the selected filters. <b><?php echo intval($jobPendingGoldsmithTotal + $jobInProgressTotal); ?></b> need Goldsmith attention, <b><?php echo intval($jobBillingCheckTotal); ?></b> are for Billing, <b><?php echo intval($jobReadyReleaseTotal); ?></b> are ready for release, and <b><?php echo intval($jobOverdueTotal); ?></b> active job<?php echo intval($jobOverdueTotal) === 1 ? " is" : "s are"; ?> overdue.</p>
                </div>
            </div>
        </div>

        <section class="sm-details-card">
            <div class="sm-details-head">
                <div><h2>Detailed Jobs Report</h2><div class="sm-inline-note">Compact operational view. Open a job for complete transaction details.</div></div>
                <span class="pill blue"><?php echo intval($jobFilteredTotal); ?> job<?php echo intval($jobFilteredTotal) === 1 ? "" : "s"; ?></span>
            </div>
            <?php
                $jobPage = max(1, intval($_GET["job_page"] ?? 1));
                $jobPageSize = 25;
                $jobPageCount = max(1, intval(ceil(max(1, $jobFilteredTotal) / $jobPageSize)));
                if ($jobPage > $jobPageCount) $jobPage = $jobPageCount;
                $jobPageRows = array_slice($jobRows, ($jobPage - 1) * $jobPageSize, $jobPageSize);
                $jobPageBase = $_GET;
                unset($jobPageBase["job_page"], $jobPageBase["export"], $jobPageBase["job_detail"]);
            ?>
            <table class="sm-compact-table">
                <thead><tr><th>Job Code</th><th>Date</th><?php if ($isAdlReportUser): ?><th>Branch</th><?php endif; ?><th>Status</th><th>Workspace</th><th>Customer</th><th>Service</th><th>Qty</th><th>Action</th></tr></thead>
                <tbody>
                    <?php if (count($jobPageRows) > 0): ?>
                        <?php foreach ($jobPageRows as $jobRow): $compactServices = reportParseJobServices($jobRow["items_description"] ?? "", $jobRow["job_services_breakdown"] ?? ""); $compactServiceNames = array_keys($compactServices); $compactService = count($compactServiceNames) > 0 ? $compactServiceNames[0] : (trim((string)($jobRow["items_description"] ?? "")) ?: "-"); if (count($compactServiceNames) > 1) $compactService .= " +" . (count($compactServiceNames) - 1) . " more"; ?>
                            <tr>
                                <td><span class="code"><?php echo h($jobRow["job_no"] ?? "-"); ?></span></td>
                                <td><?php echo h(substr((string)($jobRow["created_at"] ?? "-"), 0, 10)); ?></td>
                                <?php if ($isAdlReportUser): ?><td><?php echo h(reportAdlGroupBranchLabel($jobRow["request_branch"] ?? "")); ?><?php if (reportAdlGroupBranch($jobRow["request_branch"] ?? "") !== strtoupper(trim((string)($jobRow["request_branch"] ?? "")))): ?><br><small>Origin: <?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($jobRow["request_branch"] ?? "") : ($jobRow["request_branch"] ?? "")); ?></small><?php endif; ?></td><?php endif; ?>
                                <td><span class="pill <?php echo h(reportJobsStatusClass($jobRow["status"] ?? "")); ?>"><?php echo h(reportJobsDisplayStatus($jobRow["status"] ?? "")); ?></span></td>
                                <td><?php echo h($jobRow["process_goldsmith"] ? ordesk_goldsmith_workspace_label($jobRow["process_goldsmith"]) : "-"); ?></td>
                                <td><?php echo h(($jobRow["customer_name"] ?? "") ?: "-"); ?></td>
                                <td><?php echo h($compactService); ?></td>
                                <td><?php echo intval($jobRow["item_quantity"] ?? 0); ?></td>
                                <td><?php if ($isAdlReportUser): $detailParams = array_merge($jobPageBase, ["job_page" => $jobPage, "job_detail" => intval($jobRow["id"] ?? 0)]); ?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($detailParams)); ?>#adl-report-detail">View</a><?php elseif ($isStockReportViewer): ?><span class="pill blue">Report Only</span><?php else: ?><a class="btn btn-light" href="jobs_ticketing.php?view=<?php echo intval($jobRow["id"] ?? 0); ?>">View</a><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?><tr><td colspan="<?php echo $isAdlReportUser ? 9 : 8; ?>" class="empty">No jobs found for the selected filters.</td></tr><?php endif; ?>
                </tbody>
            </table>
            <div class="sm-table-footer adl-page-footer"><span>Showing <?php echo count($jobPageRows); ?> of <?php echo intval($jobFilteredTotal); ?> filtered jobs.</span><?php if ($jobPageCount > 1): ?><span class="adl-pagination"><?php if ($jobPage > 1): $prevParams = array_merge($jobPageBase, ["job_page" => $jobPage - 1]); ?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($prevParams)); ?>">Previous</a><?php endif; ?><span>Page <?php echo $jobPage; ?> / <?php echo $jobPageCount; ?></span><?php if ($jobPage < $jobPageCount): $nextParams = array_merge($jobPageBase, ["job_page" => $jobPage + 1]); ?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($nextParams)); ?>">Next</a><?php endif; ?></span><?php endif; ?></div>
            <?php if ($isAdlReportUser && intval($_GET["job_detail"] ?? 0) > 0): $adlDetail = null; foreach ($jobRows as $candidate) { if (intval($candidate["id"] ?? 0) === intval($_GET["job_detail"])) { $adlDetail = $candidate; break; } } ?>
                <?php if ($adlDetail): $adlDetailServices = array_keys(reportParseJobServices($adlDetail["items_description"] ?? "", $adlDetail["job_services_breakdown"] ?? "")); ?>
                <div class="adl-readonly-detail" id="adl-report-detail">
                    <div class="adl-detail-head"><div><h3>Job Report Details</h3><p>Read-only report record. Operational actions remain unavailable to ADL.</p></div><span class="pill blue">Report Only</span></div>
                    <div class="adl-detail-grid">
                        <div><small>Job No.</small><b><?php echo h($adlDetail["job_no"] ?? "-"); ?></b></div><div><small>Report Branch</small><b><?php echo h(reportAdlGroupBranchLabel($adlDetail["request_branch"] ?? "")); ?></b></div><div><small>Original Branch</small><b><?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($adlDetail["request_branch"] ?? "") : ($adlDetail["request_branch"] ?? "-")); ?></b></div><div><small>Status</small><b><?php echo h(reportJobsDisplayStatus($adlDetail["status"] ?? "")); ?></b></div>
                        <div><small>Customer</small><b><?php echo h(($adlDetail["customer_name"] ?? "") ?: "-"); ?></b></div><div><small>Contact</small><b><?php echo h(($adlDetail["contact_no"] ?? "") ?: "-"); ?></b></div><div><small>Goldsmith Workspace</small><b><?php echo h($adlDetail["process_goldsmith"] ? ordesk_goldsmith_workspace_label($adlDetail["process_goldsmith"]) : "-"); ?></b></div><div><small>Actual Goldsmith</small><b><?php echo h(($adlDetail["report_actual_goldsmith"] ?? "") ?: "-"); ?></b></div>
                        <div><small>Services</small><b><?php echo h(count($adlDetailServices) ? implode(", ", $adlDetailServices) : (($adlDetail["items_description"] ?? "") ?: "-")); ?></b></div><div><small>Payment</small><b><?php echo h(($adlDetail["payment_status"] ?? "") ?: "-"); ?></b></div><div><small>Date Needed</small><b><?php echo h(($adlDetail["due_date"] ?? "") ?: "-"); ?></b></div><div><small>Created</small><b><?php echo h(($adlDetail["created_at"] ?? "") ?: "-"); ?></b></div>
                    </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>

    <?php else: ?>
    <div class="page-header">
        <div>
            <h1>Jobs Reports</h1>
            <p>
                View job tickets, service counts, branch/job status, and role-based report summaries.
                <?php if ($isJobsBranch): ?>
                    Branch view only: <?php echo h($branch); ?>.
                <?php elseif ($isJobsBilling && !$isJobsAdmin): ?>
                    Billing view only: billing-related job records.
                <?php elseif ($isJobsSM): ?>
                    SM / Jobs Dept workflow view.
                <?php endif; ?>
            </p>
        </div>

        <div>
            <a href="reports.php?<?php echo h($jobQueryString); ?>" class="btn btn-success">Export Jobs CSV</a>
            <a href="reports.php?<?php echo h($jobXlsxQueryString); ?>" class="btn btn-primary">Excel by Service</a>
            <button type="button" onclick="window.print()" class="btn btn-light">Print</button>
        </div>
    </div>

    <div class="summary-grid">
        <div class="summary-card"><h3>Total Jobs</h3><p><?php echo intval($jobFilteredTotal); ?></p></div>
        <div class="summary-card"><h3>Total Item Qty</h3><p><?php echo intval($jobTotalQty); ?></p></div>

        <?php if ($isJobsBilling && !$isJobsAdmin): ?>
            <div class="summary-card"><h3>For Billing</h3><p><?php echo intval($jobForBillingTotal); ?></p></div>
            <div class="summary-card"><h3>Billing Done</h3><p><?php echo intval($jobBillingDoneTotal); ?></p></div>
            <div class="summary-card"><h3>For Branch Release</h3><p><?php echo intval($jobForBranchReleaseTotal); ?></p></div>
        <?php elseif ($isJobsSM && !$isJobsAdmin): ?>
            <div class="summary-card"><h3>Goldsmith Process</h3><p><?php echo intval($jobSmProcessTotal); ?></p></div>
            <div class="summary-card"><h3>Forwarded to Billing</h3><p><?php echo intval($jobForBillingTotal); ?></p></div>
        <?php elseif ($isJobsAdmin): ?>
            <div class="summary-card"><h3>Goldsmith Process</h3><p><?php echo intval($jobSmProcessTotal); ?></p></div>
            <div class="summary-card"><h3>For Billing</h3><p><?php echo intval($jobForBillingTotal); ?></p></div>
            <div class="summary-card"><h3>For Branch Release</h3><p><?php echo intval($jobForBranchReleaseTotal); ?></p></div>
        <?php else: ?>
            <div class="summary-card"><h3>Goldsmith Process</h3><p><?php echo intval($jobSmProcessTotal); ?></p></div>
            <div class="summary-card"><h3>For Branch Release</h3><p><?php echo intval($jobForBranchReleaseTotal); ?></p></div>
        <?php endif; ?>

        <?php if (!($isJobsBranch && !$isJobsAdmin)): ?>
            <div class="summary-card"><h3>Completed</h3><p><?php echo intval($jobCompletedTotal); ?></p></div>
        <?php endif; ?>
    </div>

    <div class="card filter-card">
        <h2>Search & Filter Jobs Report</h2>

        <form method="GET" class="filter-row">
            <input type="hidden" name="type" value="jobs">

            <div class="form-group">
                <label>Search</label>
                <input type="text" name="search" placeholder="Job no., customer, LWF, Alliance..." value="<?php echo h($job_search); ?>">
            </div>

            <div class="form-group">
                <label>Status</label>
                <select name="status_filter">
                    <option value="">All Status</option>
                    <?php foreach ($jobStatuses as $s): ?>
                        <option value="<?php echo h($s); ?>" <?php echo $job_status_filter === $s ? "selected" : ""; ?>>
                            <?php echo h(reportJobsDisplayStatus($s)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if (!$isJobsBranch): ?>
            <div class="form-group">
                <label>Branch</label>
                <select name="branch_filter">
                    <option value="">All Branches</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?php echo h($b); ?>" <?php echo $job_branch_filter === $b ? "selected" : ""; ?>>
                            <?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($b) : $b); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label>Item Category</label>
                <select name="job_item_category">
                    <option value="">All Categories</option>
                    <?php foreach ($jobItemCategories as $category): ?>
                        <option value="<?php echo h($category); ?>" <?php echo $job_item_category_filter === $category ? "selected" : ""; ?>>
                            <?php echo h($category); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>Job Service</label>
                <select name="job_service">
                    <option value="">All Services</option>
                    <?php foreach ($jobServiceOptions as $service): ?>
                        <option value="<?php echo h($service); ?>" <?php echo $job_service_filter === $service ? "selected" : ""; ?>>
                            <?php echo h($service); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Payment Status</label>
                <select name="job_payment_status">
                    <option value="">All Payment Types</option>
                    <option value="PARTIAL PAYMENT" <?php echo $job_payment_filter === "PARTIAL PAYMENT" ? "selected" : ""; ?>>Partial Payment</option>
                    <option value="FULLY PAID" <?php echo $job_payment_filter === "FULLY PAID" ? "selected" : ""; ?>>Fully Paid</option>
                    <option value="NO CHARGE" <?php echo $job_payment_filter === "NO CHARGE" ? "selected" : ""; ?>>No Charge</option>
                </select>
            </div>

            <?php if ($isJobsSM || $isJobsAdmin): ?>
            <div class="form-group">
                <label>Process Goldsmith</label>
                <select name="job_process_goldsmith">
                    <option value="">All Process</option>
                    <?php foreach ($jobProcessGoldsmithOptions as $processOption): ?>
                        <option value="<?php echo h($processOption); ?>" <?php echo $job_process_goldsmith_filter === $processOption ? "selected" : ""; ?>>
                            <?php echo h(ordesk_goldsmith_workspace_label($processOption)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label>Date From</label>
                <input type="date" name="date_from" value="<?php echo h($date_from); ?>">
            </div>

            <div class="form-group">
                <label>Date To</label>
                <input type="date" name="date_to" value="<?php echo h($date_to); ?>">
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="reports.php?type=jobs" class="btn btn-light">Clear</a>
                <a href="reports.php?<?php echo h($jobQueryString); ?>" class="btn btn-success">CSV</a>
                <a href="reports.php?<?php echo h($jobXlsxQueryString); ?>" class="btn btn-primary">Excel by Service</a>
            </div>
        </form>
    </div>

    <div class="card chart-section">
        <h2>Jobs Status Breakdown</h2>
        <div class="chart-card">
            <div class="bar-chart" id="barChart"></div>
        </div>
    </div>

    <div class="card">
        <h2>Job Services Breakdown</h2>
        <div class="jobs-service-grid">
            <?php if (count($jobServiceCounts) > 0): ?>
                <?php $serviceLimit = 0; foreach ($jobServiceCounts as $service => $qty): $serviceLimit++; if ($serviceLimit > 10) break; ?>
                    <div class="service-card">
                        <h3><?php echo h($service); ?></h3>
                        <p><?php echo intval($qty); ?></p>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="service-card"><h3>No Services Yet</h3><p>0</p></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <h2>Jobs Report List</h2>

        <?php if ($isManagerOversight): ?>
        <div class="report-table-wrap manager-report-wrap">
        <table class="report-table manager-jobs-report-table">
            <thead><tr><th>Job</th><th>Status</th><th>Branch</th><th>Customer</th><th>Item</th><th>Service</th><th>Goldsmith</th><th>Updated</th><th>Action</th></tr></thead>
            <tbody>
            <?php if (count($jobServiceRows) > 0): ?>
                <?php foreach ($jobServiceRows as $jobRow): ?>
                    <tr>
                        <td data-label="Job"><span class="code"><?php echo h($jobRow["job_no"] ?? "-"); ?></span><small><?php echo h(substr((string)($jobRow["created_at"] ?? ""),0,10)); ?></small></td>
                        <td data-label="Status"><span class="pill <?php echo h(reportJobsStatusClass($jobRow["status"] ?? "")); ?>"><?php echo h(reportJobsDisplayStatus($jobRow["status"] ?? "")); ?></span></td>
                        <td data-label="Branch"><?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($jobRow["request_branch"] ?? "-") : ($jobRow["request_branch"] ?? "-")); ?></td>
                        <td data-label="Customer"><b><?php echo h($jobRow["customer_name"] ?: "-"); ?></b><small><?php echo h($jobRow["contact_no"] ?: ""); ?></small></td>
                        <td data-label="Item"><b><?php echo h(($jobRow["_item_category"] ?? $jobRow["item_category"] ?? "") ?: "-"); ?></b><small>Line <?php echo h($jobRow["_service_line_no"] ?: "-"); ?></small></td>
                        <td data-label="Service"><b><?php echo h($jobRow["_service_name"] ?: "-"); ?></b></td>
                        <td data-label="Goldsmith"><b><?php echo h($jobRow["process_goldsmith"] ? ordesk_goldsmith_workspace_label($jobRow["process_goldsmith"]) : "-"); ?></b><?php if (!empty($jobRow["report_actual_goldsmith"])): ?><small><?php echo h($jobRow["report_actual_goldsmith"]); ?></small><?php endif; ?></td>
                        <td data-label="Updated"><?php echo h(substr((string)($jobRow["updated_at"] ?? "-"),0,10)); ?></td>
                        <td data-label="Action" class="action-cell"><a class="btn btn-light" href="jobs_ticketing.php?view=<?php echo intval($jobRow["id"]); ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?><tr><td colspan="9" class="empty">No job services found for this report.</td></tr><?php endif; ?>
            </tbody>
        </table>
        </div>
        <?php else: ?>
        <div class="report-table-wrap">
        <table class="report-table jobs-lines-table">
            <thead>
                <tr>
                    <th class="job-code-cell">Job No.</th>
                    <th class="status-cell">Status</th>
                    <?php if (!$isJobsBranch): ?><th class="short-cell">Branch</th><?php endif; ?>
                    <th class="customer-cell">Customer</th>
                    <th class="medium-cell">LWF #</th>
                    <th class="wide-cell">Alliance</th>
                    <th class="medium-cell">Category</th>
                    <th class="short-cell">Item No.</th>
                    <th class="service-cell">Job Service</th>

                    <?php if ($isJobsSM || $isJobsAdmin): ?>
                        <th class="process-cell">Goldsmith Workspace</th>
                        <th class="medium-cell">Actual Goldsmith</th>
                    <?php endif; ?>

                    <?php if ($isJobsBilling || $isJobsAdmin): ?>
                        <th class="medium-cell">Payment</th>
                        <th class="medium-cell">Billing</th>
                    <?php endif; ?>

                    <th class="updated-cell">Updated</th>
                    <th class="action-cell">Action</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($jobServiceRows) > 0): ?>
                    <?php foreach ($jobServiceRows as $jobRow): ?>
                        <tr>
                            <td class="job-code-cell"><span class="code"><?php echo h($jobRow["job_no"] ?? "-"); ?></span><br><small><?php echo h(substr((string)($jobRow["created_at"] ?? ""), 0, 10)); ?></small></td>
                            <td class="status-cell"><span class="pill <?php echo h(reportJobsStatusClass($jobRow["status"] ?? "")); ?>"><?php echo h(reportJobsDisplayStatus($jobRow["status"] ?? "")); ?></span></td>
                            <?php if (!$isJobsBranch): ?><td class="short-cell"><?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($jobRow["request_branch"] ?? "-") : ($jobRow["request_branch"] ?? "-")); ?></td><?php endif; ?>
                            <td class="customer-cell"><?php echo h($jobRow["customer_name"] ?: "-"); ?><br><small><?php echo h($jobRow["contact_no"] ?: ""); ?></small></td>
                            <td class="medium-cell"><?php echo h($jobRow["rr_no"] ?: "-"); ?></td>
                            <td class="wide-cell"><?php echo h($jobRow["alliance_no"] ?: "-"); ?></td>
                            <td class="medium-cell"><?php echo h(($jobRow["_item_category"] ?? $jobRow["item_category"] ?? "") ?: "-"); ?></td>
                            <td class="short-cell"><?php echo h($jobRow["_service_line_no"] ?: "-"); ?></td>
                            <td class="service-cell"><b><?php echo h($jobRow["_service_name"] ?: "-"); ?></b></td>

                            <?php if ($isJobsSM || $isJobsAdmin): ?>
                                <td class="process-cell"><?php echo h($jobRow["process_goldsmith"] ? ordesk_goldsmith_workspace_label($jobRow["process_goldsmith"]) : "-"); ?><?php if (!empty($jobRow["report_support_handler"])): ?><br><small>Handled by <?php echo h(ordesk_goldsmith_workspace_label($jobRow["report_support_handler"])); ?></small><?php endif; ?></td>
                                <td class="medium-cell"><?php echo h(($jobRow["report_actual_goldsmith"] ?? "") ?: "-"); ?></td>
                            <?php endif; ?>

                            <?php if ($isJobsBilling || $isJobsAdmin): ?>
                                <td class="medium-cell"><?php echo h($jobRow["payment_status"] ?: "-"); ?></td>
                                <td class="medium-cell"><?php echo h($jobRow["billing_status"] ?: "-"); ?></td>
                            <?php endif; ?>

                            <td class="updated-cell"><?php echo h(substr((string)($jobRow["updated_at"] ?? "-"), 0, 10)); ?></td>
                            <td class="action-cell"><?php if ($isStockReportViewer): ?><span class="pill blue">Report Only</span><?php else: ?><a class="btn btn-light" href="jobs_ticketing.php?view=<?php echo intval($jobRow["id"]); ?>">View</a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="14" class="empty">No job services found for this report.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <?php endif; ?>
    <?php else: ?>
    <?php
        $pouchPeriodLabels = ["today" => "Today", "7d" => "7 Days", "month" => "This Month", "all" => "All", "custom" => "Custom"];
        $pouchHasActiveFilters = $search !== "" || $status_filter !== "" || $branch_filter !== "" || $courier_filter !== "" || $timeliness_filter !== "" || $aging_filter !== "" || $pouch_period === "custom";
        $pouchPeriodBase = ["type" => "pouch"];
    ?>
    <div class="page-header pouch-exec-header">
        <div>
            <h1><?php echo $isAdlReportUser ? "ADL Pouch Delivery Reports" : "Pouch Reports"; ?> <?php if ($isAdlReportUser): ?><span class="pill blue" style="vertical-align:middle;font-size:11px;margin-left:8px;">Read Only</span><?php endif; ?></h1>
            <p>
                <?php echo $isAdlReportUser ? "Pouch delivery performance across six branch report groups. OMOA totals include SW Asia while original source records remain visible." : "Delivery performance, pouch movement, and exceptions in one management view."; ?>
                <?php if ($role === "RETAIL"): ?> Branch view: <?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($branch) : $branch); ?>.<?php endif; ?>
            </p>
        </div>
        <div class="pouch-exec-actions">
            <a href="reports.php?<?php echo h($queryString); ?>" class="btn btn-success">Export CSV</a>
            <a href="reports.php?<?php echo h($pouchXlsxQueryString); ?>" class="btn btn-primary">Excel (.xlsx)</a>
            <button type="button" onclick="window.print()" class="btn btn-light">Print</button>
        </div>
    </div>

    <div class="pouch-period-bar no-print" aria-label="Pouch report period">
        <span class="period-label">Period</span>
        <?php foreach (["today", "7d", "month", "all"] as $periodKey): ?>
            <a class="pouch-period-link <?php echo $pouch_period === $periodKey ? "active" : ""; ?>" href="reports.php?<?php echo h(http_build_query(array_merge($pouchPeriodBase, ["period" => $periodKey]))); ?>"><?php echo h($pouchPeriodLabels[$periodKey]); ?></a>
        <?php endforeach; ?>
        <?php if ($pouch_period === "custom"): ?><span class="pouch-period-link active">Custom</span><?php endif; ?>
        <?php if ($date_from !== "" || $date_to !== ""): ?><span class="period-label"><?php echo h(($date_from ?: "Start") . " — " . ($date_to ?: "Today")); ?></span><?php endif; ?>
    </div>

    <div class="pouch-summary-callout">
        <span class="summary-dot"><?php echo reportSmIcon("report"); ?></span>
        <span><?php echo h($pouchExecutiveSummary); ?> PMMD's 72-hour compliance clock starts when the pouch is marked In Transit.</span>
    </div>

    <div class="pouch-exec-grid">
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("total"); ?></span><div><div class="pouch-kpi-label">Total Pouches</div><div class="pouch-kpi-value"><?php echo intval($filtered_total); ?></div><div class="pouch-kpi-note">Current report period</div></div></div>
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("completed"); ?></span><div><div class="pouch-kpi-label">Completed</div><div class="pouch-kpi-value"><?php echo intval($completed_total); ?></div><div class="pouch-kpi-note"><?php echo $filtered_total > 0 ? h(number_format(($completed_total / $filtered_total) * 100, 1) . "% of pouches") : "No records"; ?></div></div></div>
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("progress"); ?></span><div><div class="pouch-kpi-label">In Transit</div><div class="pouch-kpi-value"><?php echo intval($in_transit_total); ?></div><div class="pouch-kpi-note">Moving between locations</div></div></div>
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("received"); ?></span><div><div class="pouch-kpi-label">For Receive</div><div class="pouch-kpi-value"><?php echo intval($for_receive_total); ?></div><div class="pouch-kpi-note">Waiting for receiver confirmation</div></div></div>
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("warning"); ?></span><div><div class="pouch-kpi-label">Overdue Deliveries</div><div class="pouch-kpi-value"><?php echo intval($transit_overdue_total); ?></div><div class="pouch-kpi-note">Past the PMMD 72-hour limit</div></div></div>
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("clock"); ?></span><div><div class="pouch-kpi-label">Avg Receive Time</div><div class="pouch-kpi-value"><?php echo $average_receive_hours > 0 ? h(number_format($average_receive_hours, 1) . " hrs") : "-"; ?></div><div class="pouch-kpi-note">Tracked PMMD deliveries</div></div></div>
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("completed"); ?></span><div><div class="pouch-kpi-label">72-Hour On-Time Rate</div><div class="pouch-kpi-value"><?php echo $tracked_received_total > 0 ? h(number_format($on_time_rate, 1) . "%") : "-"; ?></div><div class="pouch-kpi-note"><?php echo intval($tracked_received_total); ?> completed tracked deliveries</div></div></div>
        <div class="pouch-kpi"><span class="pouch-kpi-icon"><?php echo reportSmIcon("workspace"); ?></span><div><div class="pouch-kpi-label">Total Items Moved</div><div class="pouch-kpi-value"><?php echo intval($total_items_qty); ?></div><div class="pouch-kpi-note">Total quantity in filtered pouches</div></div></div>
    </div>

    <section class="sm-panel pouch-workflow-panel">
        <div class="sm-panel-head"><div><h2>Pouch Workflow Overview</h2><p>Current delivery stages inside the selected report filters.</p></div><span class="pill blue"><?php echo intval($filtered_total); ?> pouches</span></div>
        <div class="sm-workflow pouch-workflow-row">
            <?php $pouchWorkflow = [
                ["For Dispatch", $pouchForDispatchTotal, "pending", "pending"],
                ["In Transit", $in_transit_total, "progress", "progress"],
                ["For Receive", $for_receive_total, "release", "received"],
                ["Completed", $completed_total, "completed", "completed"],
            ]; ?>
            <?php foreach ($pouchWorkflow as $flow): ?>
                <div class="sm-stage <?php echo h($flow[2]); ?>">
                    <div class="sm-stage-icon"><?php echo reportSmIcon($flow[3]); ?></div>
                    <div class="sm-stage-label"><?php echo h($flow[0]); ?></div>
                    <div class="sm-stage-value"><?php echo intval($flow[1]); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="pouch-dashboard-grid">
        <section class="pouch-panel">
            <div class="pouch-panel-head"><div><h2>Pouch Volume by Branch</h2><small>Click a branch to filter the detailed report.</small></div><span class="pill blue"><?php echo intval(count($branchPouchCounts)); ?> branches</span></div>
            <?php if (count($topBranchPouchCounts) > 0): ?>
                <div class="pouch-branch-chart">
                    <?php foreach ($topBranchPouchCounts as $branchCode => $branchCount):
                        $branchParams = $pouchFilterParams;
                        $branchParams["branch_filter"] = $branchCode;
                        $branchParams["aging_filter"] = "";
                        $height = max(5, round(($branchCount / $maxBranchPouchCount) * 100, 1));
                        $branchLabel = $isAdlReportUser ? reportAdlGroupBranchLabel($branchCode) : (function_exists("ordesk_branch_label") ? ordesk_branch_label($branchCode) : $branchCode);
                    ?>
                        <a class="pouch-branch-item" href="reports.php?<?php echo h(http_build_query($branchParams)); ?>" title="Filter report to <?php echo h($branchLabel); ?>">
                            <span class="pouch-branch-plot"><span class="pouch-branch-count"><?php echo intval($branchCount); ?></span><span class="pouch-branch-bar" style="height:<?php echo h($height); ?>%"></span></span>
                            <span class="pouch-branch-label"><?php echo h($branchLabel); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?><div class="empty">No branch volume data for this period.</div><?php endif; ?>
        </section>

        <section class="pouch-panel">
            <div class="pouch-panel-head"><div><h2>Delivery Timeline / Aging</h2><small>Active deliveries grouped by elapsed delivery time.</small></div><span class="pill <?php echo ($agingBuckets["72+ hrs"] ?? 0) > 0 ? "red" : "green"; ?>"><?php echo intval($agingActiveTotal); ?> active</span></div>
            <div class="pouch-aging-list">
                <?php $agingLinks = ["0-24 hrs" => "0_24", "24-48 hrs" => "24_48", "48-72 hrs" => "48_72", "72+ hrs" => "72_plus"]; ?>
                <?php foreach ($agingLinks as $agingLabel => $agingKey):
                    $agingCount = intval($agingBuckets[$agingLabel] ?? 0);
                    $agingShare = $agingActiveTotal > 0 ? round(($agingCount / $agingActiveTotal) * 100, 1) : 0;
                    $agingParams = $pouchFilterParams;
                    $agingParams["aging_filter"] = $agingKey;
                ?>
                    <a class="pouch-aging-link" href="reports.php?<?php echo h(http_build_query($agingParams)); ?>">
                        <span class="pouch-aging-row"><span class="pouch-aging-label"><?php echo h($agingLabel); ?></span><span class="pouch-aging-track"><span style="width:<?php echo h($agingShare); ?>%"></span></span><span class="pouch-aging-value"><?php echo $agingCount; ?> <small><?php echo h($agingShare); ?>%</small></span></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <div class="pouch-secondary-grid">
        <section class="pouch-panel">
            <div class="pouch-panel-head"><div><h2>Courier Performance</h2><small>Completion rate and average completed delivery time.</small></div><span class="pill blue"><?php echo intval(count($courierStats)); ?> methods</span></div>
            <div class="pouch-courier-list">
                <?php if (count($courierStats) > 0): ?>
                    <?php foreach (array_slice($courierStats, 0, 6, true) as $courierCode => $stats):
                        $courierTotal = max(1, intval($stats["total"] ?? 0));
                        $courierCompleted = intval($stats["completed"] ?? 0);
                        $courierRate = round(($courierCompleted / $courierTotal) * 100, 1);
                        $courierAvg = intval($stats["delivery_count"] ?? 0) > 0 ? round(floatval($stats["delivery_hours"] ?? 0) / intval($stats["delivery_count"]), 1) : null;
                        $courierParams = $pouchFilterParams;
                        $courierParams["courier_filter"] = $courierCode;
                        $courierParams["aging_filter"] = "";
                    ?>
                        <a class="pouch-courier-row" href="reports.php?<?php echo h(http_build_query($courierParams)); ?>">
                            <span><span class="pouch-courier-name"><?php echo h($courierCode === "NOT_SET" ? "Courier Not Set" : reportPouchCourierLabel($courierCode)); ?></span><span class="pouch-courier-meta"><?php echo $courierAvg !== null ? h($courierAvg . " hrs avg") : "No completed timing yet"; ?></span></span>
                            <span class="pouch-courier-count"><?php echo intval($stats["total"] ?? 0); ?> total</span>
                            <span><span class="pouch-courier-progress"><span style="width:<?php echo h($courierRate); ?>%"></span></span><span class="pouch-courier-meta"><?php echo h($courierRate); ?>% completed</span></span>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?><div class="empty">No courier data for this period.</div><?php endif; ?>
            </div>
        </section>

        <section class="pouch-panel">
            <div class="pouch-panel-head"><div><h2>Needs Attention</h2><small>Open delivery items that still need action.</small></div><span class="pill <?php echo $needs_attention_total > 0 ? "red" : "green"; ?>"><?php echo intval($needs_attention_total); ?></span></div>
            <div class="pouch-attention-list">
                <?php if (count($needsAttentionRows) > 0): ?>
                    <?php foreach (array_slice($needsAttentionRows, 0, 5) as $attentionRow):
                        $attentionParams = $pouchFilterParams;
                        $attentionParams["search"] = $attentionRow["pouch_code"] ?? "";
                        $attentionParams["aging_filter"] = "";
                    ?>
                        <a class="pouch-attention-row" href="reports.php?<?php echo h(http_build_query($attentionParams)); ?>">
                            <span><span class="pouch-attention-code"><?php echo h($attentionRow["pouch_code"] ?? "-"); ?></span><span class="pouch-attention-route"><?php echo h(($attentionRow["source_branch"] ?: "-") . " → " . ($attentionRow["target_branch"] ?: ($attentionRow["current_branch"] ?: "-"))); ?></span></span>
                            <span class="pouch-attention-reason"><?php echo h($attentionRow["report_attention_reason"] ?? "Needs attention"); ?><span class="pouch-subtext"><?php echo h($attentionRow["report_delivery_time"] ?? "-"); ?></span></span>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?><div class="empty">No pouch delivery items need attention.</div><?php endif; ?>
            </div>
        </section>
    </div>

    <div class="sm-management-report-grid pouch-management-grid">
        <section class="sm-panel">
            <div class="sm-panel-head"><div><h2>Management Summary</h2><p>Quick management indicators from the selected Pouch report.</p></div></div>
            <div class="sm-management-grid">
                <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("branch"); ?></div><div><div class="sm-insight-label">Highest Volume Branch</div><div class="sm-insight-value"><?php echo h($pouchHighestBranchLabel); ?></div><div class="sm-insight-note"><?php echo intval($pouchHighestBranchCount); ?> pouches (<?php echo reportJobsPercent($pouchHighestBranchCount, $filtered_total); ?>%)</div></div></div>
                <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("workspace"); ?></div><div><div class="sm-insight-label">Busiest Courier</div><div class="sm-insight-value"><?php echo h($pouchBusiestCourierLabel); ?></div><div class="sm-insight-note"><?php echo intval($pouchBusiestCourierCount); ?> pouches</div></div></div>
                <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("completed"); ?></div><div><div class="sm-insight-label">Completed</div><div class="sm-insight-value"><?php echo intval($completed_total); ?></div><div class="sm-insight-note"><?php echo reportJobsPercent($completed_total, $filtered_total); ?>% of filtered pouches</div></div></div>
                <div class="sm-insight"><div class="sm-insight-icon"><?php echo reportSmIcon("clock"); ?></div><div><div class="sm-insight-label">Avg. Receive Time</div><div class="sm-insight-value"><?php echo $average_receive_hours > 0 ? h(number_format($average_receive_hours, 1) . " hrs") : "—"; ?></div><div class="sm-insight-note">Tracked completed deliveries</div></div></div>
            </div>
        </section>
        <div class="sm-summary-callout">
            <div class="sm-summary-icon"><?php echo reportSmIcon("report"); ?></div>
            <div><h3>Report Summary</h3><p><b><?php echo intval($filtered_total); ?></b> pouches match the selected filters. <b><?php echo intval($in_transit_total); ?></b> are in transit, <b><?php echo intval($for_receive_total); ?></b> are for receive, <b><?php echo intval($completed_total); ?></b> are completed, and <b><?php echo intval($needs_attention_total); ?></b> currently need attention.</p></div>
        </div>
    </div>

    <details class="pouch-filter-details no-print" <?php echo $pouchHasActiveFilters ? "open" : ""; ?>>
        <summary><span>Search & Filter Report</span><small><?php echo $pouchHasActiveFilters ? "Filters applied" : "Open filters"; ?></small></summary>
        <div class="pouch-filter-body">
            <form method="GET" class="pouch-filter-grid">
                <input type="hidden" name="type" value="pouch">
                <input type="hidden" name="period" value="custom">
                <div class="form-group"><label>Search</label><input type="text" name="search" placeholder="Pouch code, branch, item..." value="<?php echo h($search); ?>"></div>
                <div class="form-group"><label>Status</label><select name="status_filter"><option value="">All Statuses</option><?php foreach ($statuses as $s): ?><option value="<?php echo h($s); ?>" <?php echo $status_filter === $s ? "selected" : ""; ?>><?php echo h(reportPouchStatusLabel($s)); ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label>Courier</label><select name="courier_filter"><option value="">All Couriers</option><?php foreach (["PMMD", "LGT_DRIVER", "OFFICE_STAFF", "STORE_STAFF", "OTHER", "NOT_SET"] as $courierOption): ?><option value="<?php echo h($courierOption); ?>" <?php echo $courier_filter === $courierOption ? "selected" : ""; ?>><?php echo h($courierOption === "NOT_SET" ? "Courier Not Set" : reportPouchCourierLabel($courierOption)); ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label>Delivery Status</label><select name="timeliness_filter"><option value="">All Delivery Status</option><?php foreach (["Received On Time", "Late Received", "Transit Overdue", "In Transit – On Time", "Awaiting Pickup", "Not Tracked"] as $option): ?><option value="<?php echo h($option); ?>" <?php echo $timeliness_filter === $option ? "selected" : ""; ?>><?php echo h(reportPouchTimelinessLabel($option)); ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label>Branch</label><select name="branch_filter"><option value="">All Branches</option><?php foreach ($reportBranchOptions as $b): ?><option value="<?php echo h($b); ?>" <?php echo $branch_filter === $b ? "selected" : ""; ?>><?php echo h($isAdlReportUser ? reportAdlGroupBranchLabel($b) : (function_exists("ordesk_branch_label") ? ordesk_branch_label($b) : $b)); ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label>Date From</label><input type="date" name="date_from" value="<?php echo h($date_from); ?>"></div>
                <div class="form-group"><label>Date To</label><input type="date" name="date_to" value="<?php echo h($date_to); ?>"></div>
                <?php if ($aging_filter !== ""): ?><input type="hidden" name="aging_filter" value="<?php echo h($aging_filter); ?>"><?php endif; ?>
                <div class="pouch-filter-actions"><button type="submit" class="btn btn-primary">Apply Filters</button><a href="reports.php?type=pouch&period=month" class="btn btn-light">Reset</a><a href="reports.php?<?php echo h($queryString); ?>" class="btn btn-success">Export CSV</a><a href="reports.php?<?php echo h($pouchXlsxQueryString); ?>" class="btn btn-light">Excel</a></div>
            </form>
        </div>
    </details>

    <section class="pouch-detailed-card">
        <div class="pouch-detailed-head"><div><h2>Detailed Pouch Report</h2><small>Compact operational view. Use the filters or dashboard sections above to drill down.</small></div><span class="pill blue"><?php echo intval($filtered_total); ?> pouches</span></div>
        <div class="report-table-wrap pouch-report-table-wrap">
            <?php
                $pouchPage = max(1, intval($_GET["pouch_page"] ?? 1));
                $pouchPageSize = 25;
                $pouchPageCount = max(1, intval(ceil(max(1, $filtered_total) / $pouchPageSize)));
                if ($pouchPage > $pouchPageCount) $pouchPage = $pouchPageCount;
                $pouchPageRows = array_slice($rows, ($pouchPage - 1) * $pouchPageSize, $pouchPageSize);
                $pouchPageBase = $_GET;
                unset($pouchPageBase["pouch_page"], $pouchPageBase["export"], $pouchPageBase["pouch_detail"]);
            ?>
            <table class="report-table pouch-report-table">
                <thead><tr><th>Pouch Code</th><?php if ($isAdlReportUser): ?><th>Report Branch</th><?php endif; ?><th>Source</th><th>Destination</th><th>Courier</th><th>Status</th><th>Items</th><th>Delivery Time</th><th>Updated</th><th>Action</th></tr></thead>
                <tbody>
                <?php if (count($pouchPageRows) > 0): ?>
                    <?php foreach ($pouchPageRows as $row): $destination = trim((string)($row["target_branch"] ?? "")); if ($destination === "") $destination = trim((string)($row["current_branch"] ?? "")); $attentionReason = $row["report_attention_reason"] ?? ""; ?>
                        <tr>
                            <td><span class="code"><?php echo h($row["pouch_code"] ?? "-"); ?></span><span class="pouch-subtext"><?php echo h(substr((string)($row["created_at"] ?? ""), 0, 10)); ?></span></td>
                            <?php if ($isAdlReportUser): $primaryBranch = reportAdlPouchOriginalBranch($row); ?><td><?php echo h(reportAdlGroupBranchLabel($primaryBranch)); ?><?php if (reportAdlGroupBranch($primaryBranch) !== $primaryBranch): ?><br><small>Origin: <?php echo h(function_exists("ordesk_branch_label") ? ordesk_branch_label($primaryBranch) : $primaryBranch); ?></small><?php endif; ?></td><?php endif; ?>
                            <td><?php echo h($row["source_branch"] ?: "-"); ?></td><td><?php echo h($destination ?: "-"); ?></td><td><?php echo h(reportPouchCourierLabel($row["delivery_courier"] ?? "", $row["delivery_courier_name"] ?? "")); ?></td>
                            <td><span class="pill <?php echo h(statusClass($row["status"] ?? "")); ?>"><?php echo h(reportPouchStatusLabel($row["status"] ?? "")); ?></span><?php if ($attentionReason !== ""): ?><span class="pouch-subtext" style="color:#b42318"><?php echo h($attentionReason); ?></span><?php endif; ?></td>
                            <td><b><?php echo intval($row["item_count"] ?? 0); ?></b><span class="pouch-subtext"><?php echo intval($row["total_quantity"] ?? 0); ?> qty</span></td><td><?php echo h($row["report_delivery_time"] ?? reportPouchDeliveryTimeLabel($row)); ?><?php if (($row["timeliness_timeliness"] ?? "") !== "Not Tracked"): ?><span class="pouch-subtext"><?php echo h(reportPouchTimelinessLabel($row["timeliness_timeliness"] ?? "")); ?></span><?php endif; ?></td><td><?php echo h(substr((string)($row["updated_at"] ?? "-"), 0, 16)); ?></td>
                            <td><?php if ($isAdlReportUser): $pouchDetailParams = array_merge($pouchPageBase, ["pouch_page" => $pouchPage, "pouch_detail" => intval($row["id"] ?? 0)]); ?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($pouchDetailParams)); ?>#adl-pouch-detail">View</a><?php elseif (!empty($row["receipt_no"])): ?><a class="btn btn-light" href="receipt_view.php?pouch_id=<?php echo intval($row["id"]); ?>">View</a><?php else: ?><span class="pouch-subtext">No receipt yet</span><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?><tr><td colspan="<?php echo $isAdlReportUser ? 10 : 9; ?>" class="empty">No pouch records match the current report filters.</td></tr><?php endif; ?>
                </tbody>
            </table>
            <div class="sm-table-footer adl-page-footer"><span>Showing <?php echo count($pouchPageRows); ?> of <?php echo intval($filtered_total); ?> filtered pouches.</span><?php if ($pouchPageCount > 1): ?><span class="adl-pagination"><?php if ($pouchPage > 1): $prevPouch = array_merge($pouchPageBase, ["pouch_page" => $pouchPage - 1]); ?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($prevPouch)); ?>">Previous</a><?php endif; ?><span>Page <?php echo $pouchPage; ?> / <?php echo $pouchPageCount; ?></span><?php if ($pouchPage < $pouchPageCount): $nextPouch = array_merge($pouchPageBase, ["pouch_page" => $pouchPage + 1]); ?><a class="btn btn-light" href="reports.php?<?php echo h(http_build_query($nextPouch)); ?>">Next</a><?php endif; ?></span><?php endif; ?></div>
            <?php if ($isAdlReportUser && intval($_GET["pouch_detail"] ?? 0) > 0): $adlPouchDetail = null; foreach ($rows as $candidate) { if (intval($candidate["id"] ?? 0) === intval($_GET["pouch_detail"])) { $adlPouchDetail = $candidate; break; } } ?>
                <?php if ($adlPouchDetail): ?>
                <div class="adl-readonly-detail" id="adl-pouch-detail"><div class="adl-detail-head"><div><h3>Pouch Report Details</h3><p>Read-only reporting record. Dispatch, receive, and status actions stay blocked.</p></div><span class="pill blue">Report Only</span></div><div class="adl-detail-grid">
                    <div><small>Pouch Code</small><b><?php echo h($adlPouchDetail["pouch_code"] ?? "-"); ?></b></div><div><small>Report Branch</small><b><?php echo h(reportAdlGroupBranchLabel(reportAdlPouchOriginalBranch($adlPouchDetail))); ?></b></div><div><small>Source</small><b><?php echo h(($adlPouchDetail["source_branch"] ?? "") ?: "-"); ?></b></div><div><small>Destination</small><b><?php echo h(($adlPouchDetail["target_branch"] ?? "") ?: (($adlPouchDetail["current_branch"] ?? "") ?: "-")); ?></b></div>
                    <div><small>Status</small><b><?php echo h(reportPouchStatusLabel($adlPouchDetail["status"] ?? "")); ?></b></div><div><small>Courier</small><b><?php echo h(reportPouchCourierLabel($adlPouchDetail["delivery_courier"] ?? "", $adlPouchDetail["delivery_courier_name"] ?? "")); ?></b></div><div><small>Items</small><b><?php echo intval($adlPouchDetail["item_count"] ?? 0); ?> records / <?php echo intval($adlPouchDetail["total_quantity"] ?? 0); ?> qty</b></div><div><small>Delivery Status</small><b><?php echo h(reportPouchTimelinessLabel($adlPouchDetail["timeliness_timeliness"] ?? "Not Tracked")); ?></b></div>
                    <div><small>Delivery Time</small><b><?php echo h($adlPouchDetail["report_delivery_time"] ?? reportPouchDeliveryTimeLabel($adlPouchDetail)); ?></b></div><div><small>Receiver</small><b><?php echo h(($adlPouchDetail["receiver_name"] ?? "") ?: "-"); ?></b></div><div><small>Received At</small><b><?php echo h(($adlPouchDetail["timeliness_received_at"] ?? "") ?: "-"); ?></b></div><div><small>Created</small><b><?php echo h(($adlPouchDetail["created_at"] ?? "") ?: "-"); ?></b></div>
                </div></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
</div>

<script>
const chartLabels = <?php echo $chartLabelsJson ?: "[]"; ?>;
const chartValues = <?php echo $chartValuesJson ?: "[]"; ?>;
const maxChartValue = Math.max(10, ...chartValues);
const barChart = document.getElementById("barChart");

const colors = [
    ["#9ca3af", "#64748b"],
    ["#f6ad55", "#dd6b20"],
    ["#68d391", "#38a169"],
    ["#7fa2ff", "#2e5dbd"],
    ["#4fd1c5", "#0f9f9a"],
    ["#f56565", "#c53030"]
];

if (barChart) chartLabels.forEach((label, index) => {
    const value = Number(chartValues[index] || 0);
    const color = colors[index % colors.length];
    const heightPercent = maxChartValue > 0 ? Math.max(3, (value / maxChartValue) * 100) : 3;

    const item = document.createElement("div");
    item.className = "bar-item";

    const bar = document.createElement("div");
    bar.className = "bar" + (value === 0 ? " zero" : "");
    bar.style.height = heightPercent + "%";

    if (value > 0) {
        bar.style.background = `linear-gradient(180deg, ${color[0]}, ${color[1]})`;
    }

    const valueLabel = document.createElement("div");
    valueLabel.className = "bar-value";
    valueLabel.textContent = value;

    const labelEl = document.createElement("div");
    labelEl.className = "bar-label";
    labelEl.textContent = label;

    bar.appendChild(valueLabel);
    item.appendChild(bar);
    item.appendChild(labelEl);
    barChart.appendChild(item);
});

if (barChart && chartLabels.length === 0) {
    barChart.innerHTML = '<div style="width:100%; text-align:center; color:#667085; font-weight:bold; padding:80px 0;">No chart data available.</div>';
}

const reportDetails = document.querySelectorAll("details.report-details");
window.addEventListener("beforeprint", () => {
    reportDetails.forEach((detail) => {
        detail.dataset.wasOpen = detail.open ? "1" : "0";
        detail.open = true;
    });
});

window.addEventListener("afterprint", () => {
    reportDetails.forEach((detail) => {
        detail.open = detail.dataset.wasOpen === "1";
        delete detail.dataset.wasOpen;
    });
});
</script>

<script>
// PATCH 351: shared lightweight behavior for all Stock Control checkbox multi-filters.
(function(){
    var filters = Array.prototype.slice.call(document.querySelectorAll('[data-stock-multi-filter]'));
    if (filters.length === 0) return;
    filters.forEach(function(filter){
        var summary = filter.querySelector('.sm-status-check-summary');
        var boxes = Array.prototype.slice.call(filter.querySelectorAll('input[type="checkbox"]'));
        var allLabel = filter.getAttribute('data-all-label') || 'All';
        var pluralLabel = filter.getAttribute('data-plural-label') || 'Selected';
        function refreshSummary(){
            var checked = boxes.filter(function(box){ return box.checked; });
            if (!summary) return;
            if (checked.length === 0) summary.textContent = allLabel;
            else if (checked.length === 1) {
                var labelSpan = checked[0].closest('label');
                labelSpan = labelSpan ? labelSpan.querySelector('span') : null;
                summary.textContent = labelSpan ? labelSpan.textContent.trim() : checked[0].value;
            } else summary.textContent = checked.length + ' ' + pluralLabel;
        }
        boxes.forEach(function(box){ box.addEventListener('change', refreshSummary); });
        filter.addEventListener('toggle', function(){
            if (!filter.open) return;
            filters.forEach(function(other){ if (other !== filter) other.removeAttribute('open'); });
        });
        refreshSummary();
    });
    document.addEventListener('click', function(event){
        filters.forEach(function(filter){
            if (filter.open && !filter.contains(event.target)) filter.removeAttribute('open');
        });
    });
})();
</script>
</body>
</html>
