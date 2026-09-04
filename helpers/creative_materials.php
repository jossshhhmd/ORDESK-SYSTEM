<?php
/*
Creative Materials Inventory helpers.
- Used inside Department Storage for Creatives seasonal/department materials
- Quantity movement is tracked separately from secure file storage
*/

if (!function_exists("creativeMaterialsBranches")) {
    function creativeMaterialsBranches() {
        return ["OFAR", "OGAL", "OBIC", "OMOA", "ORMI", "OMEG"];
    }
}

if (!function_exists("creativeMaterialsCanManage")) {
    function creativeMaterialsCanManage($role, $department) {
        $role = strtoupper((string)$role);
        $department = strtoupper((string)$department);

        return $role === "ADMIN" ||
            (($role === "STAFF" || $role === "MANAGER") &&
                in_array($department, ["CREATIVES / MARKETING", "CREATIVE MARKETING / ONLINE"], true));
    }
}

if (!function_exists("creativeMaterialsCanAccess")) {
    function creativeMaterialsCanAccess($role, $department, $branch) {
        $role = strtoupper((string)$role);
        $branch = strtoupper((string)$branch);

        return creativeMaterialsCanManage($role, $department) || ($role === "RETAIL" && $branch !== "");
    }
}

if (!function_exists("creativeMaterialsBindParams")) {
    function creativeMaterialsBindParams($stmt, $types, &$params) {
        if ($types === "") {
            return true;
        }

        $bindValues = [$types];
        foreach ($params as $key => &$value) {
            $bindValues[] = &$value;
        }

        return mysqli_stmt_bind_param($stmt, ...$bindValues);
    }
}

if (!function_exists("creativeMaterialsRows")) {
    function creativeMaterialsRows($conn, $sql, $types = "", ...$params) {
        $rows = [];
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return $rows;
        }

        if ($types !== "") {
            creativeMaterialsBindParams($stmt, $types, $params);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}

if (!function_exists("creativeMaterialsCount")) {
    function creativeMaterialsCount($conn, $sql, $types = "", ...$params) {
        $rows = creativeMaterialsRows($conn, $sql, $types, ...$params);
        return intval($rows[0]["total"] ?? 0);
    }
}

if (!function_exists("creativeMaterialsColumnExists")) {
    function creativeMaterialsColumnExists($conn, $tableName, $columnName) {
        $safeTable = mysqli_real_escape_string($conn, $tableName);
        $safeColumn = mysqli_real_escape_string($conn, $columnName);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `$safeTable` LIKE '$safeColumn'");

        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists("creativeMaterialsEnsureColumns")) {
    function creativeMaterialsEnsureColumns($conn, $tableName, $columns) {
        foreach ($columns as $columnName => $definition) {
            if (!creativeMaterialsColumnExists($conn, $tableName, $columnName)) {
                mysqli_query($conn, "ALTER TABLE `$tableName` ADD COLUMN `$columnName` $definition");
            }
        }
    }
}

if (!function_exists("creativeMaterialsEnsureTables")) {
    function creativeMaterialsEnsureTables($conn) {
        mysqli_query($conn, "
            CREATE TABLE IF NOT EXISTS creative_material_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                item_code VARCHAR(60) NOT NULL UNIQUE,
                item_name VARCHAR(180) NOT NULL,
                category VARCHAR(120) NULL,
                season VARCHAR(80) NULL,
                unit VARCHAR(40) NOT NULL DEFAULT 'pcs',
                description TEXT NULL,
                central_qty INT NOT NULL DEFAULT 0,
                status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
                proof_original_name VARCHAR(255) NULL,
                proof_stored_name VARCHAR(255) NULL,
                proof_stored_path VARCHAR(500) NULL,
                proof_mime_type VARCHAR(120) NULL,
                proof_file_size INT NOT NULL DEFAULT 0,
                created_by INT NULL,
                created_by_email VARCHAR(150) NULL,
                updated_by INT NULL,
                updated_by_email VARCHAR(150) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_status (status),
                INDEX idx_category (category),
                INDEX idx_season (season)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        mysqli_query($conn, "
            CREATE TABLE IF NOT EXISTS creative_material_dispatches (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dispatch_no VARCHAR(70) NOT NULL UNIQUE,
                item_id INT NOT NULL,
                target_branch VARCHAR(50) NOT NULL,
                quantity INT NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'FOR_BRANCH_RECEIVE',
                dispatch_notes TEXT NULL,
                dispatch_proof_original_name VARCHAR(255) NULL,
                dispatch_proof_stored_name VARCHAR(255) NULL,
                dispatch_proof_stored_path VARCHAR(500) NULL,
                dispatch_proof_mime_type VARCHAR(120) NULL,
                dispatch_proof_file_size INT NOT NULL DEFAULT 0,
                branch_receive_remarks TEXT NULL,
                branch_receive_proof_original_name VARCHAR(255) NULL,
                branch_receive_proof_stored_name VARCHAR(255) NULL,
                branch_receive_proof_stored_path VARCHAR(500) NULL,
                branch_receive_proof_mime_type VARCHAR(120) NULL,
                branch_receive_proof_file_size INT NOT NULL DEFAULT 0,
                branch_received_by INT NULL,
                branch_received_by_email VARCHAR(150) NULL,
                branch_received_at DATETIME NULL,
                return_notes TEXT NULL,
                return_proof_original_name VARCHAR(255) NULL,
                return_proof_stored_name VARCHAR(255) NULL,
                return_proof_stored_path VARCHAR(500) NULL,
                return_proof_mime_type VARCHAR(120) NULL,
                return_proof_file_size INT NOT NULL DEFAULT 0,
                return_requested_by INT NULL,
                return_requested_by_email VARCHAR(150) NULL,
                return_requested_at DATETIME NULL,
                return_receive_proof_original_name VARCHAR(255) NULL,
                return_receive_proof_stored_name VARCHAR(255) NULL,
                return_receive_proof_stored_path VARCHAR(500) NULL,
                return_receive_proof_mime_type VARCHAR(120) NULL,
                return_receive_proof_file_size INT NOT NULL DEFAULT 0,
                return_received_by INT NULL,
                return_received_by_email VARCHAR(150) NULL,
                return_received_at DATETIME NULL,
                created_by INT NULL,
                created_by_email VARCHAR(150) NULL,
                cancelled_by INT NULL,
                cancelled_by_email VARCHAR(150) NULL,
                cancelled_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_item_id (item_id),
                INDEX idx_target_branch (target_branch),
                INDEX idx_status (status),
                INDEX idx_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        mysqli_query($conn, "
            CREATE TABLE IF NOT EXISTS creative_material_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                item_id INT NULL,
                dispatch_id INT NULL,
                action VARCHAR(80) NOT NULL,
                details TEXT NULL,
                branch VARCHAR(50) NULL,
                user_id INT NULL,
                user_email VARCHAR(150) NULL,
                role VARCHAR(50) NULL,
                department VARCHAR(120) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_item_id (item_id),
                INDEX idx_dispatch_id (dispatch_id),
                INDEX idx_action (action),
                INDEX idx_branch (branch),
                INDEX idx_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        creativeMaterialsEnsureColumns($conn, "creative_material_items", [
            "proof_original_name" => "VARCHAR(255) NULL AFTER status",
            "proof_stored_name" => "VARCHAR(255) NULL AFTER proof_original_name",
            "proof_stored_path" => "VARCHAR(500) NULL AFTER proof_stored_name",
            "proof_mime_type" => "VARCHAR(120) NULL AFTER proof_stored_path",
            "proof_file_size" => "INT NOT NULL DEFAULT 0 AFTER proof_mime_type"
        ]);

        creativeMaterialsEnsureColumns($conn, "creative_material_dispatches", [
            "dispatch_proof_original_name" => "VARCHAR(255) NULL AFTER dispatch_notes",
            "dispatch_proof_stored_name" => "VARCHAR(255) NULL AFTER dispatch_proof_original_name",
            "dispatch_proof_stored_path" => "VARCHAR(500) NULL AFTER dispatch_proof_stored_name",
            "dispatch_proof_mime_type" => "VARCHAR(120) NULL AFTER dispatch_proof_stored_path",
            "dispatch_proof_file_size" => "INT NOT NULL DEFAULT 0 AFTER dispatch_proof_mime_type",
            "branch_receive_proof_original_name" => "VARCHAR(255) NULL AFTER branch_receive_remarks",
            "branch_receive_proof_stored_name" => "VARCHAR(255) NULL AFTER branch_receive_proof_original_name",
            "branch_receive_proof_stored_path" => "VARCHAR(500) NULL AFTER branch_receive_proof_stored_name",
            "branch_receive_proof_mime_type" => "VARCHAR(120) NULL AFTER branch_receive_proof_stored_path",
            "branch_receive_proof_file_size" => "INT NOT NULL DEFAULT 0 AFTER branch_receive_proof_mime_type",
            "return_proof_original_name" => "VARCHAR(255) NULL AFTER return_notes",
            "return_proof_stored_name" => "VARCHAR(255) NULL AFTER return_proof_original_name",
            "return_proof_stored_path" => "VARCHAR(500) NULL AFTER return_proof_stored_name",
            "return_proof_mime_type" => "VARCHAR(120) NULL AFTER return_proof_stored_path",
            "return_proof_file_size" => "INT NOT NULL DEFAULT 0 AFTER return_proof_mime_type",
            "return_receive_proof_original_name" => "VARCHAR(255) NULL AFTER return_requested_at",
            "return_receive_proof_stored_name" => "VARCHAR(255) NULL AFTER return_receive_proof_original_name",
            "return_receive_proof_stored_path" => "VARCHAR(500) NULL AFTER return_receive_proof_stored_name",
            "return_receive_proof_mime_type" => "VARCHAR(120) NULL AFTER return_receive_proof_stored_path",
            "return_receive_proof_file_size" => "INT NOT NULL DEFAULT 0 AFTER return_receive_proof_mime_type"
        ]);
    }
}

if (!function_exists("creativeMaterialsLog")) {
    function creativeMaterialsLog($conn, $itemId, $dispatchId, $action, $details, $branch, $userId, $email, $role, $department) {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO creative_material_logs
             (item_id, dispatch_id, action, details, branch, user_id, user_email, role, department)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        if (!$stmt) {
            return;
        }

        $itemId = $itemId > 0 ? intval($itemId) : null;
        $dispatchId = $dispatchId > 0 ? intval($dispatchId) : null;
        mysqli_stmt_bind_param($stmt, "iisssisss", $itemId, $dispatchId, $action, $details, $branch, $userId, $email, $role, $department);
        mysqli_stmt_execute($stmt);
    }
}

if (!function_exists("creativeMaterialsCode")) {
    function creativeMaterialsCode($prefix) {
        return $prefix . "-" . date("Ymd-His") . "-" . strtoupper(bin2hex(random_bytes(2)));
    }
}

if (!function_exists("creativeMaterialsProofDir")) {
    function creativeMaterialsProofDir() {
        return __DIR__ . "/../private_storage/CREATIVE_MATERIALS";
    }
}

if (!function_exists("creativeMaterialsEnsureProofDir")) {
    function creativeMaterialsEnsureProofDir() {
        $dir = creativeMaterialsProofDir();
        ordesk_ensure_upload_dir($dir);

        $denyFile = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR . ".htaccess";
        @file_put_contents($denyFile, "Options -Indexes\nRequire all denied\n<FilesMatch \".*\">\n    Require all denied\n</FilesMatch>\n", LOCK_EX);

        return $dir;
    }
}

if (!function_exists("creativeMaterialsSaveProof")) {
    function creativeMaterialsSaveProof($fieldName, $label) {
        if (empty($_FILES[$fieldName]) || trim((string)($_FILES[$fieldName]["name"] ?? "")) === "") {
            return null;
        }

        $fileInfo = ordesk_validate_uploaded_file(
            $_FILES[$fieldName]["tmp_name"],
            $_FILES[$fieldName]["name"],
            $_FILES[$fieldName]["size"],
            $_FILES[$fieldName]["error"],
            $label
        );

        if (!$fileInfo) {
            return null;
        }

        $dir = creativeMaterialsEnsureProofDir();
        $storedName = "CMAT-" . date("YmdHis") . "-" . bin2hex(random_bytes(6)) . "." . $fileInfo["extension"];
        $targetPath = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($_FILES[$fieldName]["tmp_name"], $targetPath)) {
            throw new Exception("Failed to save " . strtolower($label) . ".");
        }

        return [
            "original_name" => $fileInfo["original_name"],
            "stored_name" => $storedName,
            "stored_path" => "CREATIVE_MATERIALS/" . $storedName,
            "mime_type" => $fileInfo["mime"],
            "file_size" => intval($fileInfo["size"])
        ];
    }
}

if (!function_exists("creativeMaterialsProofType")) {
    function creativeMaterialsProofType($mimeType, $originalName) {
        $mime = strtolower(trim((string)$mimeType));
        $extension = strtolower(pathinfo((string)$originalName, PATHINFO_EXTENSION));

        if (strpos($mime, "image/") === 0 || in_array($extension, ["jpg", "jpeg", "png", "webp"], true)) {
            return "image";
        }

        if (in_array($mime, ["application/pdf", "application/x-pdf"], true) || $extension === "pdf") {
            return "pdf";
        }

        return "";
    }
}

if (!function_exists("creativeMaterialsStatusLabel")) {
    function creativeMaterialsStatusLabel($status) {
        $labels = [
            "FOR_BRANCH_RECEIVE" => "For Branch Receive",
            "BRANCH_RECEIVED" => "Branch Received",
            "FOR_RETURN" => "For Return",
            "RETURNED_TO_CREATIVES" => "Returned to Creatives",
            "CANCELLED" => "Cancelled",
            "ACTIVE" => "Active"
        ];

        return $labels[$status] ?? ucwords(strtolower(str_replace("_", " ", (string)$status)));
    }
}

if (!function_exists("creativeMaterialsPillClass")) {
    function creativeMaterialsPillClass($status) {
        if (in_array($status, ["ACTIVE", "BRANCH_RECEIVED", "RETURNED_TO_CREATIVES"], true)) return "green";
        if (in_array($status, ["FOR_BRANCH_RECEIVE"], true)) return "blue";
        if (in_array($status, ["FOR_RETURN"], true)) return "orange";
        return "gray";
    }
}

if (!function_exists("creativeMaterialsFindItemForUpdate")) {
    function creativeMaterialsFindItemForUpdate($conn, $itemId) {
        $rows = creativeMaterialsRows(
            $conn,
            "SELECT * FROM creative_material_items WHERE id = ? AND status = 'ACTIVE' LIMIT 1 FOR UPDATE",
            "i",
            $itemId
        );

        return $rows[0] ?? null;
    }
}

if (!function_exists("creativeMaterialsHandlePost")) {
    function creativeMaterialsHandlePost($conn, $action, $role, $department, $branch, $userId, $email) {
        $role = strtoupper((string)$role);
        $department = strtoupper((string)$department);
        $branch = strtoupper((string)$branch);
        $canManage = creativeMaterialsCanManage($role, $department);
        $isBranch = $role === "RETAIL" && $branch !== "";
        $branches = creativeMaterialsBranches();

        if (!creativeMaterialsCanAccess($role, $department, $branch)) {
            storageFlash("error", "You are not allowed to access Creatives materials inventory.");
            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_create") {
            if (!$canManage) {
                storageFlash("error", "Only Creatives can add materials.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $itemName = trim($_POST["item_name"] ?? "");
            $category = trim($_POST["material_category"] ?? "");
            $season = trim($_POST["season"] ?? "");
            $unit = trim($_POST["unit"] ?? "pcs");
            $quantity = intval($_POST["quantity"] ?? 0);
            $description = trim($_POST["description"] ?? "");

            if ($itemName === "" || $quantity < 0) {
                storageFlash("error", "Please enter material name and valid quantity.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            if ($unit === "") {
                $unit = "pcs";
            }

            $proof = creativeMaterialsSaveProof("material_proof", "Material proof");
            $proofOriginal = $proof["original_name"] ?? null;
            $proofStoredName = $proof["stored_name"] ?? null;
            $proofStoredPath = $proof["stored_path"] ?? null;
            $proofMimeType = $proof["mime_type"] ?? null;
            $proofFileSize = intval($proof["file_size"] ?? 0);

            $itemCode = creativeMaterialsCode("MAT");
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO creative_material_items
                 (item_code, item_name, category, season, unit, description, central_qty,
                  proof_original_name, proof_stored_name, proof_stored_path, proof_mime_type, proof_file_size,
                  created_by, created_by_email, updated_by, updated_by_email)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $stmt,
                "ssssssissssiisis",
                $itemCode,
                $itemName,
                $category,
                $season,
                $unit,
                $description,
                $quantity,
                $proofOriginal,
                $proofStoredName,
                $proofStoredPath,
                $proofMimeType,
                $proofFileSize,
                $userId,
                $email,
                $userId,
                $email
            );

            if (mysqli_stmt_execute($stmt)) {
                $itemId = intval(mysqli_insert_id($conn));
                creativeMaterialsLog($conn, $itemId, 0, "CREATE_MATERIAL", $itemName . " created with " . $quantity . " " . $unit . ($proof ? " / Proof attached." : "."), "", $userId, $email, $role, $department);
                storageFlash("success", "Material added to Creatives inventory.");
            } else {
                storageFlash("error", "Failed to add material.");
            }

            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_stock_in") {
            if (!$canManage) {
                storageFlash("error", "Only Creatives can add stock.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $itemId = intval($_POST["item_id"] ?? 0);
            $quantity = intval($_POST["quantity"] ?? 0);
            $notes = trim($_POST["notes"] ?? "");

            if ($itemId <= 0 || $quantity <= 0) {
                storageFlash("error", "Please select material and valid stock quantity.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            mysqli_begin_transaction($conn);
            try {
                $item = creativeMaterialsFindItemForUpdate($conn, $itemId);
                if (!$item) {
                    throw new Exception("Material not found.");
                }

                $stmt = mysqli_prepare($conn, "UPDATE creative_material_items SET central_qty = central_qty + ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "iisi", $quantity, $userId, $email, $itemId);
                mysqli_stmt_execute($stmt);

                $details = "Stock in: +" . $quantity . " " . ($item["unit"] ?? "pcs") . ". " . $notes;
                creativeMaterialsLog($conn, $itemId, 0, "STOCK_IN", trim($details), "", $userId, $email, $role, $department);
                mysqli_commit($conn);
                storageFlash("success", "Stock added.");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                storageFlash("error", $e->getMessage());
            }

            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_delete_item") {
            if (!$canManage) {
                storageFlash("error", "Only Creatives can delete materials.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $itemId = intval($_POST["item_id"] ?? 0);
            if ($itemId <= 0) {
                storageFlash("error", "Material not found.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            mysqli_begin_transaction($conn);
            try {
                $item = creativeMaterialsFindItemForUpdate($conn, $itemId);
                if (!$item) {
                    throw new Exception("Material not found or already deleted.");
                }

                $activeMovements = creativeMaterialsCount(
                    $conn,
                    "SELECT COUNT(*) AS total
                     FROM creative_material_dispatches
                     WHERE item_id = ?
                       AND status IN ('FOR_BRANCH_RECEIVE', 'BRANCH_RECEIVED', 'FOR_RETURN')",
                    "i",
                    $itemId
                );

                if ($activeMovements > 0) {
                    throw new Exception("Cannot delete this material while it has active branch movement, pending receive, or pending return.");
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE creative_material_items
                     SET status = 'DELETED', updated_by = ?, updated_by_email = ?
                     WHERE id = ? AND status = 'ACTIVE'"
                );
                mysqli_stmt_bind_param($stmt, "isi", $userId, $email, $itemId);
                mysqli_stmt_execute($stmt);

                creativeMaterialsLog($conn, $itemId, 0, "DELETE_MATERIAL", ($item["item_name"] ?? "Material") . " deleted from active inventory.", "", $userId, $email, $role, $department);
                mysqli_commit($conn);
                storageFlash("success", "Material deleted from active inventory.");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                storageFlash("error", $e->getMessage());
            }

            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_dispatch") {
            if (!$canManage) {
                storageFlash("error", "Only Creatives can dispatch materials.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $itemId = intval($_POST["item_id"] ?? 0);
            $targetBranch = strtoupper(trim($_POST["target_branch"] ?? ""));
            $quantity = intval($_POST["quantity"] ?? 0);
            $notes = trim($_POST["notes"] ?? "");

            if ($itemId <= 0 || !in_array($targetBranch, $branches, true) || $quantity <= 0) {
                storageFlash("error", "Please select material, branch, and valid quantity.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $proof = creativeMaterialsSaveProof("dispatch_proof", "Dispatch proof");
            $proofOriginal = $proof["original_name"] ?? null;
            $proofStoredName = $proof["stored_name"] ?? null;
            $proofStoredPath = $proof["stored_path"] ?? null;
            $proofMimeType = $proof["mime_type"] ?? null;
            $proofFileSize = intval($proof["file_size"] ?? 0);

            mysqli_begin_transaction($conn);
            try {
                $item = creativeMaterialsFindItemForUpdate($conn, $itemId);
                if (!$item) {
                    throw new Exception("Material not found.");
                }

                if (intval($item["central_qty"]) < $quantity) {
                    throw new Exception("Not enough available stock for dispatch.");
                }

                $dispatchNo = creativeMaterialsCode("CM-DSP");
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO creative_material_dispatches
                     (dispatch_no, item_id, target_branch, quantity, status, dispatch_notes,
                      dispatch_proof_original_name, dispatch_proof_stored_name, dispatch_proof_stored_path, dispatch_proof_mime_type, dispatch_proof_file_size,
                      created_by, created_by_email)
                     VALUES (?, ?, ?, ?, 'FOR_BRANCH_RECEIVE', ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmt, "sisisssssiis", $dispatchNo, $itemId, $targetBranch, $quantity, $notes, $proofOriginal, $proofStoredName, $proofStoredPath, $proofMimeType, $proofFileSize, $userId, $email);
                mysqli_stmt_execute($stmt);
                $dispatchId = intval(mysqli_insert_id($conn));

                $stmt = mysqli_prepare($conn, "UPDATE creative_material_items SET central_qty = central_qty - ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "iisi", $quantity, $userId, $email, $itemId);
                mysqli_stmt_execute($stmt);

                creativeMaterialsLog($conn, $itemId, $dispatchId, "DISPATCH_TO_BRANCH", "Dispatched " . $quantity . " " . ($item["unit"] ?? "pcs") . " to " . $targetBranch . ($proof ? " / Proof attached." : "."), $targetBranch, $userId, $email, $role, $department);
                mysqli_commit($conn);
                storageFlash("success", "Material dispatched to branch for receive.");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                storageFlash("error", $e->getMessage());
            }

            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_receive") {
            if (!$isBranch) {
                storageFlash("error", "Only branch users can receive dispatched materials.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $dispatchId = intval($_POST["dispatch_id"] ?? 0);
            $remarks = trim($_POST["remarks"] ?? "");
            $proof = creativeMaterialsSaveProof("receive_proof", "Receive proof");
            $proofOriginal = $proof["original_name"] ?? null;
            $proofStoredName = $proof["stored_name"] ?? null;
            $proofStoredPath = $proof["stored_path"] ?? null;
            $proofMimeType = $proof["mime_type"] ?? null;
            $proofFileSize = intval($proof["file_size"] ?? 0);
            $rows = creativeMaterialsRows(
                $conn,
                "SELECT d.*, i.item_name, i.unit FROM creative_material_dispatches d
                 INNER JOIN creative_material_items i ON i.id = d.item_id
                 WHERE d.id = ? AND d.target_branch = ? AND d.status = 'FOR_BRANCH_RECEIVE'
                 LIMIT 1",
                "is",
                $dispatchId,
                $branch
            );
            $dispatch = $rows[0] ?? null;

            if (!$dispatch) {
                storageFlash("error", "Dispatch not found or already received.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE creative_material_dispatches
                 SET status = 'BRANCH_RECEIVED',
                     branch_receive_remarks = ?,
                     branch_receive_proof_original_name = ?,
                     branch_receive_proof_stored_name = ?,
                     branch_receive_proof_stored_path = ?,
                     branch_receive_proof_mime_type = ?,
                     branch_receive_proof_file_size = ?,
                     branch_received_by = ?,
                     branch_received_by_email = ?,
                     branch_received_at = NOW()
                 WHERE id = ? AND target_branch = ? AND status = 'FOR_BRANCH_RECEIVE'"
            );
            mysqli_stmt_bind_param($stmt, "sssssiisis", $remarks, $proofOriginal, $proofStoredName, $proofStoredPath, $proofMimeType, $proofFileSize, $userId, $email, $dispatchId, $branch);
            mysqli_stmt_execute($stmt);

            creativeMaterialsLog($conn, intval($dispatch["item_id"]), $dispatchId, "BRANCH_RECEIVE", $branch . " received " . intval($dispatch["quantity"]) . " " . ($dispatch["unit"] ?? "pcs") . ($proof ? " / Proof attached." : "."), $branch, $userId, $email, $role, $department);
            storageFlash("success", "Material received by branch.");
            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_request_return") {
            if (!$isBranch) {
                storageFlash("error", "Only branch users can request material return.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $dispatchId = intval($_POST["dispatch_id"] ?? 0);
            $notes = trim($_POST["return_notes"] ?? "");
            $proof = creativeMaterialsSaveProof("return_proof", "Return proof");
            $proofOriginal = $proof["original_name"] ?? null;
            $proofStoredName = $proof["stored_name"] ?? null;
            $proofStoredPath = $proof["stored_path"] ?? null;
            $proofMimeType = $proof["mime_type"] ?? null;
            $proofFileSize = intval($proof["file_size"] ?? 0);
            $rows = creativeMaterialsRows(
                $conn,
                "SELECT d.*, i.item_name, i.unit FROM creative_material_dispatches d
                 INNER JOIN creative_material_items i ON i.id = d.item_id
                 WHERE d.id = ? AND d.target_branch = ? AND d.status = 'BRANCH_RECEIVED'
                 LIMIT 1",
                "is",
                $dispatchId,
                $branch
            );
            $dispatch = $rows[0] ?? null;

            if (!$dispatch) {
                storageFlash("error", "Material is not available for return.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE creative_material_dispatches
                 SET status = 'FOR_RETURN',
                     return_notes = ?,
                     return_proof_original_name = ?,
                     return_proof_stored_name = ?,
                     return_proof_stored_path = ?,
                     return_proof_mime_type = ?,
                     return_proof_file_size = ?,
                     return_requested_by = ?,
                     return_requested_by_email = ?,
                     return_requested_at = NOW()
                 WHERE id = ? AND target_branch = ? AND status = 'BRANCH_RECEIVED'"
            );
            mysqli_stmt_bind_param($stmt, "sssssiisis", $notes, $proofOriginal, $proofStoredName, $proofStoredPath, $proofMimeType, $proofFileSize, $userId, $email, $dispatchId, $branch);
            mysqli_stmt_execute($stmt);

            creativeMaterialsLog($conn, intval($dispatch["item_id"]), $dispatchId, "REQUEST_RETURN", $branch . " marked " . intval($dispatch["quantity"]) . " " . ($dispatch["unit"] ?? "pcs") . " for return" . ($proof ? " / Proof attached." : "."), $branch, $userId, $email, $role, $department);
            storageFlash("success", "Return request sent to Creatives.");
            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_complete_return") {
            if (!$canManage) {
                storageFlash("error", "Only Creatives can receive returned materials.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $dispatchId = intval($_POST["dispatch_id"] ?? 0);
            $proof = creativeMaterialsSaveProof("return_receive_proof", "Return receive proof");
            $proofOriginal = $proof["original_name"] ?? null;
            $proofStoredName = $proof["stored_name"] ?? null;
            $proofStoredPath = $proof["stored_path"] ?? null;
            $proofMimeType = $proof["mime_type"] ?? null;
            $proofFileSize = intval($proof["file_size"] ?? 0);
            mysqli_begin_transaction($conn);
            try {
                $rows = creativeMaterialsRows(
                    $conn,
                    "SELECT d.*, i.item_name, i.unit FROM creative_material_dispatches d
                     INNER JOIN creative_material_items i ON i.id = d.item_id
                     WHERE d.id = ? AND d.status = 'FOR_RETURN'
                     LIMIT 1 FOR UPDATE",
                    "i",
                    $dispatchId
                );
                $dispatch = $rows[0] ?? null;

                if (!$dispatch) {
                    throw new Exception("Return request not found.");
                }

                $quantity = intval($dispatch["quantity"]);
                $itemId = intval($dispatch["item_id"]);
                $stmt = mysqli_prepare($conn, "UPDATE creative_material_items SET central_qty = central_qty + ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "iisi", $quantity, $userId, $email, $itemId);
                mysqli_stmt_execute($stmt);

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE creative_material_dispatches
                     SET status = 'RETURNED_TO_CREATIVES',
                         return_received_by = ?,
                         return_received_by_email = ?,
                         return_receive_proof_original_name = ?,
                         return_receive_proof_stored_name = ?,
                         return_receive_proof_stored_path = ?,
                         return_receive_proof_mime_type = ?,
                         return_receive_proof_file_size = ?,
                         return_received_at = NOW()
                     WHERE id = ? AND status = 'FOR_RETURN'"
                );
                mysqli_stmt_bind_param($stmt, "isssssii", $userId, $email, $proofOriginal, $proofStoredName, $proofStoredPath, $proofMimeType, $proofFileSize, $dispatchId);
                mysqli_stmt_execute($stmt);

                creativeMaterialsLog($conn, $itemId, $dispatchId, "COMPLETE_RETURN", "Creatives received returned " . $quantity . " " . ($dispatch["unit"] ?? "pcs") . " from " . $dispatch["target_branch"] . ($proof ? " / Proof attached." : "."), $dispatch["target_branch"], $userId, $email, $role, $department);
                mysqli_commit($conn);
                storageFlash("success", "Returned material added back to Creatives stock.");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                storageFlash("error", $e->getMessage());
            }

            storageRedirect("?scope=CREATIVES#materials");
        }

        if ($action === "creative_material_cancel_dispatch") {
            if (!$canManage) {
                storageFlash("error", "Only Creatives can cancel pending dispatches.");
                storageRedirect("?scope=CREATIVES#materials");
            }

            $dispatchId = intval($_POST["dispatch_id"] ?? 0);
            mysqli_begin_transaction($conn);
            try {
                $rows = creativeMaterialsRows(
                    $conn,
                    "SELECT d.*, i.item_name, i.unit FROM creative_material_dispatches d
                     INNER JOIN creative_material_items i ON i.id = d.item_id
                     WHERE d.id = ? AND d.status = 'FOR_BRANCH_RECEIVE'
                     LIMIT 1 FOR UPDATE",
                    "i",
                    $dispatchId
                );
                $dispatch = $rows[0] ?? null;

                if (!$dispatch) {
                    throw new Exception("Pending dispatch not found.");
                }

                $quantity = intval($dispatch["quantity"]);
                $itemId = intval($dispatch["item_id"]);
                $stmt = mysqli_prepare($conn, "UPDATE creative_material_items SET central_qty = central_qty + ?, updated_by = ?, updated_by_email = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, "iisi", $quantity, $userId, $email, $itemId);
                mysqli_stmt_execute($stmt);

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE creative_material_dispatches
                     SET status = 'CANCELLED', cancelled_by = ?, cancelled_by_email = ?, cancelled_at = NOW()
                     WHERE id = ? AND status = 'FOR_BRANCH_RECEIVE'"
                );
                mysqli_stmt_bind_param($stmt, "isi", $userId, $email, $dispatchId);
                mysqli_stmt_execute($stmt);

                creativeMaterialsLog($conn, $itemId, $dispatchId, "CANCEL_DISPATCH", "Cancelled pending dispatch and restored " . $quantity . " " . ($dispatch["unit"] ?? "pcs") . " to stock.", $dispatch["target_branch"], $userId, $email, $role, $department);
                mysqli_commit($conn);
                storageFlash("success", "Pending dispatch cancelled and stock restored.");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                storageFlash("error", $e->getMessage());
            }

            storageRedirect("?scope=CREATIVES#materials");
        }

        storageFlash("error", "Unknown material inventory action.");
        storageRedirect("?scope=CREATIVES#materials");
    }
}

if (!function_exists("creativeMaterialsLoadData")) {
    function creativeMaterialsLoadData($conn, $role, $department, $branch) {
        $canManage = creativeMaterialsCanManage($role, $department);
        $branch = strtoupper((string)$branch);

        if ($canManage) {
            $items = creativeMaterialsRows(
                $conn,
                "SELECT i.*,
                        COALESCE((SELECT SUM(d.quantity) FROM creative_material_dispatches d WHERE d.item_id = i.id AND d.status = 'FOR_BRANCH_RECEIVE'), 0) AS pending_qty,
                        COALESCE((SELECT SUM(d.quantity) FROM creative_material_dispatches d WHERE d.item_id = i.id AND d.status IN ('BRANCH_RECEIVED','FOR_RETURN')), 0) AS branch_qty
                 FROM creative_material_items i
                 WHERE i.status = 'ACTIVE'
                 ORDER BY i.updated_at DESC, i.item_name ASC"
            );
        } else {
            $items = creativeMaterialsRows(
                $conn,
                "SELECT i.*,
                        COALESCE((SELECT SUM(d.quantity) FROM creative_material_dispatches d WHERE d.item_id = i.id AND d.target_branch = ? AND d.status = 'FOR_BRANCH_RECEIVE'), 0) AS pending_qty,
                        COALESCE((SELECT SUM(d.quantity) FROM creative_material_dispatches d WHERE d.item_id = i.id AND d.target_branch = ? AND d.status IN ('BRANCH_RECEIVED','FOR_RETURN')), 0) AS branch_qty
                 FROM creative_material_items i
                 WHERE i.status = 'ACTIVE'
                   AND EXISTS (
                        SELECT 1
                        FROM creative_material_dispatches d
                        WHERE d.item_id = i.id
                          AND d.target_branch = ?
                          AND d.status IN ('FOR_BRANCH_RECEIVE','BRANCH_RECEIVED','FOR_RETURN')
                   )
                 ORDER BY i.updated_at DESC, i.item_name ASC",
                "sss",
                $branch,
                $branch,
                $branch
            );
        }

        if ($canManage) {
            $dispatches = creativeMaterialsRows(
                $conn,
                "SELECT d.*, i.item_name, i.item_code, i.category, i.season, i.unit
                 FROM creative_material_dispatches d
                 INNER JOIN creative_material_items i ON i.id = d.item_id
                 WHERE d.status IN ('FOR_BRANCH_RECEIVE','BRANCH_RECEIVED','FOR_RETURN')
                 ORDER BY d.updated_at DESC
                 LIMIT 120"
            );

            $branchBalances = creativeMaterialsRows(
                $conn,
                "SELECT d.target_branch, i.item_name, i.category, i.season, i.unit,
                        SUM(CASE WHEN d.status = 'FOR_BRANCH_RECEIVE' THEN d.quantity ELSE 0 END) AS pending_qty,
                        SUM(CASE WHEN d.status IN ('BRANCH_RECEIVED','FOR_RETURN') THEN d.quantity ELSE 0 END) AS branch_qty
                 FROM creative_material_dispatches d
                 INNER JOIN creative_material_items i ON i.id = d.item_id
                 WHERE d.status IN ('FOR_BRANCH_RECEIVE','BRANCH_RECEIVED','FOR_RETURN')
                 GROUP BY d.target_branch, i.id, i.item_name, i.category, i.season, i.unit
                 HAVING pending_qty > 0 OR branch_qty > 0
                 ORDER BY d.target_branch ASC, i.item_name ASC"
            );

            $logs = creativeMaterialsRows(
                $conn,
                "SELECT l.*, i.item_name, d.dispatch_no
                 FROM creative_material_logs l
                 LEFT JOIN creative_material_items i ON i.id = l.item_id
                 LEFT JOIN creative_material_dispatches d ON d.id = l.dispatch_id
                 ORDER BY l.created_at DESC
                 LIMIT 60"
            );
        } else {
            $dispatches = creativeMaterialsRows(
                $conn,
                "SELECT d.*, i.item_name, i.item_code, i.category, i.season, i.unit
                 FROM creative_material_dispatches d
                 INNER JOIN creative_material_items i ON i.id = d.item_id
                 WHERE d.target_branch = ? AND d.status IN ('FOR_BRANCH_RECEIVE','BRANCH_RECEIVED','FOR_RETURN')
                 ORDER BY d.updated_at DESC
                 LIMIT 120",
                "s",
                $branch
            );

            $branchBalances = creativeMaterialsRows(
                $conn,
                "SELECT d.target_branch, i.item_name, i.category, i.season, i.unit,
                        SUM(CASE WHEN d.status = 'FOR_BRANCH_RECEIVE' THEN d.quantity ELSE 0 END) AS pending_qty,
                        SUM(CASE WHEN d.status IN ('BRANCH_RECEIVED','FOR_RETURN') THEN d.quantity ELSE 0 END) AS branch_qty
                 FROM creative_material_dispatches d
                 INNER JOIN creative_material_items i ON i.id = d.item_id
                 WHERE d.target_branch = ? AND d.status IN ('FOR_BRANCH_RECEIVE','BRANCH_RECEIVED','FOR_RETURN')
                 GROUP BY d.target_branch, i.id, i.item_name, i.category, i.season, i.unit
                 HAVING pending_qty > 0 OR branch_qty > 0
                 ORDER BY i.item_name ASC",
                "s",
                $branch
            );

            $logs = creativeMaterialsRows(
                $conn,
                "SELECT l.*, i.item_name, d.dispatch_no
                 FROM creative_material_logs l
                 LEFT JOIN creative_material_items i ON i.id = l.item_id
                 LEFT JOIN creative_material_dispatches d ON d.id = l.dispatch_id
                 WHERE l.branch = ?
                 ORDER BY l.created_at DESC
                 LIMIT 40",
                "s",
                $branch
            );
        }

        $availableUnits = creativeMaterialsCount($conn, "SELECT COALESCE(SUM(central_qty), 0) AS total FROM creative_material_items WHERE status = 'ACTIVE'");
        $pendingUnits = $canManage
            ? creativeMaterialsCount($conn, "SELECT COALESCE(SUM(quantity), 0) AS total FROM creative_material_dispatches WHERE status = 'FOR_BRANCH_RECEIVE'")
            : creativeMaterialsCount($conn, "SELECT COALESCE(SUM(quantity), 0) AS total FROM creative_material_dispatches WHERE status = 'FOR_BRANCH_RECEIVE' AND target_branch = ?", "s", $branch);
        $branchUnits = $canManage
            ? creativeMaterialsCount($conn, "SELECT COALESCE(SUM(quantity), 0) AS total FROM creative_material_dispatches WHERE status IN ('BRANCH_RECEIVED','FOR_RETURN')")
            : creativeMaterialsCount($conn, "SELECT COALESCE(SUM(quantity), 0) AS total FROM creative_material_dispatches WHERE status IN ('BRANCH_RECEIVED','FOR_RETURN') AND target_branch = ?", "s", $branch);
        $returnUnits = $canManage
            ? creativeMaterialsCount($conn, "SELECT COALESCE(SUM(quantity), 0) AS total FROM creative_material_dispatches WHERE status = 'FOR_RETURN'")
            : creativeMaterialsCount($conn, "SELECT COALESCE(SUM(quantity), 0) AS total FROM creative_material_dispatches WHERE status = 'FOR_RETURN' AND target_branch = ?", "s", $branch);

        return [
            "can_manage" => $canManage,
            "items" => $items,
            "dispatches" => $dispatches,
            "branch_balances" => $branchBalances,
            "logs" => $logs,
            "stats" => [
                "items" => count($items),
                "available_units" => $availableUnits,
                "pending_units" => $pendingUnits,
                "branch_units" => $branchUnits,
                "return_units" => $returnUnits
            ]
        ];
    }
}

if (!function_exists("creativeMaterialsStyles")) {
    function creativeMaterialsStyles() {
        return '
        .material-subtitle { margin: 4px 0 0; color: #5c6b82; font-weight: 650; }
        .material-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin: 16px 0; }
        .material-stat { border: 1px solid #dfe7f3; border-radius: 8px; padding: 14px; background: #fbfdff; }
        .material-stat b { display: block; color: #1f4fa4; font-size: 24px; line-height: 1.1; }
        .material-stat span { display: block; color: #4c5f7a; font-size: 12px; font-weight: 800; margin-top: 5px; }
        .material-shell { display: grid; grid-template-columns: 210px minmax(0, 1fr); gap: 16px; align-items: start; margin-top: 6px; }
        .material-rail { position: sticky; top: 18px; display: grid; gap: 8px; padding: 10px; border: 1px solid #dfe7f3; border-radius: 8px; background: #fbfdff; }
        .material-nav-btn { width: 100%; border: 1px solid transparent; border-radius: 8px; padding: 10px 11px; background: transparent; color: #173f8f; cursor: pointer; text-align: left; font-weight: 850; font-size: 13px; }
        .material-nav-btn:hover { background: #edf3ff; }
        .material-nav-btn.active { background: #2f5fc7; color: #fff; border-color: #2f5fc7; box-shadow: 0 10px 20px rgba(47, 95, 199, 0.12); }
        .material-pane { display: none; }
        .material-pane.active { display: block; }
        .material-pane-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
        .material-pane-head h3 { margin: 0; color: #173f8f; font-size: 21px; line-height: 1.2; }
        .material-pane-head .pill { flex: 0 0 auto; }
        .material-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 14px; }
        .material-box { border: 1px solid #dfe7f3; border-radius: 8px; padding: 16px; background: #fbfdff; }
        .material-box h3 { margin: 0 0 12px; color: #173f8f; font-size: 18px; }
        .material-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .material-row.three { grid-template-columns: 1.2fr .75fr .55fr; }
        .material-section { margin-top: 0; }
        .pill.blue { background: #edf3ff; color: #173f8f; }
        .pill.orange { background: #fff7ed; color: #b45309; }
        .creative-materials .table-wrap { max-height: 520px; overflow: auto; }
        .creative-materials table { min-width: 980px; }
        .creative-materials .stock-wrap { overflow-x: auto; }
        .creative-materials .material-stock-table { width: 100%; min-width: 0 !important; table-layout: fixed; }
        .creative-materials .material-stock-table th,
        .creative-materials .material-stock-table td { overflow-wrap: anywhere; }
        .stock-detail-line { display: block; color: #5c6b82; font-size: 12px; font-weight: 750; line-height: 1.45; }
        .stock-movement { display: grid; gap: 4px; color: #253349; font-weight: 750; }
        .stock-movement span { display: block; }
        .main .creative-materials .material-stock-table td.stock-actions,
        .creative-materials .material-stock-table td.stock-actions { min-width: 132px !important; padding-right: 14px !important; overflow: visible; }
        .main .creative-materials .material-stock-table td.stock-actions .action-group,
        .creative-materials .material-stock-table td.stock-actions .action-group { justify-content: flex-start !important; width: 100% !important; max-width: none !important; }
        .main .creative-materials .material-stock-table td.stock-actions form,
        .creative-materials .material-stock-table td.stock-actions form { width: 100% !important; flex: 0 0 auto !important; }
        .main .creative-materials .material-stock-table td.stock-actions .btn,
        .creative-materials .material-stock-table td.stock-actions .btn { width: 100% !important; min-width: 96px !important; max-width: 112px !important; padding: 0 12px !important; }
        .creative-materials textarea { min-height: 72px; }
        .proof-input { display: block; width: 100%; max-width: 220px; min-height: 36px; padding: 7px; font-size: 12px; background: #fff; }
        .proof-hint { display: block; margin-top: 6px; color: #5c6b82; font-size: 11px; font-weight: 750; }
        .proof-links { display: flex; flex-wrap: wrap; gap: 6px; max-width: 230px; }
        .proof-link { display: inline-flex; align-items: center; min-height: 30px; border-radius: 8px; padding: 0 10px; background: #edf3ff; color: #173f8f; border: 1px solid #d8e4fb; text-decoration: none; font-size: 12px; font-weight: 850; }
        .proof-link:hover { background: #dfeaff; }
        .creative-materials .action-group form { flex-direction: column; align-items: flex-start !important; gap: 7px; }
        @media (max-width: 980px) {
            .material-stats, .material-form-grid, .material-row, .material-row.three, .material-shell { grid-template-columns: 1fr; }
            .material-rail { position: static; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 560px) {
            .material-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .material-rail { grid-template-columns: 1fr; }
            .material-pane-head { align-items: flex-start; flex-direction: column; }
        }';
    }
}

if (!function_exists("creativeMaterialsRenderDispatchActions")) {
    function creativeMaterialsRenderDispatchActions($dispatch, $canManage, $branch) {
        $status = $dispatch["status"] ?? "";
        $dispatchId = intval($dispatch["id"]);

        echo '<div class="action-group">';

        if ($canManage && $status === "FOR_BRANCH_RECEIVE") {
            echo '<form method="POST" onsubmit="return confirm(\'Cancel this pending dispatch and restore stock?\');">';
            echo csrf_field();
            echo '<input type="hidden" name="action" value="creative_material_cancel_dispatch">';
            echo '<input type="hidden" name="dispatch_id" value="' . $dispatchId . '">';
            echo '<button class="btn btn-light" type="submit">Cancel</button>';
            echo '</form>';
        }

        if ($canManage && $status === "FOR_RETURN") {
            echo '<form method="POST" enctype="multipart/form-data" onsubmit="return confirm(\'Receive returned materials back to Creatives stock?\');">';
            echo csrf_field();
            echo '<input type="hidden" name="action" value="creative_material_complete_return">';
            echo '<input type="hidden" name="dispatch_id" value="' . $dispatchId . '">';
            echo '<input class="proof-input" type="file" name="return_receive_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">';
            echo '<button class="btn btn-success" type="submit">Receive Return</button>';
            echo '</form>';
        }

        if (!$canManage && strtoupper((string)$dispatch["target_branch"]) === strtoupper((string)$branch) && $status === "FOR_BRANCH_RECEIVE") {
            echo '<form method="POST" enctype="multipart/form-data" onsubmit="return confirm(\'Receive this material to your branch stock?\');">';
            echo csrf_field();
            echo '<input type="hidden" name="action" value="creative_material_receive">';
            echo '<input type="hidden" name="dispatch_id" value="' . $dispatchId . '">';
            echo '<input class="proof-input" type="file" name="receive_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">';
            echo '<button class="btn btn-primary" type="submit">Receive</button>';
            echo '</form>';
        }

        if (!$canManage && strtoupper((string)$dispatch["target_branch"]) === strtoupper((string)$branch) && $status === "BRANCH_RECEIVED") {
            echo '<form method="POST" enctype="multipart/form-data" onsubmit="return confirm(\'Mark this material for return to Creatives?\');">';
            echo csrf_field();
            echo '<input type="hidden" name="action" value="creative_material_request_return">';
            echo '<input type="hidden" name="dispatch_id" value="' . $dispatchId . '">';
            echo '<input class="proof-input" type="file" name="return_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">';
            echo '<button class="btn btn-warning" type="submit">Return</button>';
            echo '</form>';
        }

        if ($status === "FOR_RETURN" && !$canManage) {
            echo '<span class="pill orange">Waiting for Creatives</span>';
        }

        if ($status === "BRANCH_RECEIVED" && $canManage) {
            echo '<span class="pill green">With Branch</span>';
        }

        echo '</div>';
    }
}

if (!function_exists("creativeMaterialsProofAnchor")) {
    function creativeMaterialsProofAnchor($recordId, $type, $label, $originalName, $mimeType) {
        if (trim((string)$originalName) === "") {
            return "";
        }

        $mode = creativeMaterialsProofType($mimeType, $originalName) !== "" ? "view" : "download";
        $url = "creative_material_file.php?id=" . intval($recordId) . "&type=" . urlencode($type) . "&mode=" . $mode;

        return '<a class="proof-link" href="' . h($url) . '" target="_blank" rel="noopener">' . h($label) . '</a>';
    }
}

if (!function_exists("creativeMaterialsRenderProofLinks")) {
    function creativeMaterialsRenderProofLinks($dispatch) {
        $links = [];
        $dispatchId = intval($dispatch["id"] ?? 0);

        $links[] = creativeMaterialsProofAnchor($dispatchId, "dispatch", "Dispatch", $dispatch["dispatch_proof_original_name"] ?? "", $dispatch["dispatch_proof_mime_type"] ?? "");
        $links[] = creativeMaterialsProofAnchor($dispatchId, "receive", "Receive", $dispatch["branch_receive_proof_original_name"] ?? "", $dispatch["branch_receive_proof_mime_type"] ?? "");
        $links[] = creativeMaterialsProofAnchor($dispatchId, "return", "Return", $dispatch["return_proof_original_name"] ?? "", $dispatch["return_proof_mime_type"] ?? "");
        $links[] = creativeMaterialsProofAnchor($dispatchId, "return_receive", "Return Received", $dispatch["return_receive_proof_original_name"] ?? "", $dispatch["return_receive_proof_mime_type"] ?? "");

        $links = array_values(array_filter($links));

        if (count($links) === 0) {
            echo '<span class="pill gray">No proof</span>';
            return;
        }

        echo '<div class="proof-links">' . implode("", $links) . '</div>';
    }
}

if (!function_exists("creativeMaterialsRenderSection")) {
    function creativeMaterialsRenderSection($data, $role, $department, $branch) {
        $canManage = !empty($data["can_manage"]);
        $items = $data["items"] ?? [];
        $dispatches = $data["dispatches"] ?? [];
        $balances = $data["branch_balances"] ?? [];
        $logs = $data["logs"] ?? [];
        $stats = $data["stats"] ?? [];
        $branches = creativeMaterialsBranches();
        ?>
        <div class="card creative-materials" id="materials">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
                <div>
                    <h2 style="margin:0;color:#173f8f;">Materials Inventory</h2>
                    <p class="material-subtitle">
                        <?php echo $canManage
                            ? "Track Creatives materials, dispatch stock to branches, and receive seasonal returns."
                            : "Receive Creatives materials assigned to your branch and mark items for return after use."; ?>
                    </p>
                </div>
                <span class="pill blue"><?php echo $canManage ? "CREATIVES" : h($branch); ?></span>
            </div>

            <div class="material-stats">
                <div class="material-stat"><b><?php echo intval($stats["items"] ?? 0); ?></b><span>Active Materials</span></div>
                <div class="material-stat"><b><?php echo intval($canManage ? ($stats["available_units"] ?? 0) : ($stats["branch_units"] ?? 0)); ?></b><span><?php echo $canManage ? "Creatives Stock" : "My Branch Stock"; ?></span></div>
                <div class="material-stat"><b><?php echo intval($stats["pending_units"] ?? 0); ?></b><span>For Receive</span></div>
                <div class="material-stat"><b><?php echo intval($stats["return_units"] ?? 0); ?></b><span>For Return</span></div>
            </div>

            <div class="material-shell" data-material-default="<?php echo $canManage ? "workflow" : "queue"; ?>">
                <div class="material-rail" role="tablist" aria-label="Materials inventory sections">
                    <?php if ($canManage): ?>
                        <button type="button" class="material-nav-btn active" data-material-target="workflow">Workflow</button>
                    <?php endif; ?>
                    <button type="button" class="material-nav-btn <?php echo !$canManage ? "" : ""; ?>" data-material-target="stock">Stock</button>
                    <button type="button" class="material-nav-btn <?php echo !$canManage ? "active" : ""; ?>" data-material-target="queue"><?php echo $canManage ? "Queue" : "For Receive"; ?></button>
                    <button type="button" class="material-nav-btn" data-material-target="branches"><?php echo $canManage ? "Branches" : "My Stock"; ?></button>
                    <button type="button" class="material-nav-btn" data-material-target="history">History</button>
                </div>

                <div class="material-content">
            <?php if ($canManage): ?>
                <section class="material-pane active" data-material-pane="workflow">
                    <div class="material-pane-head">
                        <h3>Workflow</h3>
                        <span class="pill blue">Create / Dispatch</span>
                    </div>

                <div class="material-form-grid">
                    <div class="material-box">
                        <h3>Add Material / Opening Stock</h3>
                        <form method="POST" enctype="multipart/form-data">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="creative_material_create">
                            <div class="material-row">
                                <div>
                                    <label>Material Name</label>
                                    <input type="text" name="item_name" placeholder="Example: Christmas Tree" required>
                                </div>
                                <div>
                                    <label>Category</label>
                                    <input type="text" name="material_category" placeholder="Example: Christmas Decor">
                                </div>
                            </div>
                            <div class="material-row three" style="margin-top:12px;">
                                <div>
                                    <label>Season / Campaign</label>
                                    <input type="text" name="season" placeholder="Example: Christmas 2026">
                                </div>
                                <div>
                                    <label>Quantity</label>
                                    <input type="number" name="quantity" min="0" step="1" value="0" required>
                                </div>
                                <div>
                                    <label>Unit</label>
                                    <input type="text" name="unit" value="pcs" required>
                                </div>
                            </div>
                            <div style="margin-top:12px;">
                                <label>Description / Notes</label>
                                <textarea name="description" placeholder="Optional material notes."></textarea>
                            </div>
                            <div style="margin-top:12px;">
                                <label>Photo / Proof</label>
                                <input type="file" name="material_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">
                                <small class="proof-hint">Optional image or PDF proof. Max 10MB.</small>
                            </div>
                            <button class="btn btn-primary" type="submit" style="margin-top:12px;">Add Material</button>
                        </form>
                    </div>

                    <div class="material-box">
                        <h3>Dispatch to Branch</h3>
                        <form method="POST" enctype="multipart/form-data">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="creative_material_dispatch">
                            <div>
                                <label>Material</label>
                                <select name="item_id" required>
                                    <option value="">Select Material</option>
                                    <?php foreach ($items as $item): ?>
                                        <option value="<?php echo intval($item["id"]); ?>">
                                            <?php echo h($item["item_name"]); ?> - <?php echo intval($item["central_qty"]); ?> <?php echo h($item["unit"]); ?> available
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="material-row" style="margin-top:12px;">
                                <div>
                                    <label>Target Branch</label>
                                    <select name="target_branch" required>
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branchOption): ?>
                                            <option value="<?php echo h($branchOption); ?>"><?php echo h($branchOption); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label>Quantity</label>
                                    <input type="number" name="quantity" min="1" step="1" required>
                                </div>
                            </div>
                            <div style="margin-top:12px;">
                                <label>Dispatch Notes</label>
                                <textarea name="notes" placeholder="Optional dispatch notes."></textarea>
                            </div>
                            <div style="margin-top:12px;">
                                <label>Dispatch Proof</label>
                                <input type="file" name="dispatch_proof" accept=".jpg,.jpeg,.png,.webp,.pdf">
                                <small class="proof-hint">Optional photo/PDF before sending to branch.</small>
                            </div>
                            <button class="btn btn-primary" type="submit" style="margin-top:12px;">Dispatch Material</button>
                        </form>
                    </div>
                </div>

                <div class="material-box" style="margin-top:16px;">
                    <h3>Stock In Existing Material</h3>
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="creative_material_stock_in">
                        <div class="material-row three">
                            <div>
                                <label>Material</label>
                                <select name="item_id" required>
                                    <option value="">Select Material</option>
                                    <?php foreach ($items as $item): ?>
                                        <option value="<?php echo intval($item["id"]); ?>"><?php echo h($item["item_name"]); ?> - <?php echo intval($item["central_qty"]); ?> <?php echo h($item["unit"]); ?> available</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label>Quantity</label>
                                <input type="number" name="quantity" min="1" step="1" required>
                            </div>
                            <div>
                                <label>Notes</label>
                                <input type="text" name="notes" placeholder="Optional">
                            </div>
                        </div>
                        <button class="btn btn-soft" type="submit" style="margin-top:12px;">Add Stock</button>
                    </form>
                </div>
                </section>
            <?php endif; ?>

            <section class="material-section material-pane" data-material-pane="stock">
                <div class="material-pane-head">
                    <h3><?php echo $canManage ? "Creatives Stock" : "My Branch Materials"; ?></h3>
                    <span class="pill"><?php echo intval(count($items)); ?> visible</span>
                </div>
                <div class="table-wrap stock-wrap">
                    <table class="material-stock-table">
                        <?php if ($canManage): ?>
                            <colgroup>
                                <col style="width:30%;">
                                <col style="width:28%;">
                                <col style="width:13%;">
                                <col style="width:15%;">
                                <col style="width:14%;">
                            </colgroup>
                        <?php else: ?>
                            <colgroup>
                                <col style="width:34%;">
                                <col style="width:34%;">
                                <col style="width:14%;">
                                <col style="width:18%;">
                            </colgroup>
                        <?php endif; ?>
                        <thead>
                            <tr>
                                <th>Material</th>
                                <th>Details</th>
                                <th><?php echo $canManage ? "Stock" : "Branch Stock"; ?></th>
                                <th>Movement</th>
                                <?php if ($canManage): ?><th>Actions</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (count($items) > 0): ?>
                            <?php foreach ($items as $item): ?>
                                <?php if (!$canManage && intval($item["pending_qty"]) <= 0 && intval($item["branch_qty"]) <= 0) continue; ?>
                                <tr>
                                    <td><b class="file-title"><?php echo h($item["item_name"]); ?></b><br><small><?php echo h($item["item_code"]); ?></small></td>
                                    <td>
                                        <span class="stock-detail-line">Category: <?php echo h($item["category"] ?: "-"); ?></span>
                                        <span class="stock-detail-line">Season: <?php echo h($item["season"] ?: "-"); ?></span>
                                        <?php
                                            $proofLink = creativeMaterialsProofAnchor(intval($item["id"]), "item", "Open Proof", $item["proof_original_name"] ?? "", $item["proof_mime_type"] ?? "");
                                            echo $proofLink !== "" ? $proofLink : '<span class="pill gray">No proof</span>';
                                        ?>
                                    </td>
                                    <td><?php echo intval($canManage ? $item["central_qty"] : $item["branch_qty"]); ?> <?php echo h($item["unit"]); ?></td>
                                    <td>
                                        <div class="stock-movement">
                                            <span>Pending: <?php echo intval($item["pending_qty"]); ?> <?php echo h($item["unit"]); ?></span>
                                            <span>Branch: <?php echo intval($item["branch_qty"]); ?> <?php echo h($item["unit"]); ?></span>
                                        </div>
                                    </td>
                                    <?php if ($canManage): ?>
                                        <td class="action-cell stock-actions">
                                            <div class="action-group">
                                                <form method="POST" onsubmit="return confirm('Delete this material from active inventory? This is allowed only when there are no active dispatches or branch stock.');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="creative_material_delete_item">
                                                    <input type="hidden" name="item_id" value="<?php echo intval($item["id"]); ?>">
                                                    <button class="btn btn-danger" type="submit">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="<?php echo $canManage ? 5 : 4; ?>" class="empty">No materials yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="material-section material-pane <?php echo !$canManage ? "active" : ""; ?>" data-material-pane="queue">
                <div class="material-pane-head">
                    <h3><?php echo $canManage ? "Dispatch / Return Queue" : "For Receive / Return"; ?></h3>
                    <span class="pill"><?php echo intval(count($dispatches)); ?> active</span>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Dispatch No.</th>
                                <th>Material</th>
                                <th>Branch</th>
                                <th>Quantity</th>
                                <th>Status</th>
                                <th>Proof</th>
                                <th>Updated</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (count($dispatches) > 0): ?>
                            <?php foreach ($dispatches as $dispatch): ?>
                                <tr>
                                    <td><b><?php echo h($dispatch["dispatch_no"]); ?></b><br><small><?php echo h($dispatch["created_at"]); ?></small></td>
                                    <td><?php echo h($dispatch["item_name"]); ?><br><small><?php echo h($dispatch["category"] ?: "-"); ?> / <?php echo h($dispatch["season"] ?: "-"); ?></small></td>
                                    <td><?php echo h($dispatch["target_branch"]); ?></td>
                                    <td><?php echo intval($dispatch["quantity"]); ?> <?php echo h($dispatch["unit"]); ?></td>
                                    <td><span class="pill <?php echo h(creativeMaterialsPillClass($dispatch["status"])); ?>"><?php echo h(creativeMaterialsStatusLabel($dispatch["status"])); ?></span></td>
                                    <td><?php creativeMaterialsRenderProofLinks($dispatch); ?></td>
                                    <td><?php echo h($dispatch["updated_at"]); ?></td>
                                    <td class="action-cell"><?php creativeMaterialsRenderDispatchActions($dispatch, $canManage, $branch); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" class="empty">No active material dispatches.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="material-section material-pane" data-material-pane="branches">
                <div class="material-pane-head">
                    <h3><?php echo $canManage ? "Branch Balances" : "My Branch Stock"; ?></h3>
                    <span class="pill"><?php echo intval(count($balances)); ?> rows</span>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Branch</th>
                                <th>Material</th>
                                <th>Category</th>
                                <th>Pending Receive</th>
                                <th>Branch Stock</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (count($balances) > 0): ?>
                            <?php foreach ($balances as $row): ?>
                                <tr>
                                    <td><b><?php echo h($row["target_branch"]); ?></b></td>
                                    <td><?php echo h($row["item_name"]); ?><br><small><?php echo h($row["season"] ?: "-"); ?></small></td>
                                    <td><?php echo h($row["category"] ?: "-"); ?></td>
                                    <td><?php echo intval($row["pending_qty"]); ?> <?php echo h($row["unit"]); ?></td>
                                    <td><?php echo intval($row["branch_qty"]); ?> <?php echo h($row["unit"]); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="empty">No branch balances yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="material-section material-pane" data-material-pane="history">
                <div class="material-pane-head">
                    <h3>Movement History</h3>
                    <span class="pill"><?php echo intval(count($logs)); ?> logs</span>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Action</th>
                                <th>Material</th>
                                <th>Branch</th>
                                <th>Details</th>
                                <th>User</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (count($logs) > 0): ?>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><?php echo h($log["created_at"]); ?></td>
                                    <td><b><?php echo h(creativeMaterialsStatusLabel($log["action"])); ?></b><br><small><?php echo h($log["dispatch_no"] ?: "-"); ?></small></td>
                                    <td><?php echo h($log["item_name"] ?: "-"); ?></td>
                                    <td><?php echo h($log["branch"] ?: "-"); ?></td>
                                    <td><?php echo h($log["details"] ?: "-"); ?></td>
                                    <td><?php echo h($log["user_email"] ?: "-"); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="empty">No material movement history yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
                </div>
            </div>
        </div>
        <script>
        (function() {
            document.querySelectorAll(".creative-materials").forEach(function(card) {
                const buttons = card.querySelectorAll(".material-nav-btn");
                const panes = card.querySelectorAll(".material-pane");

                function activate(target) {
                    buttons.forEach(function(button) {
                        button.classList.toggle("active", button.dataset.materialTarget === target);
                    });
                    panes.forEach(function(pane) {
                        pane.classList.toggle("active", pane.dataset.materialPane === target);
                    });
                }

                buttons.forEach(function(button) {
                    button.addEventListener("click", function() {
                        activate(button.dataset.materialTarget || "queue");
                    });
                });
            });
        })();
        </script>
        <?php
    }
}
