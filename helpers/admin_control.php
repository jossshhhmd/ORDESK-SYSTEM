<?php
/* PATCH 198: Direct Goldsmith workflow status support */
/*
ORDESK Admin Control Center helpers.
Read-only monitoring for ticket health, issue detection, activity, and imports.
*/

if (!function_exists("adminControlH")) {
    function adminControlH($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
    }
}

if (!function_exists("adminControlTableExists")) {
    function adminControlTableExists($conn, $tableName) {
        if (!$conn) return false;
        $safeTable = mysqli_real_escape_string($conn, $tableName);
        $result = mysqli_query($conn, "SHOW TABLES LIKE '$safeTable'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists("adminControlColumnExists")) {
    function adminControlColumnExists($conn, $tableName, $columnName) {
        if (!$conn || !adminControlTableExists($conn, $tableName)) return false;
        $quotedTable = "`" . str_replace("`", "``", $tableName) . "`";
        $safeColumn = mysqli_real_escape_string($conn, $columnName);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM $quotedTable LIKE '$safeColumn'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists("adminControlCount")) {
    function adminControlCount($conn, $sql) {
        $result = $conn ? mysqli_query($conn, $sql) : false;
        if (!$result) return 0;
        $row = mysqli_fetch_assoc($result);
        return intval($row["total"] ?? 0);
    }
}

if (!function_exists("adminControlRows")) {
    function adminControlRows($conn, $sql) {
        $rows = [];
        $result = $conn ? mysqli_query($conn, $sql) : false;
        if (!$result) return $rows;

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        return $rows;
    }
}

if (!function_exists("adminControlFieldExpr")) {
    function adminControlFieldExpr($conn, $tableName, $columnName, $alias, $fallback = "") {
        $safeAlias = "`" . str_replace("`", "``", $alias) . "`";
        if ($columnName !== "" && adminControlColumnExists($conn, $tableName, $columnName)) {
            return "`" . str_replace("`", "``", $columnName) . "` AS $safeAlias";
        }

        return "'" . mysqli_real_escape_string($conn, $fallback) . "' AS $safeAlias";
    }
}

if (!function_exists("adminControlFirstValue")) {
    function adminControlFirstValue($row, $keys, $default = "") {
        foreach ((array)$keys as $key) {
            if (isset($row[$key]) && trim((string)$row[$key]) !== "") {
                return trim((string)$row[$key]);
            }
        }

        return $default;
    }
}

if (!function_exists("adminControlFormatDate")) {
    function adminControlFormatDate($value) {
        if (!$value) return "-";
        $timestamp = strtotime((string)$value);
        return $timestamp ? date("Y-m-d H:i", $timestamp) : "-";
    }
}

if (!function_exists("adminControlAgeLabel")) {
    function adminControlAgeLabel($value) {
        if (!$value) return "-";
        $timestamp = strtotime((string)$value);
        if (!$timestamp) return "-";

        $seconds = max(0, time() - $timestamp);
        if ($seconds < 3600) {
            $minutes = max(1, intval(floor($seconds / 60)));
            return $minutes . "m ago";
        }

        if ($seconds < 86400) {
            return intval(floor($seconds / 3600)) . "h ago";
        }

        return intval(floor($seconds / 86400)) . "d ago";
    }
}

if (!function_exists("adminControlIsFinalStatus")) {
    function adminControlIsFinalStatus($status, $finalStatuses) {
        return in_array(strtoupper(trim((string)$status)), array_map("strtoupper", $finalStatuses), true);
    }
}

if (!function_exists("adminControlSeverityClass")) {
    function adminControlSeverityClass($severity) {
        $severity = strtoupper((string)$severity);
        if ($severity === "CRITICAL") return "danger";
        if ($severity === "HIGH") return "danger";
        if ($severity === "MEDIUM") return "warning";
        return "info";
    }
}

if (!function_exists("adminControlStatusClass")) {
    function adminControlStatusClass($status) {
        $status = strtoupper((string)$status);
        if (in_array($status, ["COMPLETED", "APPROVED", "IMPORTED", "IN_USE"], true)) return "success";
        if (in_array($status, ["CANCELLED", "REJECTED", "DENIED", "ERROR"], true)) return "danger";
        if (in_array($status, ["PENDING", "FOR_REVIEW", "FOR_RECEIVE", "SENT_TO_SM", "FOR_PMMD_PICKUP", "IN_TRANSIT", "HANDED_OVER", "DRAFT", "PREVIEW", "QTN_DRAFT", "QTN_SENT_TO_SM"], true)) return "warning";
        if (in_array($status, ["QTN_APPROVED", "QTN_CONVERTED"], true)) return "success";
        if (in_array($status, ["QTN_DECLINED"], true)) return "danger";
        return "info";
    }
}

if (!function_exists("adminControlSources")) {
    function adminControlSources() {
        return [
            [
                "key" => "POUCH",
                "module" => "Pouch Delivery",
                "department" => "Stock Control / PMMD / Branch",
                "table" => "pouches",
                "code" => "pouch_code",
                "status" => "status",
                "branch" => "current_branch",
                "title" => "notes",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "pouch_delivery.php?search={code}",
                "final" => ["COMPLETED", "IN_USE", "CANCELLED", "ARCHIVED"],
                "allowed" => ["DRAFT", "FOR_PMMD_PICKUP", "IN_TRANSIT", "HANDED_OVER", "SENT_TO_SM", "IN_STORAGE", "FOR_RECEIVE", "COMPLETED", "IN_USE", "CANCELLED", "ARCHIVED"]
            ],
            [
                "key" => "DISPLAY",
                "module" => "Display Asset",
                "department" => "Stock Control / Branch",
                "table" => "display_assets",
                "code" => "display_code",
                "status" => "status",
                "branch" => "assigned_branch",
                "title" => "asset_type",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "display_assets.php?display_search={code}",
                "final" => ["IN_USE", "CANCELLED", "DELETED"],
                "allowed" => ["IN_STORAGE", "FOR_RECEIVE", "IN_USE", "FOR_RETURN", "CANCELLED", "DELETED"]
            ],
            [
                "key" => "HR",
                "module" => "HR Requests",
                "department" => "HR",
                "table" => "hr_tickets",
                "code" => "ticket_no",
                "status" => "status",
                "branch" => "request_branch",
                "title" => "title",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "hr_ticketing.php?selected={id}",
                "final" => ["COMPLETED", "CANCELLED", "REJECTED"],
                "allowed" => ["PENDING", "APPROVED", "COMPLETED", "CANCELLED", "REJECTED"],
                "files" => ["attachment_path"]
            ],
            [
                "key" => "JOBS",
                "module" => "Jobs Ticketing",
                "department" => "Stock Management / Billing / Branch",
                "table" => "job_tickets",
                "code" => "job_no",
                "status" => "status",
                "branch" => "request_branch",
                "title" => "concern_type",
                "created" => "created_at",
                "updated" => "updated_at",
                "due" => "due_date",
                "link" => "jobs_ticketing.php?mode=dashboard&job_id={id}",
                "final" => ["COMPLETED", "CANCELLED", "REJECTED", "QTN_CLIENT_DECLINED", "QTN_DECLINED", "QTN_CONVERTED"],
                "allowed" => [
                    "PENDING", "APPROVED", "FOR_GOLDSMITH", "SM_RECEIVED", "JOBS_RECEIVED", "IN_GOLDSMITH_PROCESS", "IN_PROGRESS",
                    "RELEASED_TO_BRANCH", "FOR_BILLING", "FOR_BRANCH_RELEASE", "FOR_BRANCH_RECEIVE", "BRANCH_RECEIVED",
                    "FOR_VERIFICATION", "WAITING_FINAL_PAYMENT", "READY_FOR_SM_RELEASE", "BILLING_DONE", "PENDING_FINAL",
                    "COMPLETED", "CANCELLED", "REJECTED", "QTN_DRAFT", "QTN_SENT_TO_SM", "QTN_APPROVED",
                    "QTN_CLIENT_APPROVED", "QTN_CLIENT_DECLINED", "QTN_DECLINED", "QTN_CONVERTED",
                    // Legacy values stay recognized so historical records are not misreported as corrupt.
                    "FOR_FINAL_SM_CHECK", "FOR_AUDIT", "AUDIT_DONE"
                ],
                "files" => ["attachment_path"]
            ],
            [
                "key" => "BILLING",
                "module" => "Billing Ticketing",
                "department" => "Billing",
                "table" => "billing_tickets",
                "code" => "ticket_no",
                "status" => "status",
                "branch" => "sender_branch",
                "title" => "remarks",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "billing_ticketing.php?search={code}",
                "final" => ["COMPLETED", "CANCELLED", "RECEIVED"],
                "allowed" => ["PENDING", "APPROVED", "READY_FOR_DISPATCH", "IN_TRANSIT", "RECEIVED", "COMPLETED", "NEEDS_REVISION", "CANCELLED"]
            ],
            [
                "key" => "CARD",
                "module" => "Sales Payment Approval",
                "department" => "Billing",
                "table" => "billing_card_tickets",
                "code" => "ticket_no",
                "status" => "status",
                "branch" => "request_branch",
                "title" => "customer_name",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "card_ticketing.php?search={code}",
                "final" => ["COMPLETED", "CANCELLED", "REJECTED"],
                "allowed" => ["PENDING", "FIRST_APPROVED", "SECOND_APPROVED", "COMPLETED", "CANCELLED", "REJECTED"],
                "files" => ["attachment_path"]
            ],
            [
                "key" => "CREATIVES",
                "module" => "Creatives Requests",
                "department" => "Creatives / Marketing",
                "table" => "creative_requests",
                "code" => "request_no",
                "status" => "status",
                "branch" => "request_branch",
                "title" => "request_type",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "creatives.php?mode=dashboard&search={code}",
                "final" => ["COMPLETED", "CANCELLED", "REJECTED"],
                "allowed" => ["PENDING", "APPROVED", "DISPATCHED", "RECEIVED", "INSTALLED", "COMPLETED", "CANCELLED", "REJECTED"],
                "files" => ["request_attachment_path", "dispatch_attachment_path", "receive_proof_path", "installation_proof_path"]
            ],
            [
                "key" => "AUDIT",
                "module" => "Audit Charges",
                "department" => "Audit",
                "table" => "audit_charges",
                "code" => "charge_no",
                "status" => "status",
                "branch" => "assigned_branch",
                "title" => "charge_type",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "audit.php?search={code}",
                "final" => ["APPROVED", "CANCELLED", "CLOSED"],
                "allowed" => ["FOR_REVIEW", "APPROVED", "CANCELLED", "CLOSED"],
                "files" => ["attachment_path"]
            ],
            [
                "key" => "AUDIT_ADJ",
                "module" => "Audit Adjustments",
                "department" => "Audit",
                "table" => "audit_adjustments",
                "code" => "adjustment_no",
                "status" => "status",
                "branch" => "transacting_branch",
                "title" => "reason_of_adjustment",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "audit_adjustments.php?search={code}",
                "final" => ["APPROVED", "CANCELLED", "CLOSED"],
                "allowed" => ["DRAFT", "FOR_REVIEW", "APPROVED", "CANCELLED", "CLOSED"],
                "files" => ["proof_path"]
            ],
            [
                "key" => "HR_INV",
                "module" => "HR Inventory Requests",
                "department" => "HR / Admin Office",
                "table" => "department_inventory_requests",
                "code" => "request_no",
                "status" => "status",
                "branch" => "target_department",
                "title" => "item_name",
                "created" => "created_at",
                "updated" => "updated_at",
                "link" => "hr_inventory_request.php?search={code}",
                "final" => ["COMPLETED", "CANCELLED", "REJECTED"],
                "allowed" => ["PENDING", "APPROVED", "COMPLETED", "CANCELLED", "REJECTED"],
                "files" => ["attachment_path"]
            ]
        ];
    }
}

if (!function_exists("adminControlResolvePath")) {
    function adminControlResolvePath($path) {
        $path = trim((string)$path);
        if ($path === "") return "";
        if (preg_match("/^[A-Za-z]:[\\\\\\/]/", $path)) return $path;
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $path);
    }
}

if (!function_exists("adminControlIsBackJobRow")) {
    function adminControlIsBackJobRow($row) {
        $ticketType = strtoupper(trim((string)($row["ticket_type"] ?? "")));
        $code = strtoupper(trim((string)($row["code"] ?? "")));
        return $ticketType === "BACKJOB" || strpos($code, "BJOB-") === 0;
    }
}

if (!function_exists("adminControlIsQuotationRow")) {
    function adminControlIsQuotationRow($row) {
        $ticketType = strtoupper(trim((string)($row["ticket_type"] ?? "")));
        $code = strtoupper(trim((string)($row["code"] ?? "")));
        return $ticketType === "QUOTATION" || strpos($code, "QTN-") === 0;
    }
}

if (!function_exists("adminControlBuildLink")) {
    function adminControlBuildLink($source, $row) {
        $link = $source["link"] ?? "#";
        $link = str_replace("{code}", rawurlencode($row["code"] ?? ""), $link);
        $link = str_replace("{id}", rawurlencode($row["id"] ?? ""), $link);

        // PATCH 117: Admin Ticket Monitor must open BackJobs in the BackJobs workspace,
        // not the normal Jobs Ticketing workspace. Use the selected DB id and add
        // ticket_type=backjob for BJOB records.
        if (($source["key"] ?? "") === "JOBS" && (adminControlIsBackJobRow($row) || adminControlIsQuotationRow($row))) {
            $separator = (strpos($link, "?") === false) ? "?" : "&";
            if (strpos($link, "ticket_type=") === false) {
                $link .= $separator . (adminControlIsQuotationRow($row) ? "ticket_type=quotation" : "ticket_type=backjob");
            }
        }

        return $link;
    }
}

if (!function_exists("adminControlTicketRows")) {
    function adminControlTicketRows($conn, $limitPerSource = 80) {
        $tickets = [];

        foreach (adminControlSources() as $source) {
            $table = $source["table"];
            if (!adminControlTableExists($conn, $table)) continue;

            $select = [
                "id",
                adminControlFieldExpr($conn, $table, $source["code"], "code"),
                adminControlFieldExpr($conn, $table, $source["status"], "status", "UNKNOWN"),
                adminControlFieldExpr($conn, $table, $source["branch"] ?? "", "owner", "-"),
                adminControlFieldExpr($conn, $table, $source["title"] ?? "", "title", ""),
                adminControlFieldExpr($conn, $table, $source["created"] ?? "", "created_at"),
                adminControlFieldExpr($conn, $table, $source["updated"] ?? "", "updated_at"),
                adminControlFieldExpr($conn, $table, $source["due"] ?? "", "due_date")
            ];

            if (($source["key"] ?? "") === "JOBS") {
                $select[] = adminControlFieldExpr($conn, $table, "ticket_type", "ticket_type", "JOB");
            }

            foreach (($source["files"] ?? []) as $fileColumn) {
                $select[] = adminControlFieldExpr($conn, $table, $fileColumn, "file_" . $fileColumn);
            }

            $orderColumn = adminControlColumnExists($conn, $table, $source["updated"] ?? "") ? $source["updated"] : ($source["created"] ?? "id");
            $sql = "SELECT " . implode(", ", $select) . " FROM `" . str_replace("`", "``", $table) . "` ORDER BY `" . str_replace("`", "``", $orderColumn) . "` DESC LIMIT " . intval($limitPerSource);

            foreach (adminControlRows($conn, $sql) as $row) {
                $updated = $row["updated_at"] ?: $row["created_at"];
                $row["module"] = $source["module"];
                $row["department"] = $source["department"];
                if (($source["key"] ?? "") === "JOBS" && adminControlIsBackJobRow($row)) {
                    $row["module"] = "BackJobs";
                } elseif (($source["key"] ?? "") === "JOBS" && adminControlIsQuotationRow($row)) {
                    $row["module"] = "Jobs Quotation";
                }
                $row["source_key"] = $source["key"];
                $row["link"] = adminControlBuildLink($source, $row);
                $row["is_final"] = adminControlIsFinalStatus($row["status"] ?? "", $source["final"] ?? []);
                $row["age_label"] = adminControlAgeLabel($updated);
                $row["updated_sort"] = $updated ? strtotime($updated) : 0;
                $row["source"] = $source;
                $tickets[] = $row;
            }
        }

        usort($tickets, function ($a, $b) {
            return intval($b["updated_sort"] ?? 0) <=> intval($a["updated_sort"] ?? 0);
        });

        return $tickets;
    }
}

if (!function_exists("adminControlShortText")) {
    function adminControlShortText($value, $maxLength = 90) {
        $text = trim(preg_replace('/\s+/', ' ', (string)$value));
        if ($text === "") return "";
        if (function_exists("mb_strlen") && function_exists("mb_substr")) {
            return mb_strlen($text) > $maxLength ? mb_substr($text, 0, $maxLength - 3) . "..." : $text;
        }
        return strlen($text) > $maxLength ? substr($text, 0, $maxLength - 3) . "..." : $text;
    }
}

if (!function_exists("adminControlSearchExtraColumns")) {
    function adminControlSearchExtraColumns($sourceKey) {
        $map = [
            "POUCH" => ["source_branch", "target_branch", "current_branch", "notes"],
            "DISPLAY" => ["display_code", "asset_type", "assigned_branch", "current_location", "remarks"],
            "HR" => ["ticket_no", "category", "title", "request_branch", "description", "employee_name", "submitted_by_email"],
            "JOBS" => ["job_no", "ticket_type", "request_branch", "staff_name", "concern_type", "source", "customer_name", "contact_no", "rr_no", "alliance_no", "lwf_from_no", "lwf_to_no", "item_category", "items_description", "job_services_breakdown", "jobs_description", "code_services", "goldsmith", "process_goldsmith", "billing_status", "audit_status", "final_status_white_copy", "invoice_no"],
            "BILLING" => ["ticket_no", "sender_branch", "receiver_department", "remarks", "prepared_by", "received_by"],
            "CARD" => ["ticket_no", "request_branch", "customer_name", "assisted_by", "buddy_by", "item_code", "terms_of_payment"],
            "CREATIVES" => ["request_no", "request_branch", "request_type", "request_title", "description", "requested_by", "approved_by", "received_by"],
            "AUDIT" => ["charge_no", "assigned_branch", "charge_type", "employee_name", "description", "remarks"],
            "AUDIT_ADJ" => ["adjustment_no", "transacting_branch", "reason_of_adjustment", "description", "remarks"],
            "HR_INV" => ["request_no", "target_department", "item_name", "description", "requested_by", "remarks"]
        ];

        return $map[$sourceKey] ?? [];
    }
}

if (!function_exists("adminControlSearchableColumns")) {
    function adminControlSearchableColumns($conn, $source) {
        $table = $source["table"] ?? "";
        $columns = ["id"];
        foreach (["code", "status", "branch", "title", "created", "updated", "due"] as $sourceField) {
            $column = trim((string)($source[$sourceField] ?? ""));
            if ($column !== "") $columns[] = $column;
        }
        foreach (adminControlSearchExtraColumns($source["key"] ?? "") as $column) {
            $columns[] = $column;
        }

        $clean = [];
        foreach (array_unique(array_filter($columns)) as $column) {
            if ($column === "id" || adminControlColumnExists($conn, $table, $column)) {
                $clean[] = $column;
            }
        }

        return $clean;
    }
}

if (!function_exists("adminControlSearchColumnLabel")) {
    function adminControlSearchColumnLabel($column) {
        $labels = [
            "id" => "ID",
            "job_no" => "Job No.",
            "pouch_code" => "Pouch No.",
            "display_code" => "Display No.",
            "ticket_no" => "Ticket No.",
            "request_no" => "Request No.",
            "charge_no" => "Charge No.",
            "adjustment_no" => "Adjustment No.",
            "customer_name" => "Customer",
            "contact_no" => "Contact",
            "rr_no" => "RR No.",
            "alliance_no" => "Alliance No.",
            "lwf_from_no" => "LWF From #",
            "lwf_to_no" => "LWF To #",
            "request_branch" => "Branch",
            "current_branch" => "Current Branch",
            "source_branch" => "Source Branch",
            "target_branch" => "Target Branch",
            "assigned_branch" => "Assigned Branch",
            "sender_branch" => "Sender Branch",
            "transacting_branch" => "Branch",
            "target_department" => "Department",
            "status" => "Status",
            "concern_type" => "Concern",
            "source" => "Source",
            "item_category" => "Item Category",
            "items_description" => "Item Description",
            "job_services_breakdown" => "Job Services",
            "jobs_description" => "Job Description",
            "code_services" => "Code Service",
            "goldsmith" => "Goldsmith",
            "process_goldsmith" => "Process Goldsmith",
            "billing_status" => "Billing",
            "audit_status" => "Audit",
            "final_status_white_copy" => "Final",
            "invoice_no" => "Invoice No.",
            "notes" => "Notes",
            "remarks" => "Remarks",
            "title" => "Title",
            "description" => "Description",
            "item_name" => "Item",
            "employee_name" => "Employee",
            "request_type" => "Request Type",
            "request_title" => "Request Title",
            "asset_type" => "Asset Type"
        ];

        return $labels[$column] ?? ucwords(str_replace("_", " ", $column));
    }
}

if (!function_exists("adminControlGlobalSearchFilters")) {
    function adminControlGlobalSearchFilters() {
        $filters = [
            "" => "All Modules",
            "JOBS" => "Jobs Ticketing",
            "BACKJOBS" => "BackJobs",
            "QUOTATIONS" => "Jobs Quotation"
        ];

        foreach (adminControlSources() as $source) {
            $key = $source["key"] ?? "";
            if ($key === "JOBS" || $key === "") continue;
            $filters[$key] = $source["module"];
        }

        return $filters;
    }
}

if (!function_exists("adminControlGlobalSearchSourceAllowed")) {
    function adminControlGlobalSearchSourceAllowed($source, $moduleFilter) {
        $moduleFilter = strtoupper(trim((string)$moduleFilter));
        if ($moduleFilter === "") return true;
        if ($moduleFilter === "BACKJOBS" || $moduleFilter === "JOBS" || $moduleFilter === "QUOTATIONS") {
            return ($source["key"] ?? "") === "JOBS";
        }
        return ($source["key"] ?? "") === $moduleFilter;
    }
}

if (!function_exists("adminControlGlobalSearch")) {
    function adminControlGlobalSearch($conn, $query, $moduleFilter = "", $limitPerSource = 35) {
        $query = trim(preg_replace('/\s+/', ' ', (string)$query));
        $moduleFilter = strtoupper(trim((string)$moduleFilter));
        $results = [];

        if (!$conn || $query === "" || strlen($query) < 2) {
            return $results;
        }

        $likeRaw = "%" . addcslashes($query, "\\%_") . "%";
        $like = mysqli_real_escape_string($conn, $likeRaw);
        $queryUpper = strtoupper($query);

        foreach (adminControlSources() as $source) {
            if (!adminControlGlobalSearchSourceAllowed($source, $moduleFilter)) continue;

            $table = $source["table"] ?? "";
            if (!adminControlTableExists($conn, $table)) continue;

            $searchColumns = adminControlSearchableColumns($conn, $source);
            if (count($searchColumns) === 0) continue;

            $select = [
                "id",
                adminControlFieldExpr($conn, $table, $source["code"], "code"),
                adminControlFieldExpr($conn, $table, $source["status"], "status", "UNKNOWN"),
                adminControlFieldExpr($conn, $table, $source["branch"] ?? "", "owner", "-"),
                adminControlFieldExpr($conn, $table, $source["title"] ?? "", "title", ""),
                adminControlFieldExpr($conn, $table, $source["created"] ?? "", "created_at"),
                adminControlFieldExpr($conn, $table, $source["updated"] ?? "", "updated_at"),
                adminControlFieldExpr($conn, $table, $source["due"] ?? "", "due_date")
            ];

            if (($source["key"] ?? "") === "JOBS") {
                $select[] = adminControlFieldExpr($conn, $table, "ticket_type", "ticket_type", "JOB");
            }

            $matchAliasMap = [];
            foreach ($searchColumns as $column) {
                if ($column === "id") continue;
                $alias = "match_" . preg_replace('/[^A-Za-z0-9_]/', '_', $column);
                if (isset($matchAliasMap[$alias])) continue;
                $select[] = "`" . str_replace("`", "``", $column) . "` AS `" . str_replace("`", "``", $alias) . "`";
                $matchAliasMap[$alias] = $column;
            }

            $whereParts = [];
            foreach ($searchColumns as $column) {
                if ($column === "id") {
                    $whereParts[] = "CAST(`id` AS CHAR) LIKE '$like' ESCAPE '\\\\'";
                    continue;
                }
                $whereParts[] = "CAST(`" . str_replace("`", "``", $column) . "` AS CHAR) LIKE '$like' ESCAPE '\\\\'";
            }

            $where = "(" . implode(" OR ", $whereParts) . ")";
            if (($source["key"] ?? "") === "JOBS") {
                $codeColumn = adminControlColumnExists($conn, $table, "job_no") ? "job_no" : ($source["code"] ?? "job_no");
                $hasTicketType = adminControlColumnExists($conn, $table, "ticket_type");
                if ($moduleFilter === "BACKJOBS") {
                    $typeWhere = $hasTicketType ? "(UPPER(`ticket_type`) = 'BACKJOB' OR `" . str_replace("`", "``", $codeColumn) . "` LIKE 'BJOB-%')" : "`" . str_replace("`", "``", $codeColumn) . "` LIKE 'BJOB-%'";
                    $where .= " AND " . $typeWhere;
                } elseif ($moduleFilter === "QUOTATIONS") {
                    $typeWhere = $hasTicketType ? "(UPPER(`ticket_type`) = 'QUOTATION' OR `" . str_replace("`", "``", $codeColumn) . "` LIKE 'QTN-%')" : "`" . str_replace("`", "``", $codeColumn) . "` LIKE 'QTN-%'";
                    $where .= " AND " . $typeWhere;
                } elseif ($moduleFilter === "JOBS") {
                    $typeWhere = $hasTicketType ? "((`ticket_type` IS NULL OR UPPER(`ticket_type`) NOT IN ('BACKJOB','QUOTATION')) AND `" . str_replace("`", "``", $codeColumn) . "` NOT LIKE 'BJOB-%' AND `" . str_replace("`", "``", $codeColumn) . "` NOT LIKE 'QTN-%')" : "(`" . str_replace("`", "``", $codeColumn) . "` NOT LIKE 'BJOB-%' AND `" . str_replace("`", "``", $codeColumn) . "` NOT LIKE 'QTN-%')";
                    $where .= " AND " . $typeWhere;
                }
            }

            $orderColumn = adminControlColumnExists($conn, $table, $source["updated"] ?? "") ? $source["updated"] : ($source["created"] ?? "id");
            $sql = "SELECT " . implode(", ", $select) . " FROM `" . str_replace("`", "``", $table) . "` WHERE $where ORDER BY `" . str_replace("`", "``", $orderColumn) . "` DESC LIMIT " . intval($limitPerSource);

            foreach (adminControlRows($conn, $sql) as $row) {
                $updated = $row["updated_at"] ?: $row["created_at"];
                $row["module"] = $source["module"];
                $row["department"] = $source["department"];
                if (($source["key"] ?? "") === "JOBS" && adminControlIsBackJobRow($row)) {
                    $row["module"] = "BackJobs";
                } elseif (($source["key"] ?? "") === "JOBS" && adminControlIsQuotationRow($row)) {
                    $row["module"] = "Jobs Quotation";
                }
                $row["source_key"] = $source["key"];
                $row["link"] = adminControlBuildLink($source, $row);
                $row["is_final"] = adminControlIsFinalStatus($row["status"] ?? "", $source["final"] ?? []);
                $row["age_label"] = adminControlAgeLabel($updated);
                $row["updated_sort"] = $updated ? strtotime($updated) : 0;
                $row["source"] = $source;

                $matches = [];
                $score = 0;
                $baseMatchFields = [
                    "code" => $row["code"] ?? "",
                    "status" => $row["status"] ?? "",
                    "owner" => $row["owner"] ?? "",
                    "title" => $row["title"] ?? "",
                    "due_date" => $row["due_date"] ?? ""
                ];

                foreach ($baseMatchFields as $field => $value) {
                    if (trim((string)$value) !== "" && stripos((string)$value, $query) !== false) {
                        $label = $field === "owner" ? "Owner / Branch" : adminControlSearchColumnLabel($field === "code" ? ($source["code"] ?? "code") : $field);
                        $matches[] = $label . ": " . adminControlShortText($value, 80);
                        $score += $field === "code" ? 70 : 15;
                    }
                }

                foreach ($matchAliasMap as $alias => $column) {
                    $value = $row[$alias] ?? "";
                    if (trim((string)$value) !== "" && stripos((string)$value, $query) !== false) {
                        $matches[] = adminControlSearchColumnLabel($column) . ": " . adminControlShortText($value, 80);
                        $score += in_array($column, [$source["code"] ?? "", "job_no", "pouch_code", "ticket_no", "request_no"], true) ? 60 : 12;
                    }
                }

                $codeUpper = strtoupper((string)($row["code"] ?? ""));
                if ($codeUpper === $queryUpper) {
                    $score += 1000;
                } elseif ($queryUpper !== "" && strpos($codeUpper, $queryUpper) === 0) {
                    $score += 800;
                } elseif ($queryUpper !== "" && strpos($codeUpper, $queryUpper) !== false) {
                    $score += 500;
                }

                $row["match_summary"] = implode(" | ", array_slice(array_values(array_unique($matches)), 0, 5));
                $row["search_score"] = $score;
                $results[] = $row;
            }
        }

        usort($results, function ($a, $b) {
            $scoreCompare = intval($b["search_score"] ?? 0) <=> intval($a["search_score"] ?? 0);
            if ($scoreCompare !== 0) return $scoreCompare;
            return intval($b["updated_sort"] ?? 0) <=> intval($a["updated_sort"] ?? 0);
        });

        return array_slice($results, 0, 120);
    }
}

if (!function_exists("adminControlDetectIssues")) {
    function adminControlDetectIssues($conn, $limit = 500) {
        $issues = [];
        $tickets = adminControlTicketRows($conn, 120);
        $now = time();

        foreach ($tickets as $ticket) {
            $source = $ticket["source"];
            $status = strtoupper(trim((string)($ticket["status"] ?? "")));
            $updatedTimestamp = !empty($ticket["updated_at"]) ? strtotime($ticket["updated_at"]) : strtotime($ticket["created_at"] ?? "");
            $ageDays = $updatedTimestamp ? floor(($now - $updatedTimestamp) / 86400) : 0;

            if (!$ticket["is_final"] && $ageDays >= 5) {
                $issues[] = [
                    "severity" => "HIGH",
                    "type" => "Stuck Workflow",
                    "message" => "No movement for " . intval($ageDays) . " days.",
                    "ticket" => $ticket
                ];
            } elseif (!$ticket["is_final"] && $ageDays >= 2) {
                $issues[] = [
                    "severity" => "MEDIUM",
                    "type" => "Needs Follow-up",
                    "message" => "No movement for " . intval($ageDays) . " days.",
                    "ticket" => $ticket
                ];
            }

            if (!empty($source["allowed"]) && !in_array($status, array_map("strtoupper", $source["allowed"]), true)) {
                $issues[] = [
                    "severity" => "HIGH",
                    "type" => "Invalid Status",
                    "message" => "Status is not in the expected list for this module.",
                    "ticket" => $ticket
                ];
            }

            if (!empty($ticket["due_date"]) && !$ticket["is_final"]) {
                $dueTimestamp = strtotime($ticket["due_date"]);
                if ($dueTimestamp && $dueTimestamp < strtotime(date("Y-m-d"))) {
                    $issues[] = [
                        "severity" => "HIGH",
                        "type" => "Overdue",
                        "message" => "Due date already passed: " . $ticket["due_date"] . ".",
                        "ticket" => $ticket
                    ];
                }
            }

            foreach (($source["files"] ?? []) as $fileColumn) {
                $field = "file_" . $fileColumn;
                $path = trim((string)($ticket[$field] ?? ""));
                if ($path !== "" && !is_file(adminControlResolvePath($path))) {
                    $issues[] = [
                        "severity" => "CRITICAL",
                        "type" => "Missing Uploaded File",
                        "message" => "Database has file path but file is missing: " . $fileColumn . ".",
                        "ticket" => $ticket
                    ];
                }
            }

            if (count($issues) >= $limit) break;
        }

        return array_slice($issues, 0, $limit);
    }
}

if (!function_exists("adminControlIssueKey")) {
    function adminControlIssueKey($issue) {
        $ticket = $issue["ticket"] ?? $issue;
        $parts = [
            $ticket["source_key"] ?? ($issue["source_key"] ?? ""),
            $ticket["code"] ?? ($issue["ticket_code"] ?? ""),
            $ticket["module"] ?? ($issue["module"] ?? ""),
            $issue["type"] ?? ($issue["issue_type"] ?? ""),
            $issue["message"] ?? ($issue["issue_message"] ?? "")
        ];

        return hash("sha256", strtoupper(implode("|", array_map("trim", array_map("strval", $parts)))));
    }
}

if (!function_exists("adminControlIssuePayload")) {
    function adminControlIssuePayload($issue) {
        $ticket = $issue["ticket"] ?? [];

        $payload = [
            "issue_type" => trim((string)($issue["type"] ?? "Issue")),
            "severity" => strtoupper(trim((string)($issue["severity"] ?? "INFO"))),
            "module" => trim((string)($ticket["module"] ?? ($issue["module"] ?? "-"))),
            "ticket_code" => trim((string)($ticket["code"] ?? ($issue["ticket_code"] ?? "-"))),
            "ticket_link" => trim((string)($ticket["link"] ?? ($issue["ticket_link"] ?? "#"))),
            "issue_message" => trim((string)($issue["message"] ?? ($issue["issue_message"] ?? "")))
        ];

        $payload["issue_key"] = adminControlIssueKey([
            "issue_type" => $payload["issue_type"],
            "severity" => $payload["severity"],
            "module" => $payload["module"],
            "ticket_code" => $payload["ticket_code"],
            "ticket_link" => $payload["ticket_link"],
            "issue_message" => $payload["issue_message"]
        ]);

        return $payload;
    }
}

if (!function_exists("adminControlIssuePayloadFromPost")) {
    function adminControlIssuePayloadFromPost($post) {
        $payload = [
            "issue_key" => trim((string)($post["issue_key"] ?? "")),
            "issue_type" => trim((string)($post["issue_type"] ?? "Issue")),
            "severity" => strtoupper(trim((string)($post["severity"] ?? "INFO"))),
            "module" => trim((string)($post["module"] ?? "-")),
            "ticket_code" => trim((string)($post["ticket_code"] ?? "-")),
            "ticket_link" => trim((string)($post["ticket_link"] ?? "#")),
            "issue_message" => trim((string)($post["issue_message"] ?? "")),
            "resolution_status" => strtoupper(trim((string)($post["resolution_status"] ?? "REVIEWED"))),
            "remarks" => trim((string)($post["resolution_remarks"] ?? ""))
        ];

        if (!in_array($payload["resolution_status"], ["REVIEWED", "FIXED", "NEEDS_ACTION"], true)) {
            $payload["resolution_status"] = "REVIEWED";
        }

        if ($payload["issue_key"] === "") {
            $payload["issue_key"] = adminControlIssueKey($payload);
        }

        return $payload;
    }
}

if (!function_exists("adminControlIssueHiddenFields")) {
    function adminControlIssueHiddenFields($issue) {
        $payload = adminControlIssuePayload($issue);
        $html = "";

        foreach ($payload as $name => $value) {
            $html .= '<input type="hidden" name="' . adminControlH($name) . '" value="' . adminControlH($value) . '">' . "\n";
        }

        return $html;
    }
}

if (!function_exists("adminControlEnsureIssueResolutionTable")) {
    function adminControlEnsureIssueResolutionTable($conn) {
        if (!$conn) return false;

        $sql = "CREATE TABLE IF NOT EXISTS admin_issue_resolutions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            issue_key VARCHAR(64) NOT NULL,
            issue_type VARCHAR(120) NOT NULL,
            severity VARCHAR(40) NOT NULL,
            module VARCHAR(120) NOT NULL,
            ticket_code VARCHAR(160) NOT NULL,
            ticket_link VARCHAR(255) NOT NULL,
            issue_message TEXT NULL,
            resolution_status VARCHAR(30) NOT NULL DEFAULT 'REVIEWED',
            remarks TEXT NULL,
            resolved_by_user_id INT NULL,
            resolved_by_name VARCHAR(160) NULL,
            resolved_by_email VARCHAR(180) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_issue_key (issue_key),
            KEY idx_created_at (created_at),
            KEY idx_status (resolution_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        return mysqli_query($conn, $sql) !== false;
    }
}

if (!function_exists("adminControlSaveIssueResolution")) {
    function adminControlSaveIssueResolution($conn, $payload) {
        if (!adminControlEnsureIssueResolutionTable($conn)) return false;

        $issueKey = trim((string)($payload["issue_key"] ?? ""));
        if ($issueKey === "") {
            $issueKey = adminControlIssueKey($payload);
        }

        $issueType = substr(trim((string)($payload["issue_type"] ?? "Issue")), 0, 120);
        $severity = substr(strtoupper(trim((string)($payload["severity"] ?? "INFO"))), 0, 40);
        $module = substr(trim((string)($payload["module"] ?? "-")), 0, 120);
        $ticketCode = substr(trim((string)($payload["ticket_code"] ?? "-")), 0, 160);
        $ticketLink = substr(trim((string)($payload["ticket_link"] ?? "#")), 0, 255);
        $issueMessage = trim((string)($payload["issue_message"] ?? ""));
        $resolutionStatus = strtoupper(trim((string)($payload["resolution_status"] ?? "REVIEWED")));
        $remarks = trim((string)($payload["remarks"] ?? ""));
        $userId = intval($_SESSION["user_id"] ?? 0);
        $userName = substr(trim((string)($_SESSION["full_name"] ?? "")), 0, 160);
        $userEmail = substr(trim((string)($_SESSION["email"] ?? "")), 0, 180);

        if (!in_array($resolutionStatus, ["REVIEWED", "FIXED", "NEEDS_ACTION"], true)) {
            $resolutionStatus = "REVIEWED";
        }

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO admin_issue_resolutions
             (issue_key, issue_type, severity, module, ticket_code, ticket_link, issue_message, resolution_status, remarks, resolved_by_user_id, resolved_by_name, resolved_by_email)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        if (!$stmt) return false;

        mysqli_stmt_bind_param(
            $stmt,
            "sssssssssiss",
            $issueKey,
            $issueType,
            $severity,
            $module,
            $ticketCode,
            $ticketLink,
            $issueMessage,
            $resolutionStatus,
            $remarks,
            $userId,
            $userName,
            $userEmail
        );

        return mysqli_stmt_execute($stmt);
    }
}

if (!function_exists("adminControlLatestIssueResolutions")) {
    function adminControlLatestIssueResolutions($conn) {
        if (!adminControlEnsureIssueResolutionTable($conn)) return [];

        $rows = adminControlRows(
            $conn,
            "SELECT r.*
             FROM admin_issue_resolutions r
             INNER JOIN (
                SELECT issue_key, MAX(id) AS latest_id
                FROM admin_issue_resolutions
                GROUP BY issue_key
             ) latest ON latest.latest_id = r.id
             ORDER BY r.updated_at DESC"
        );

        $map = [];
        foreach ($rows as $row) {
            $map[$row["issue_key"]] = $row;
        }

        return $map;
    }
}

if (!function_exists("adminControlRecentIssueResolutions")) {
    function adminControlRecentIssueResolutions($conn, $from = "", $to = "", $limit = 80) {
        if (!adminControlEnsureIssueResolutionTable($conn)) return [];

        $where = "1=1";
        if ($from !== "") {
            $where .= " AND DATE(created_at) >= '" . mysqli_real_escape_string($conn, $from) . "'";
        }
        if ($to !== "") {
            $where .= " AND DATE(created_at) <= '" . mysqli_real_escape_string($conn, $to) . "'";
        }

        return adminControlRows(
            $conn,
            "SELECT *
             FROM admin_issue_resolutions
             WHERE $where
             ORDER BY created_at DESC
             LIMIT " . intval($limit)
        );
    }
}

if (!function_exists("adminControlRecentActivity")) {
    function adminControlRecentActivity($conn, $limit = 80) {
        if (!adminControlTableExists($conn, "activity_logs")) return [];

        return adminControlRows(
            $conn,
            "SELECT module, action, reference_code, user_email, role, branch, details, created_at
             FROM activity_logs
             ORDER BY created_at DESC
             LIMIT " . intval($limit)
        );
    }
}

if (!function_exists("adminControlFileActivity")) {
    function adminControlFileActivity($conn, $limit = 50) {
        if (!adminControlTableExists($conn, "department_file_logs")) return [];

        return adminControlRows(
            $conn,
            "SELECT storage_scope, action, details, user_email, role, department, created_at
             FROM department_file_logs
             ORDER BY created_at DESC
             LIMIT " . intval($limit)
        );
    }
}

if (!function_exists("adminControlImportBatches")) {
    function adminControlImportBatches($conn, $limit = 60) {
        if (!adminControlTableExists($conn, "audit_import_batches")) return [];

        return adminControlRows(
            $conn,
            "SELECT *
             FROM audit_import_batches
             ORDER BY created_at DESC
             LIMIT " . intval($limit)
        );
    }
}

if (!function_exists("adminControlImportErrorRows")) {
    function adminControlImportErrorRows($conn, $limit = 80) {
        if (!adminControlTableExists($conn, "audit_import_rows")) return [];

        $join = adminControlTableExists($conn, "audit_import_batches")
            ? "LEFT JOIN audit_import_batches b ON b.id = r.batch_id"
            : "";
        $selectBatch = $join !== "" ? "b.original_file_name, b.import_type, b.status AS batch_status," : "'' AS original_file_name, '' AS import_type, '' AS batch_status,";

        return adminControlRows(
            $conn,
            "SELECT r.*, $selectBatch r.validation_status
             FROM audit_import_rows r
             $join
             WHERE r.validation_status = 'ERROR'
             ORDER BY r.created_at DESC
             LIMIT " . intval($limit)
        );
    }
}

if (!function_exists("adminControlDepartmentRows")) {
    function adminControlDepartmentRows($conn) {
        $tickets = adminControlTicketRows($conn, 250);
        $issues = adminControlDetectIssues($conn, 500);
        $rows = [];

        foreach (adminControlSources() as $source) {
            $key = $source["key"];
            $rows[$key] = [
                "department" => $source["department"],
                "module" => $source["module"],
                "active" => 0,
                "completed" => 0,
                "issues" => 0,
                "last_activity" => "-"
            ];
        }

        foreach ($tickets as $ticket) {
            $key = $ticket["source_key"];
            if (!isset($rows[$key])) continue;

            if ($ticket["is_final"]) {
                $rows[$key]["completed"]++;
            } else {
                $rows[$key]["active"]++;
            }

            $currentSort = $rows[$key]["last_sort"] ?? 0;
            if (($ticket["updated_sort"] ?? 0) > $currentSort) {
                $rows[$key]["last_sort"] = intval($ticket["updated_sort"]);
                $rows[$key]["last_activity"] = adminControlFormatDate($ticket["updated_at"] ?: $ticket["created_at"]);
            }
        }

        foreach ($issues as $issue) {
            $key = $issue["ticket"]["source_key"] ?? "";
            if (isset($rows[$key])) {
                $rows[$key]["issues"]++;
            }
        }

        return array_values($rows);
    }
}

if (!function_exists("adminControlRenderHeader")) {
    function adminControlRenderHeader($title, $subtitle) {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title><?php echo adminControlH($title); ?> | ORDESK</title>
            <link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
            <link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608">
            <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608">
            <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608">
            <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
            <link rel="manifest" href="assets/site.webmanifest?v=20260608">
            <meta name="theme-color" content="#075BCF">
            <style>
                * { box-sizing: border-box; font-family: "Segoe UI", Arial, sans-serif; }
                body { margin: 0; background: #f4f7fb; color: #172033; }
                .main { margin-left: 260px; min-height: 100vh; padding: 30px; }
                .page-header { background: #fff; border: 1px solid #dfe7f3; border-radius: 8px; padding: 24px 28px; margin-bottom: 18px; box-shadow: 0 10px 24px rgba(15,35,80,.07); display: flex; justify-content: space-between; gap: 18px; align-items: flex-start; }
                .page-header h1 { margin: 0 0 8px; color: #244a95; font-size: 30px; }
                .page-header p { margin: 0; color: #5f6f86; font-weight: 650; line-height: 1.45; }
                .admin-nav { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; }
                .admin-nav a, .btn { min-height: 40px; display: inline-flex; align-items: center; justify-content: center; padding: 10px 14px; border-radius: 8px; border: 1px solid #dbe7ff; background: #eef4ff; color: #244a95; text-decoration: none; font-weight: 850; }
                .admin-nav a.active, .btn-primary { background: #2f62c7; color: #fff; border-color: #2f62c7; }
                .btn-small { min-height: 34px; padding: 8px 10px; font-size: 12px; }
                .btn-success { background: #15803d; color: #fff; border-color: #15803d; }
                .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; margin-bottom: 18px; }
                .stat, .card { background: #fff; border: 1px solid #dfe7f3; border-radius: 8px; box-shadow: 0 10px 24px rgba(15,35,80,.07); }
                .stat { padding: 18px; }
                .stat span { display: block; color: #5f6f86; font-weight: 850; margin-bottom: 8px; }
                .stat strong { color: #244a95; font-size: 30px; }
                .card { padding: 20px; margin-bottom: 18px; overflow-x: auto; }
                .card h2 { margin: 0 0 14px; color: #244a95; font-size: 20px; }
                .muted { color: #5f6f86; font-weight: 650; }
                .section-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 14px; }
                .section-head h2 { margin: 0 0 6px; }
                .section-head p { margin: 0; line-height: 1.4; }
                .filter-card { overflow: visible; }
                .global-search-form { display: grid; grid-template-columns: minmax(280px, 1.4fr) minmax(190px, .75fr) auto; gap: 14px; align-items: end; }
                .global-search-form label { display: block; color: #0b2453; font-size: 12px; font-weight: 900; margin-bottom: 6px; }
                .global-search-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
                .match-summary { margin-top: 7px; color: #5f6f86; font-size: 12px; font-weight: 700; line-height: 1.35; }
                .issue-filter-form { display: grid; grid-template-columns: minmax(260px, 1.4fr) minmax(160px, .75fr) minmax(180px, .85fr) auto; gap: 14px; align-items: end; }
                .issue-filter-form label { display: block; color: #0b2453; font-size: 12px; font-weight: 900; margin-bottom: 6px; }
                .filter-actions { display: flex; gap: 10px; align-items: center; }
                .filter-actions .btn { min-width: 110px; }
                .filter-chips { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; padding-top: 14px; border-top: 1px solid #edf2f8; }
                table { width: 100%; border-collapse: collapse; min-width: 900px; }
                th { background: #eaf2ff; color: #123f8c; text-align: left; padding: 12px; font-size: 12px; text-transform: uppercase; white-space: nowrap; word-break: normal; }
                td { padding: 12px; border-bottom: 1px solid #edf2f8; vertical-align: top; color: #26354d; }
                tr:last-child td { border-bottom: 0; }
                input, textarea, select { width: 100%; border: 1px solid #d5dce8; border-radius: 8px; padding: 9px 10px; outline: none; background: #fff; color: #172033; }
                input:focus, textarea:focus, select:focus { border-color: #2f62c7; box-shadow: 0 0 0 3px rgba(47,98,199,.12); }
                .pill { display: inline-flex; align-items: center; justify-content: center; min-height: 28px; padding: 5px 10px; border-radius: 999px; font-size: 12px; font-weight: 900; white-space: nowrap; }
                .success { background: #dcfce7; color: #027a48; }
                .warning { background: #fff4dd; color: #9a4a00; }
                .danger { background: #fee2e2; color: #b42318; }
                .info { background: #eef4ff; color: #244a95; }
                .neutral { background: #f1f5f9; color: #475569; }
                .alert { border-radius: 8px; padding: 13px 16px; margin: 0 0 18px; font-weight: 850; border: 1px solid transparent; }
                .alert-success { background: #e8f8ed; color: #147a32; border-color: #bfe8ca; }
                .alert-error { background: #ffe5e5; color: #b00020; border-color: #ffcaca; }
                .issue-table { min-width: 1080px; table-layout: auto; }
                .issue-table td { line-height: 1.38; }
                .issue-table strong { color: #0b2453; }
                .issue-details { min-width: 270px; }
                .issue-record { min-width: 250px; }
                .issue-timeline { min-width: 220px; }
                .issue-meta { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
                .issue-label { display: block; margin-top: 8px; color: #5f6f86; font-size: 11px; font-weight: 900; text-transform: uppercase; }
                .issue-actions { min-width: 330px; }
                .issue-action-row { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
                .issue-form { display: grid; grid-template-columns: 1fr auto auto; gap: 8px; align-items: center; }
                .issue-form input[type="text"] { min-height: 34px; font-size: 12px; }
                details.log-details { padding: 0; overflow: hidden; }
                details.log-details > summary { list-style: none; cursor: pointer; display: flex; justify-content: space-between; align-items: center; gap: 14px; padding: 20px; }
                details.log-details > summary::-webkit-details-marker { display: none; }
                details.log-details > summary h2 { margin: 0 0 6px; }
                details.log-details > summary p { margin: 0; }
                details.log-details > summary::after { content: "Open"; background: #eef4ff; color: #244a95; border: 1px solid #dbe7ff; border-radius: 999px; padding: 8px 12px; font-size: 12px; font-weight: 900; white-space: nowrap; }
                details.log-details[open] > summary::after { content: "Hide"; }
                details.log-details > table { margin: 0 20px 20px; width: calc(100% - 40px); }
                .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
                .empty { padding: 22px; text-align: center; color: #5f6f86; font-weight: 850; }
                .code { color: #0b2453; font-weight: 900; overflow-wrap: anywhere; }
                @media (max-width: 1100px) { .stats, .grid-2, .issue-filter-form, .global-search-form { grid-template-columns: 1fr 1fr; } .filter-actions, .global-search-actions { grid-column: 1 / -1; } }
                @media (max-width: 760px) { .main { margin-left: 0; padding: 18px; } .page-header, .stats, .grid-2, .issue-filter-form, .global-search-form { display: grid; grid-template-columns: 1fr; } .issue-form { grid-template-columns: 1fr; } .filter-actions, .global-search-actions { display: grid; grid-template-columns: 1fr; } table { min-width: 760px; } }
            </style>
        </head>
        <body>
        <?php include __DIR__ . "/../sidebar.php"; ?>
        <div class="main">
            <div class="page-header">
                <div>
                    <h1><?php echo adminControlH($title); ?></h1>
                    <p><?php echo adminControlH($subtitle); ?></p>
                </div>
                <a class="btn btn-primary" href="admin_issue_center.php">Open Issue Center</a>
            </div>
            <nav class="admin-nav">
                <a href="admin_control_overview.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_control_overview.php" ? "active" : ""; ?>">System Overview</a>
                <a href="admin_global_search.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_global_search.php" ? "active" : ""; ?>">Global Search</a>
                <a href="admin_data_cleanup.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_data_cleanup.php" ? "active" : ""; ?>">Data Cleanup</a>
                <a href="admin_issue_center.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_issue_center.php" ? "active" : ""; ?>">Issue Center</a>
                <a href="admin_ticket_monitor.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_ticket_monitor.php" ? "active" : ""; ?>">Ticket Monitor</a>
                <a href="admin_user_activity.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_user_activity.php" ? "active" : ""; ?>">User Activity</a>
                <a href="file_access_logs.php">File Access Logs</a>
                <a href="admin_department_overview.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_department_overview.php" ? "active" : ""; ?>">Department Overview</a>
                <a href="admin_import_error_logs.php" class="<?php echo basename($_SERVER["PHP_SELF"]) === "admin_import_error_logs.php" ? "active" : ""; ?>">Import / Error Logs</a>
                <a href="system_check.php">System Check</a>
            </nav>
        <?php
    }
}

if (!function_exists("adminControlRenderFooter")) {
    function adminControlRenderFooter() {
        echo "</div></body></html>";
    }
}
?>
