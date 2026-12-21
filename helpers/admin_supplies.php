<?php
/* PATCH 193: Admin Office Supplies stock movement ledger helpers */

if (!function_exists('supply_h')) {
    function supply_h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('supply_table_exists')) {
    function supply_table_exists($conn, $table) {
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $result = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}


if (!function_exists('supply_column_exists')) {
    function supply_column_exists($conn, $table, $column) {
        $tableSafe = str_replace('`', '', (string)$table);
        $columnSafe = mysqli_real_escape_string($conn, (string)$column);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$columnSafe}'");
        return $result && mysqli_num_rows($result) > 0;
    }
}

if (!function_exists('supply_add_column_if_missing')) {
    function supply_add_column_if_missing($conn, $table, $column, $definition) {
        if (supply_column_exists($conn, $table, $column)) return false;
        $tableSafe = str_replace('`', '', (string)$table);
        $columnSafe = str_replace('`', '', (string)$column);
        if (!mysqli_query($conn, "ALTER TABLE `{$tableSafe}` ADD COLUMN `{$columnSafe}` {$definition}")) {
            throw new Exception('Unable to upgrade Admin Office Supplies schema: ' . mysqli_error($conn));
        }
        return true;
    }
}

if (!function_exists('supply_normalize_master_name')) {
    function supply_normalize_master_name($value) {
        $value = strtoupper(trim((string)$value));
        $value = preg_replace('/[^A-Z0-9]+/', ' ', $value);
        return trim(preg_replace('/\s+/', ' ', (string)$value));
    }
}

if (!function_exists('supply_generate_item_code')) {
    function supply_generate_item_code($conn) {
        $result = mysqli_query($conn, "SELECT MAX(CAST(SUBSTRING(item_code,5) AS UNSIGNED)) AS max_no FROM office_supply_items WHERE item_code REGEXP '^SUP-[0-9]+$'");
        $row = $result ? mysqli_fetch_assoc($result) : null;
        $next = max(1, intval($row['max_no'] ?? 0) + 1);
        for ($attempt = 0; $attempt < 100; $attempt++, $next++) {
            $code = 'SUP-' . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
            $safe = mysqli_real_escape_string($conn, $code);
            $exists = mysqli_query($conn, "SELECT id FROM office_supply_items WHERE item_code='{$safe}' LIMIT 1");
            if (!$exists || mysqli_num_rows($exists) === 0) return $code;
        }
        throw new Exception('Unable to generate a unique supply item code.');
    }
}

if (!function_exists('supply_item_open_usage')) {
    function supply_item_open_usage($conn, $itemId) {
        $itemId = intval($itemId);
        $reserved = 0.0;
        $stmt = mysqli_prepare($conn, "SELECT reserved_qty FROM office_supply_items WHERE id=? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $itemId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            $reserved = (float)($row['reserved_qty'] ?? 0);
            mysqli_stmt_close($stmt);
        }
        $openRequests = 0;
        $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM office_supply_request_items ri INNER JOIN office_supply_requests r ON r.id=ri.request_id WHERE ri.supply_item_id=? AND r.status NOT IN ('COMPLETED','ADL_REJECTED','CANCELLED')");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $itemId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;
            $openRequests = intval($row['total'] ?? 0);
            mysqli_stmt_close($stmt);
        }
        // Inventory v1 S9: an item in an active Monthly Supplies kit cannot be deactivated or merged away.
        $activeAllotments = 0;
        if (supply_table_exists($conn, 'supply_allotments')) {
            $res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM supply_allotments WHERE supply_item_id={$itemId} AND is_active=1");
            $row = $res ? mysqli_fetch_assoc($res) : null;
            $activeAllotments = intval($row['total'] ?? 0);
        }
        return ['reserved_qty'=>$reserved, 'open_requests'=>$openRequests, 'active_allotments'=>$activeAllotments, 'blocked'=>($reserved > 0 || $openRequests > 0 || $activeAllotments > 0)];
    }
}

/* Where a movement went: the request's branch, the section named in a Monthly Supplies release ("Monthly supplies: HR"),
   or the target of an Inventory transfer ("Transfer: BALI"). Needs aliases m (movements) and r (requests). */
if (!function_exists('supply_movement_dest_sql')) {
    function supply_movement_dest_sql() {
        return "COALESCE(NULLIF(r.branch,''), CASE WHEN m.reason LIKE 'Monthly supplies: %' THEN SUBSTRING(m.reason,19) WHEN m.reason LIKE 'Transfer: %' THEN SUBSTRING(m.reason,11) END)";
    }
}

if (!function_exists('supply_movement_where_sql')) {
    function supply_movement_where_sql($conn, $filters, $includeFlow = true) {
        $from = mysqli_real_escape_string($conn, $filters['from']);
        $to = mysqli_real_escape_string($conn, $filters['to']);
        $where = ["DATE(m.created_at) BETWEEN '{$from}' AND '{$to}'"];
        if (intval($filters['item_id']) > 0) $where[] = 'm.supply_item_id=' . intval($filters['item_id']);
        if ($filters['category'] !== '') {
            $safe = mysqli_real_escape_string($conn, $filters['category']);
            $where[] = "i.category='{$safe}'";
        }
        if ($filters['branch'] !== '') {
            $safe = mysqli_real_escape_string($conn, $filters['branch']);
            $where[] = "COALESCE(r.branch,'')='{$safe}'";
        }
        if (($filters['dest'] ?? '') !== '') {
            $safe = mysqli_real_escape_string($conn, $filters['dest']);
            $where[] = supply_movement_dest_sql() . "='{$safe}'";
        }
        if ($filters['user'] !== '') {
            $safe = mysqli_real_escape_string($conn, $filters['user']);
            $where[] = "COALESCE(m.performed_by_email,'')='{$safe}'";
        }
        if ($filters['q'] !== '') {
            $safe = mysqli_real_escape_string($conn, $filters['q']);
            $where[] = "(i.item_description LIKE '%{$safe}%' OR i.item_code LIKE '%{$safe}%' OR i.category LIKE '%{$safe}%' OR COALESCE(m.reference_no,'') LIKE '%{$safe}%' OR COALESCE(m.reason,'') LIKE '%{$safe}%' OR COALESCE(m.performed_by_email,'') LIKE '%{$safe}%' OR COALESCE(r.request_no,'') LIKE '%{$safe}%' OR COALESCE(r.branch,'') LIKE '%{$safe}%')";
        }
        if ($includeFlow) {
            if ($filters['flow'] === 'in') $where[] = 'm.after_on_hand > m.before_on_hand';
            elseif ($filters['flow'] === 'out') $where[] = 'm.after_on_hand < m.before_on_hand';
            elseif ($filters['flow'] === 'adjustments') $where[] = "(m.movement_type LIKE 'ADJUSTMENT_%' OR m.movement_type LIKE 'REVERSAL_%')";
        }
        return implode(' AND ', $where);
    }
}

/* One stock change on one item (moved out of admin_supplies.php stock_in/stock_adjust so Inventory reuses it).
   Caller owns the transaction. Deducting never goes below reserved stock. Returns [item, before, after, reference]. */
if (!function_exists('supply_apply_stock_change')) {
    function supply_apply_stock_change($conn, $itemId, $movementType, $qty, $reference, $reason) {
        $itemId = intval($itemId);
        $qty = (float)$qty;
        if ($itemId <= 0 || $qty <= 0 || trim((string)$reason) === '') throw new Exception('Item, positive quantity, and reason are required.');
        $stmt = mysqli_prepare($conn, "SELECT * FROM office_supply_items WHERE id = ? LIMIT 1 FOR UPDATE");
        mysqli_stmt_bind_param($stmt, 'i', $itemId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $item = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        if (!$item) throw new Exception('Supply item not found.');
        $before = (float)$item['on_hand_qty'];
        $reserved = (float)$item['reserved_qty'];
        $adds = in_array($movementType, ['STOCK_IN', 'ADJUSTMENT_ADD'], true);
        if (!$adds && ($before - $reserved) < $qty - 0.000001) throw new Exception($item['item_description'] . ': cannot deduct reserved stock or create a negative available balance.');
        $after = $adds ? $before + $qty : $before - $qty;
        $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET on_hand_qty = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'di', $after, $itemId);
        if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to update stock.');
        mysqli_stmt_close($stmt);
        $reference = trim((string)$reference);
        if ($reference === '') $reference = supply_generate_movement_reference($conn, $movementType === 'STOCK_IN' ? 'IN' : ($movementType === 'TRANSFER_OUT' ? 'TRF' : 'ADJ'));
        supply_add_movement($conn, $itemId, 0, $movementType, $qty, $before, $after, $reserved, $reserved, $reference, $reason);
        return [$item, $before, $after, $reference];
    }
}

if (!function_exists('supply_log_item_change')) {
    function supply_log_item_change($conn, $itemId, $action, $before, $after, $notes = '') {
        if (!supply_table_exists($conn, 'office_supply_item_changes')) return;
        $uid = intval($_SESSION['user_id'] ?? 0);
        $email = (string)($_SESSION['email'] ?? '');
        $beforeJson = $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $afterJson = $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $stmt = mysqli_prepare($conn, "INSERT INTO office_supply_item_changes (supply_item_id, change_action, before_json, after_json, notes, changed_by, changed_by_email) VALUES (?, ?, ?, ?, NULLIF(?,''), ?, ?)");
        if (!$stmt) throw new Exception('Unable to prepare supply item change history.');
        mysqli_stmt_bind_param($stmt, 'issssis', $itemId, $action, $beforeJson, $afterJson, $notes, $uid, $email);
        if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to record supply item change history.');
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('supply_sync_master_lists')) {
    function supply_sync_master_lists($conn) {
        if (!supply_table_exists($conn, 'office_supply_categories') || !supply_table_exists($conn, 'office_supply_uoms')) return;
        mysqli_query($conn, "INSERT IGNORE INTO office_supply_categories (name) SELECT DISTINCT category FROM office_supply_items WHERE TRIM(category)<>''");
        mysqli_query($conn, "INSERT IGNORE INTO office_supply_uoms (name) SELECT DISTINCT uom FROM office_supply_items WHERE TRIM(uom)<>''");
    }
}

if (!function_exists('supply_is_admin_office')) {
    function supply_is_admin_office() {
        return function_exists('ordesk_is_staff_department') && ordesk_is_staff_department(['ADMIN OFFICE']);
    }
}

if (!function_exists('supply_is_adl')) {
    function supply_is_adl() {
        return function_exists('ordesk_is_staff_department') && ordesk_is_staff_department(['ADL']);
    }
}

if (!function_exists('supply_can_manage_inventory')) {
    function supply_can_manage_inventory() {
        return (function_exists('ordesk_is_admin') && ordesk_is_admin()) || supply_is_admin_office();
    }
}

if (!function_exists('supply_can_approve')) {
    function supply_can_approve() {
        return (function_exists('ordesk_is_admin') && ordesk_is_admin()) || supply_is_adl();
    }
}

if (!function_exists('supply_seed_rows')) {
    function supply_seed_rows() {
        return [
            ['BONDPAPERS','BONDPAPER - SHORT','REAM',15,0],['BONDPAPERS','BONDPAPER - A4','REAM',15,0],['BONDPAPERS','BONDPAPER - LONG','REAM',15,0],['BONDPAPERS','NEWSPRINT / GROUNDWOOD - SHORT','REAM',10,0],['BONDPAPERS','NEWSPRINT / GROUNDWOOD - LONG','REAM',10,0],
            ['PENS AND MARKERS','BALLPEN - BLACK','PIECE',100,0],['PENS AND MARKERS','BALLPEN - RED','PIECE',50,0],['PENS AND MARKERS','BALLPEN - BLUE','PIECE',20,0],['PENS AND MARKERS','PENCIL MONGOL #2','PIECE',5,0],['PENS AND MARKERS','PERMANENT MARKER - BLACK','PIECE',50,0],['PENS AND MARKERS','PERMANENT MARKER - RED','PIECE',10,0],['PENS AND MARKERS','WHITEBOARD MARKER - BLACK','PIECE',5,0],['PENS AND MARKERS','WHITEBOARD MARKER - RED','PIECE',5,0],['PENS AND MARKERS','HIGHLIGHTER YELLOW','PIECE',5,0],['PENS AND MARKERS','HIGHLIGHTER GREEN','PIECE',5,0],['PENS AND MARKERS','HIGHLIGHTER BLUE','PIECE',5,0],['PENS AND MARKERS','HIGHLIGHTER PURPLE','PIECE',5,0],['PENS AND MARKERS','HIGHLIGHTER ORANGE','PIECE',5,0],['PENS AND MARKERS','HIGHLIGHTER PINK','PIECE',5,0],
            ['TAPES','SCOTCH TAPE - 1 INCH','ROLL',50,0],['TAPES','SCOTCH TAPE - 1/2 INCH','ROLL',100,0],['TAPES','PACKAGING TAPE - CLEAR','ROLL',50,0],['TAPES','PACKAGING TAPE - TAN','ROLL',50,0],['TAPES','MASKING TAPE - 1 INCH','ROLL',20,0],['TAPES','MASKING TAPE - 1/2 INCH','ROLL',10,0],['TAPES','DOUBLE SIDED TAPE - 1 INCH','ROLL',20,0],['TAPES','DOUBLE SIDED TAPE - 1/2 INCH','ROLL',10,0],['TAPES','DS ADHESIVE TAPE FOAM - INDOOR','ROLL',10,0],['TAPES','DS ADHESIVE TAPE FOAM - OUTDOOR','ROLL',3,0],['TAPES','CORRECTION TAPE','PIECE',30,0],
            ['NOTES','NOTEBOOK - SMALL','PIECE',50,0],['NOTES','NOTEBOOK - BIG','PIECE',100,0],['NOTES','RECORD BOOK 200 LVS','PIECE',5,0],['NOTES','RECORD BOOK 500 LVS','PIECE',5,0],['NOTES','STICKY NOTES SMALL','PIECE',20,0],['NOTES','STICKY NOTES BIG','PIECE',20,0],['NOTES','COLUMNAR 22 COLUMN','PIECE',3,0],['NOTES','COLUMNAR 10 COLUMN','PIECE',3,0],
            ['SPECIAL PAPERS','PHOTOPAPER A4 GLOSSY','PACK',20,0],['SPECIAL PAPERS','PHOTOPAPER A4 MATTE','PACK',20,0],['SPECIAL PAPERS','STICKER PAPER A4 GLOSSY','PACK',20,0],['SPECIAL PAPERS','STICKER PAPER A4 MATTE','PACK',20,0],['SPECIAL PAPERS','VELLUM BOARD','PACK',5,0],
            ['ORGANIZERS','EXPANDABLE FOLDER GREEN LONG','PIECE',5,0],['ORGANIZERS','EXPANDABLE FOLDER GREEN SHORT','PIECE',5,0],['ORGANIZERS','BROWN ENVELOPE LONG','PIECE',5,0],['ORGANIZERS','BROWN ENVELOPE SHORT','PIECE',5,0],['ORGANIZERS','PLASTIC ENVELOPE SHORT','PIECE',5,0],['ORGANIZERS','PLASTIC ENVELOPE LONG','PIECE',5,0],['ORGANIZERS','CLEARBOOK BLACK SHORT','PIECE',5,0],['ORGANIZERS','CLEARBOOK BLACK LONG','PIECE',5,0],
            ['INKS','EPSON 003 - BLACK','BOTTLE',5,0],['INKS','EPSON 003 - YELLOW','BOTTLE',5,0],['INKS','EPSON 003 - CYAN','BOTTLE',5,0],['INKS','EPSON 003 - MAGENTA','BOTTLE',5,0],['INKS','EPSON 664 - BLACK','BOTTLE',5,0],['INKS','EPSON 664 - YELLOW','BOTTLE',5,0],['INKS','EPSON 664 - CYAN','BOTTLE',5,0],['INKS','EPSON 664 - MAGENTA','BOTTLE',5,0],['INKS','BROTHER BTD100 - BLACK','BOTTLE',5,0],['INKS','BROTHER BTD100 - YELLOW','BOTTLE',5,0],['INKS','BROTHER BTD100 - CYAN','BOTTLE',5,0],['INKS','BROTHER BTD100 - MAGENTA','BOTTLE',5,0],['INKS','BROTHER BTD60 - BLACK','BOTTLE',5,0],['INKS','BROTHER BT5000 - YELLOW','BOTTLE',5,0],['INKS','BROTHER BT5000 - CYAN','BOTTLE',5,0],['INKS','BROTHER BT5000 - MAGENTA','BOTTLE',5,0],['INKS','STAMP PAD INK BLACK','PIECE',3,0],['INKS','STAMP PAD INK RED','PIECE',3,0],['INKS','STAMP PAD INK BLUE','PIECE',3,0],['INKS','STAMP PAD INK GREEN','PIECE',3,0],['INKS','PERMANENT MARKER REFILL','PIECE',3,0],
            ['CLIPS','PAPER CLIP SMALL','BOX',5,0],['CLIPS','PAPER CLIP BIG','BOX',5,0],['CLIPS','BINDER CLIP','BOX',5,0],
            ['POUCHES','PLAIN WHITE - SMALL','BUNDLE',10,0],['POUCHES','PLAIN WHITE - LARGE','BUNDLE',10,0],
            ['ACCOUNTABLE ITEMS','CALCULATOR','PIECE',5,1],['ACCOUNTABLE ITEMS','STAPLER','PIECE',5,1],['ACCOUNTABLE ITEMS','CUTTER','PIECE',5,1],['ACCOUNTABLE ITEMS','SCISSORS','PIECE',5,1],['ACCOUNTABLE ITEMS','RULER','PIECE',3,1],['ACCOUNTABLE ITEMS','PUNCHER','PIECE',3,1],['ACCOUNTABLE ITEMS','TAPE DISPENSER','PIECE',3,1],['ACCOUNTABLE ITEMS','CASH BOX','PIECE',3,1],['ACCOUNTABLE ITEMS','TUPPERWARE','PIECE',5,1],['ACCOUNTABLE ITEMS','STAMP PAD','PIECE',2,1],
            ['TRASH BAG','TRASH BAG BLACK SMALL','ROLL',30,0],['TRASH BAG','TRASH BAG BLACK LARGE','ROLL',50,0],['TRASH BAG','TRASH BAG BLACK X-LARGE','ROLL',30,0],['TRASH BAG','TRASH BAG CLEAR SMALL','ROLL',5,0],['TRASH BAG','TRASH BAG CLEAR LARGE','ROLL',5,0],
            ['SANITARY','ALCOHOL SCENTED','GALLOON',5,0],['SANITARY','ALCOHOL UNSCENTED','GALLOON',10,0],['SANITARY','FACEMASK','PACK',5,0],
            ['OTHER SUPPLIES','TACT IT','PIECE',5,0],['OTHER SUPPLIES','PUSH PIN','BOX',3,0],['OTHER SUPPLIES','STAPLE WIRE','PACK',30,0],['OTHER SUPPLIES','CUTTER (BLADE ONLY)','TUBE',3,0],['OTHER SUPPLIES','PANALI TWINE (PANALI)','ROLL',3,0],['OTHER SUPPLIES','MIGHTY BOND','PIECE',10,0],['OTHER SUPPLIES','CABLE TIE SMALL','PACK',5,0],['OTHER SUPPLIES','CABLE TIE MEDIUM','PACK',5,0],['OTHER SUPPLIES','CLING WRAP / STRETCH FILM','PIECE',5,0],['OTHER SUPPLIES','CARBON PAPER','PACK',1,0],['OTHER SUPPLIES','AUTOSOL','PIECE',50,0],['OTHER SUPPLIES','LAMINATING FILM A4','PACK',1,0],['OTHER SUPPLIES','LAMINATING FILM LONG','PACK',1,0],['OTHER SUPPLIES','RUBBER BAND SMALL','PACK',3,0],['OTHER SUPPLIES','RUBBER BAND LARGE','PACK',3,0],['OTHER SUPPLIES','WHITEBOARD ERASER','PIECE',3,0]
        ];
    }
}

if (!function_exists('supply_seed_unit_price_rows')) {
    function supply_seed_unit_price_rows() {
        return [
            'BONDPAPER - SHORT' => 180,
            'BONDPAPER - A4' => 195,
            'BONDPAPER - LONG' => 210,
            'NEWSPRINT / GROUNDWOOD - SHORT' => 146,
            'NEWSPRINT / GROUNDWOOD - LONG' => 150,
            'BALLPEN - BLACK' => 6,
            'BALLPEN - RED' => 5,
            'BALLPEN - BLUE' => 5,
            'PENCIL MONGOL #2' => 10,
            'PERMANENT MARKER - BLACK' => 35,
            'PERMANENT MARKER - RED' => 35,
            'WHITEBOARD MARKER - BLACK' => 50,
            'WHITEBOARD MARKER - RED' => 50,
            'HIGHLIGHTER YELLOW' => 18,
            'HIGHLIGHTER GREEN' => 18,
            'HIGHLIGHTER BLUE' => 18,
            'HIGHLIGHTER PURPLE' => 18,
            'HIGHLIGHTER ORANGE' => 18,
            'HIGHLIGHTER PINK' => 18,
            'SCOTCH TAPE - 1 INCH' => 10,
            'SCOTCH TAPE - 1/2 INCH' => 5,
            'PACKAGING TAPE - CLEAR' => 30,
            'PACKAGING TAPE - TAN' => 30,
            'MASKING TAPE - 1 INCH' => 34,
            'MASKING TAPE - 1/2 INCH' => 18,
            'DOUBLE SIDED TAPE - 1 INCH' => 22,
            'DOUBLE SIDED TAPE - 1/2 INCH' => 12,
            'DS ADHESIVE TAPE FOAM - INDOOR' => 70,
            'CORRECTION TAPE' => 17,
            'NOTEBOOK - SMALL' => 18,
            'NOTEBOOK - BIG' => 34,
            'RECORD BOOK 200 LVS' => 55,
            'RECORD BOOK 500 LVS' => 85,
            'STICKY NOTES SMALL' => 22,
            'STICKY NOTES BIG' => 35,
            'PHOTOPAPER A4 GLOSSY' => 80,
            'PHOTOPAPER A4 MATTE' => 80,
            'STICKER PAPER A4 GLOSSY' => 80,
            'STICKER PAPER A4 MATTE' => 80,
            'EXPANDABLE FOLDER GREEN LONG' => 25,
            'EXPANDABLE FOLDER GREEN SHORT' => 23,
            'BROWN ENVELOPE LONG' => 2.5,
            'BROWN ENVELOPE SHORT' => 2,
            'PLASTIC ENVELOPE SHORT' => 8,
            'PLASTIC ENVELOPE LONG' => 10,
            'CLEARBOOK BLACK SHORT' => 25,
            'CLEARBOOK BLACK LONG' => 35,
            'EPSON 003 - BLACK' => 235,
            'EPSON 003 - YELLOW' => 235,
            'EPSON 003 - CYAN' => 235,
            'EPSON 003 - MAGENTA' => 235,
            'EPSON 664 - BLACK' => 240,
            'EPSON 664 - YELLOW' => 240,
            'EPSON 664 - CYAN' => 240,
            'EPSON 664 - MAGENTA' => 240,
            'BROTHER BTD100 - BLACK' => 500,
            'BROTHER BTD100 - YELLOW' => 500,
            'BROTHER BTD100 - CYAN' => 500,
            'BROTHER BTD100 - MAGENTA' => 500,
            'BROTHER BTD60 - BLACK' => 450,
            'BROTHER BT5000 - YELLOW' => 450,
            'BROTHER BT5000 - CYAN' => 450,
            'BROTHER BT5000 - MAGENTA' => 450,
            'STAMP PAD INK BLACK' => 36,
            'STAMP PAD INK RED' => 36,
            'STAMP PAD INK BLUE' => 36,
            'STAMP PAD INK GREEN' => 36,
            'PERMANENT MARKER REFILL' => 50,
            'PAPER CLIP SMALL' => 11,
            'PAPER CLIP BIG' => 23,
            'BINDER CLIP' => 50,
            'PLAIN WHITE - SMALL' => 112,
            'PLAIN WHITE - MEDIUM' => 162.4,
            'PLAIN WHITE - LARGE' => 201.6,
            'PLAIN WHITE - XLARGE' => 246.4,
            'PLAIN BLACK POUCH - SMALL' => 112,
            'PLAIN BLACK POUCH - MEDIUM' => 162.4,
            'PLAIN BLACK POUCH - LARGE' => 201.6,
            'PLAIN BLACK POUCH - XLARGE' => 246.4,
            'CALCULATOR' => 360,
            'STAPLER' => 420,
            'CUTTER' => 15,
            'SCISSORS' => 40,
            'RULER' => 10,
            'PUNCHER' => 145,
            'TAPE DISPENSER' => 420,
            'CASH BOX' => 500,
            'TUPPERWARE' => 200,
            'STAMP PAD' => 100,
            'TRASH BAG BLACK SMALL' => 13.85,
            'TRASH BAG BLACK LARGE' => 40.6,
            'TRASH BAG BLACK X-LARGE' => 56.7,
            'TRASH BAG CLEAR SMALL' => 30,
            'TRASH BAG CLEAR LARGE' => 50,
            'ALCOHOL SCENTED' => 250,
            'ALCOHOL UNSCENTED' => 250,
            'FACEMASK' => 75,
            'TACT IT' => 70,
            'PUSH PIN' => 85,
            'STAPLE WIRE' => 65,
            'CUTTER (BLADE ONLY)' => 20,
            'PANALI TWINE (PANALI)' => 60,
            'MIGHTY BOND' => 65,
            'CABLE TIE SMALL' => 35,
            'CABLE TIE MEDIUM' => 50,
            'CLING WRAP / STRETCH FILM' => 310,
            'CARBON PAPER' => 570,
            'LAMINATING FILM A4' => 400,
            'LAMINATING FILM LONG' => 510,
            'RUBBER BAND SMALL' => 25,
            'RUBBER BAND LARGE' => 50,
            'WHITEBOARD ERASER' => 16,
        ];
    }
}

if (!function_exists('supply_apply_seed_unit_prices')) {
    function supply_apply_seed_unit_prices($conn) {
        if (!supply_column_exists($conn, 'office_supply_items', 'unit_price')) return;
        $priceMap = [];
        foreach (supply_seed_unit_price_rows() as $description => $price) {
            $priceMap[supply_normalize_master_name($description)] = (float)$price;
        }
        if (!$priceMap) return;

        $result = mysqli_query($conn, "SELECT id,item_description FROM office_supply_items WHERE unit_price IS NULL");
        if (!$result) return;
        $stmt = mysqli_prepare($conn, "UPDATE office_supply_items SET unit_price=? WHERE id=? AND unit_price IS NULL");
        if (!$stmt) return;
        while ($row = mysqli_fetch_assoc($result)) {
            $key = supply_normalize_master_name((string)($row['item_description'] ?? ''));
            if ($key === '' || !array_key_exists($key, $priceMap)) continue;
            $price = (float)$priceMap[$key];
            $itemId = intval($row['id']);
            mysqli_stmt_bind_param($stmt, 'di', $price, $itemId);
            mysqli_stmt_execute($stmt);
        }
        mysqli_stmt_close($stmt);
    }
}

if (!function_exists('supply_ensure_schema')) {
    function supply_ensure_schema($conn) {
        $queries = [];
        $queries[] = "CREATE TABLE IF NOT EXISTS office_supply_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            item_code VARCHAR(30) NOT NULL UNIQUE,
            category VARCHAR(100) NOT NULL,
            item_description VARCHAR(180) NOT NULL UNIQUE,
            uom VARCHAR(30) NOT NULL,
            unit_price DECIMAL(12,2) NULL,
            threshold_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            on_hand_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            reserved_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            is_accountable TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_supply_category (category),
            INDEX idx_supply_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS office_supply_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_no VARCHAR(50) NOT NULL UNIQUE,
            branch VARCHAR(50) NOT NULL,
            purpose TEXT NOT NULL,
            date_needed DATE NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'PENDING_ADL_APPROVAL',
            requested_by INT NULL,
            requested_by_email VARCHAR(180) NULL,
            adl_action_by INT NULL,
            adl_action_email VARCHAR(180) NULL,
            adl_notes TEXT NULL,
            adl_action_at DATETIME NULL,
            adl_action_source VARCHAR(20) NULL,
            adl_telegram_notified_at DATETIME NULL,
            adl_telegram_reminded_at DATETIME NULL,
            revision_of_request_id INT NULL,
            admin_processed_by INT NULL,
            admin_processed_email VARCHAR(180) NULL,
            admin_notes TEXT NULL,
            prepared_at DATETIME NULL,
            released_at DATETIME NULL,
            receiver_name VARCHAR(180) NULL,
            receiver_id_number VARCHAR(100) NULL,
            received_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_supply_req_branch (branch),
            INDEX idx_supply_req_status (status),
            INDEX idx_supply_req_created (created_at),
            UNIQUE KEY uniq_supply_revision_source (revision_of_request_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS office_supply_request_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NOT NULL,
            supply_item_id INT NOT NULL,
            requested_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            approved_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            reserved_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            released_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            received_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            usage_reason VARCHAR(60) NULL,
            assigned_to VARCHAR(180) NULL,
            admin_reason VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_supply_req_item (request_id, supply_item_id),
            INDEX idx_supply_item_id (supply_item_id),
            CONSTRAINT fk_supply_req FOREIGN KEY (request_id) REFERENCES office_supply_requests(id) ON DELETE CASCADE,
            CONSTRAINT fk_supply_item FOREIGN KEY (supply_item_id) REFERENCES office_supply_items(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS office_supply_movements (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            supply_item_id INT NOT NULL,
            request_id INT NULL,
            movement_type VARCHAR(40) NOT NULL,
            quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
            before_on_hand DECIMAL(12,2) NOT NULL DEFAULT 0,
            after_on_hand DECIMAL(12,2) NOT NULL DEFAULT 0,
            before_reserved DECIMAL(12,2) NOT NULL DEFAULT 0,
            after_reserved DECIMAL(12,2) NOT NULL DEFAULT 0,
            reference_no VARCHAR(100) NULL,
            reason VARCHAR(255) NULL,
            performed_by INT NULL,
            performed_by_email VARCHAR(180) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_supply_move_item (supply_item_id),
            INDEX idx_supply_move_request (request_id),
            INDEX idx_supply_move_created (created_at),
            CONSTRAINT fk_supply_move_item FOREIGN KEY (supply_item_id) REFERENCES office_supply_items(id),
            CONSTRAINT fk_supply_move_request FOREIGN KEY (request_id) REFERENCES office_supply_requests(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS office_supply_categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL UNIQUE,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_supply_category_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS office_supply_uoms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(30) NOT NULL UNIQUE,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_supply_uom_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS office_supply_item_changes (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            supply_item_id INT NOT NULL,
            change_action VARCHAR(50) NOT NULL,
            before_json LONGTEXT NULL,
            after_json LONGTEXT NULL,
            notes VARCHAR(255) NULL,
            changed_by INT NULL,
            changed_by_email VARCHAR(180) NULL,
            changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_supply_change_item (supply_item_id),
            INDEX idx_supply_change_date (changed_at),
            CONSTRAINT fk_supply_change_item FOREIGN KEY (supply_item_id) REFERENCES office_supply_items(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        /* Monthly Supplies (V2.1042): fixed allotments, monthly kit issues, run-out flags. Additive only. */
        $queries[] = "CREATE TABLE IF NOT EXISTS supply_allotments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            requester_type ENUM('SECTION','BRANCH') NOT NULL,
            requester_name VARCHAR(80) NOT NULL,
            supply_item_id INT NOT NULL,
            qty_per_month DECIMAL(12,2) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_supply_allot (requester_type, requester_name, supply_item_id),
            INDEX idx_supply_allot_item (supply_item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS supply_monthly_issues (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            period CHAR(7) NOT NULL,
            requester_type ENUM('SECTION','BRANCH') NOT NULL,
            requester_name VARCHAR(80) NOT NULL,
            supply_item_id INT NOT NULL,
            planned_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            issued_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
            status ENUM('ISSUED','SKIPPED') NOT NULL,
            kind ENUM('MONTHLY','EXTRA') NOT NULL DEFAULT 'MONTHLY',
            skip_reason VARCHAR(255) NULL,
            receiver_name VARCHAR(120) NULL,
            issued_by INT NULL,
            issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_supply_issue_req (period, requester_type, requester_name),
            INDEX idx_supply_issue_item (supply_item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS supply_runout_flags (
            id INT AUTO_INCREMENT PRIMARY KEY,
            period CHAR(7) NOT NULL,
            requester_type ENUM('SECTION','BRANCH') NOT NULL,
            requester_name VARCHAR(80) NOT NULL,
            supply_item_id INT NOT NULL,
            note VARCHAR(255) NULL,
            status ENUM('OPEN','RESOLVED','DISMISSED') NOT NULL DEFAULT 'OPEN',
            flagged_by INT NULL,
            flagged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            resolved_issue_id BIGINT NULL,
            INDEX idx_supply_flag_status (status, period)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "CREATE TABLE IF NOT EXISTS supply_runout_files (
            id INT AUTO_INCREMENT PRIMARY KEY,
            flag_id INT NOT NULL,
            kind ENUM('BRANCH','ADL') NOT NULL DEFAULT 'BRANCH',
            path VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            mime VARCHAR(100) NULL,
            size INT NOT NULL DEFAULT 0,
            uploaded_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_supply_runout_file_flag (flag_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        // Inventory v1 (tasks/inventory/migrations 001-002): adjust reasons + received DRs.
        $queries[] = "CREATE TABLE IF NOT EXISTS supply_adjust_reasons (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(60) NOT NULL UNIQUE,
            direction ENUM('IN','OUT','BOTH') NOT NULL DEFAULT 'BOTH',
            needs_remarks TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $queries[] = "INSERT IGNORE INTO supply_adjust_reasons (name, direction, needs_remarks) VALUES
            ('Count correction','BOTH',0),('Damaged','OUT',1),('Lost','OUT',1),('Found','IN',0),('Opening balance','BOTH',0),('Expired','OUT',1)";
        $queries[] = "CREATE TABLE IF NOT EXISTS supply_deliveries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dr_no VARCHAR(60) NOT NULL UNIQUE,
            supplier VARCHAR(160) NULL,
            delivered_on DATE NULL,
            remarks VARCHAR(255) NULL,
            received_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        foreach ($queries as $sql) {
            if (!mysqli_query($conn, $sql)) {
                throw new Exception('Unable to initialize Admin Office Supplies tables: ' . mysqli_error($conn));
            }
        }

        // Branch Ran out early goes to the branch ADL first (NONE = section / old rows, then PENDING > RETURNED > APPROVED or REJECTED). Admin only sees NONE and APPROVED.
        supply_add_column_if_missing($conn, 'supply_runout_flags', 'adl_stage', "VARCHAR(10) NOT NULL DEFAULT 'NONE' AFTER status");
        supply_add_column_if_missing($conn, 'supply_runout_flags', 'adl_user_id', "INT NULL AFTER adl_stage");
        supply_add_column_if_missing($conn, 'supply_runout_flags', 'adl_note', "VARCHAR(255) NULL AFTER adl_user_id");
        supply_add_column_if_missing($conn, 'supply_runout_flags', 'adl_site_visit', "TINYINT(1) NOT NULL DEFAULT 0 AFTER adl_note");
        supply_add_column_if_missing($conn, 'supply_runout_flags', 'adl_decided_at', "DATETIME NULL AFTER adl_site_visit");
        supply_add_column_if_missing($conn, 'office_supply_requests', 'adl_action_source', "VARCHAR(20) NULL AFTER adl_action_at");
        supply_add_column_if_missing($conn, 'office_supply_requests', 'adl_telegram_notified_at', "DATETIME NULL AFTER adl_action_source");
        supply_add_column_if_missing($conn, 'office_supply_requests', 'adl_telegram_reminded_at', "DATETIME NULL AFTER adl_telegram_notified_at");
        supply_add_column_if_missing($conn, 'office_supply_requests', 'revision_of_request_id', "INT NULL AFTER adl_telegram_reminded_at");
        /* PATCH 353: identify who owns the request without changing the long-standing Branch field.
           Branch keeps the mandatory ADL route; Stock Control requests go direct to Admin Office. */
        supply_add_column_if_missing($conn, 'office_supply_requests', 'requester_type', "VARCHAR(30) NOT NULL DEFAULT 'BRANCH' AFTER branch");
        mysqli_query($conn, "UPDATE office_supply_requests SET requester_type='BRANCH' WHERE requester_type IS NULL OR TRIM(requester_type)=''");

        /* Correct PATCH 352 if it was deployed: only untouched Branch ADMIN_PENDING rows are
           restored to ADL review. Already prepared/released records are left unchanged to avoid
           disturbing inventory history. New Stock Control direct requests are explicitly tagged
           STOCK_CONTROL and are never affected by this correction. */
        mysqli_query($conn, "UPDATE office_supply_request_items ri INNER JOIN office_supply_requests r ON r.id=ri.request_id SET ri.approved_qty=0 WHERE UPPER(COALESCE(r.requester_type,'BRANCH'))='BRANCH' AND r.status='ADMIN_PENDING' AND r.admin_processed_by IS NULL AND r.prepared_at IS NULL AND r.released_at IS NULL");
        mysqli_query($conn, "UPDATE office_supply_requests SET status='PENDING_ADL_APPROVAL', adl_action_by=NULL, adl_action_email=NULL, adl_notes=NULL, adl_action_at=NULL, adl_action_source=NULL, adl_telegram_notified_at=NULL, adl_telegram_reminded_at=NULL WHERE UPPER(COALESCE(requester_type,'BRANCH'))='BRANCH' AND status='ADMIN_PENDING' AND admin_processed_by IS NULL AND prepared_at IS NULL AND released_at IS NULL");
        /* PATCH 260: Preserve ADL decisions per requested item for mixed approvals. */
        supply_add_column_if_missing($conn, 'office_supply_request_items', 'adl_decision', "VARCHAR(20) NULL AFTER approved_qty");
        supply_add_column_if_missing($conn, 'office_supply_request_items', 'adl_decision_reason', "VARCHAR(500) NULL AFTER adl_decision");
        supply_add_column_if_missing($conn, 'office_supply_request_items', 'adl_action_by', "INT NULL AFTER adl_decision_reason");
        supply_add_column_if_missing($conn, 'office_supply_request_items', 'adl_action_email', "VARCHAR(180) NULL AFTER adl_action_by");
        supply_add_column_if_missing($conn, 'office_supply_request_items', 'adl_action_at', "DATETIME NULL AFTER adl_action_email");
        supply_add_column_if_missing($conn, 'office_supply_request_items', 'adl_action_source', "VARCHAR(20) NULL AFTER adl_action_at");
        $revisionIndex = mysqli_query($conn, "SHOW INDEX FROM office_supply_requests WHERE Key_name='uniq_supply_revision_source'");
        if (!$revisionIndex || mysqli_num_rows($revisionIndex) === 0) {
            if (!mysqli_query($conn, "ALTER TABLE office_supply_requests ADD UNIQUE KEY uniq_supply_revision_source (revision_of_request_id)")) {
                throw new Exception('Unable to add the revised-request duplicate protection: ' . mysqli_error($conn));
            }
        }
        $unitPriceColumnAdded = supply_add_column_if_missing($conn, 'office_supply_items', 'unit_price', "DECIMAL(12,2) NULL AFTER uom");
        supply_add_column_if_missing($conn, 'office_supply_items', 'target_stock_qty', "DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER threshold_qty");
        supply_add_column_if_missing($conn, 'office_supply_items', 'preferred_supplier', "VARCHAR(180) NULL AFTER is_accountable");
        supply_add_column_if_missing($conn, 'office_supply_items', 'search_aliases', "TEXT NULL AFTER preferred_supplier");
        supply_add_column_if_missing($conn, 'office_supply_items', 'item_photo_path', "VARCHAR(255) NULL AFTER search_aliases");
        supply_add_column_if_missing($conn, 'office_supply_items', 'merged_into_item_id', "INT NULL AFTER item_photo_path");
        supply_add_column_if_missing($conn, 'office_supply_items', 'merged_at', "DATETIME NULL AFTER merged_into_item_id");
        supply_add_column_if_missing($conn, 'office_supply_movements', 'original_movement_id', "BIGINT NULL AFTER reason");
        supply_add_column_if_missing($conn, 'office_supply_movements', 'reversed_at', "DATETIME NULL AFTER created_at");
        supply_add_column_if_missing($conn, 'office_supply_movements', 'reversed_by', "INT NULL AFTER reversed_at");
        supply_add_column_if_missing($conn, 'office_supply_movements', 'reversed_by_email', "VARCHAR(180) NULL AFTER reversed_by");
        supply_add_column_if_missing($conn, 'office_supply_movements', 'reversal_movement_id', "BIGINT NULL AFTER reversed_by_email");
        supply_add_column_if_missing($conn, 'office_supply_movements', 'reversal_reason', "VARCHAR(255) NULL AFTER reversal_movement_id");

        $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM office_supply_items");
        $countRow = $countResult ? mysqli_fetch_assoc($countResult) : ['total' => 0];
        $seededSupplyItems = false;
        if (intval($countRow['total'] ?? 0) === 0) {
            $seededSupplyItems = true;
            $stmt = mysqli_prepare($conn, "INSERT INTO office_supply_items (item_code, category, item_description, uom, threshold_qty, is_accountable) VALUES (?, ?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception('Unable to prepare supply master seeding.');
            $index = 1;
            foreach (supply_seed_rows() as $row) {
                $code = 'SUP-' . str_pad((string)$index, 4, '0', STR_PAD_LEFT);
                $category = $row[0]; $description = $row[1]; $uom = $row[2];
                $threshold = (float)$row[3]; $accountable = (int)$row[4];
                mysqli_stmt_bind_param($stmt, 'ssssdi', $code, $category, $description, $uom, $threshold, $accountable);
                if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to seed supply item: ' . $description);
                $index++;
            }
            mysqli_stmt_close($stmt);
        }
        if ($unitPriceColumnAdded || $seededSupplyItems) supply_apply_seed_unit_prices($conn);
        supply_sync_master_lists($conn);
    }
}

if (!function_exists('supply_log_activity')) {
    function supply_log_activity($conn, $action, $reference, $details) {
        if (!supply_table_exists($conn, 'activity_logs')) return;
        $uid = intval($_SESSION['user_id'] ?? 0);
        $email = (string)($_SESSION['email'] ?? '');
        $role = (string)($_SESSION['role'] ?? '');
        $branch = (string)($_SESSION['branch'] ?? '');
        $module = 'ADMIN_SUPPLIES';
        $stmt = mysqli_prepare($conn, "INSERT INTO activity_logs (user_id, user_email, role, branch, module, action, reference_code, details) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'isssssss', $uid, $email, $role, $branch, $module, $action, $reference, $details);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
}

if (!function_exists('supply_generate_movement_reference')) {
    function supply_generate_movement_reference($conn, $prefix = 'MOV') {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]+/', '', (string)$prefix));
        if ($prefix === '') $prefix = 'MOV';
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $reference = $prefix . '-' . date('Ymd-His') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            $safe = mysqli_real_escape_string($conn, $reference);
            $result = mysqli_query($conn, "SELECT id FROM office_supply_movements WHERE reference_no='{$safe}' LIMIT 1");
            if (!$result || mysqli_num_rows($result) === 0) return $reference;
        }
        throw new Exception('Unable to generate a unique stock movement reference.');
    }
}

if (!function_exists('supply_add_movement')) {
    function supply_add_movement($conn, $itemId, $requestId, $type, $qty, $beforeOnHand, $afterOnHand, $beforeReserved, $afterReserved, $reference, $reason, $originalMovementId = 0) {
        $uid = intval($_SESSION['user_id'] ?? 0);
        $email = (string)($_SESSION['email'] ?? '');
        $stmt = mysqli_prepare($conn, "INSERT INTO office_supply_movements (supply_item_id, request_id, movement_type, quantity, before_on_hand, after_on_hand, before_reserved, after_reserved, reference_no, reason, original_movement_id, performed_by, performed_by_email) VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?)");
        if (!$stmt) throw new Exception('Unable to prepare inventory movement.');
        mysqli_stmt_bind_param($stmt, 'iisdddddssiis', $itemId, $requestId, $type, $qty, $beforeOnHand, $afterOnHand, $beforeReserved, $afterReserved, $reference, $reason, $originalMovementId, $uid, $email);
        if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to record inventory movement.');
        $movementId = intval(mysqli_insert_id($conn));
        mysqli_stmt_close($stmt);
        return $movementId;
    }
}

if (!function_exists('supply_request_no')) {
    function supply_request_no($conn) {
        for ($i = 0; $i < 20; $i++) {
            $no = 'SUP-' . date('Ymd-His') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            $safe = mysqli_real_escape_string($conn, $no);
            $result = mysqli_query($conn, "SELECT id FROM office_supply_requests WHERE request_no = '{$safe}' LIMIT 1");
            if (!$result || mysqli_num_rows($result) === 0) return $no;
        }
        throw new Exception('Unable to generate supply request number.');
    }
}

if (!function_exists('supply_status_label')) {
    function supply_status_label($status) {
        $status = strtoupper(trim((string)$status));
        $labels = [
            'ADMIN_PENDING' => 'For Admin Office',
            'PENDING_ADL_APPROVAL' => 'Waiting for ADL',
            'ADL_APPROVED' => 'Approved',
            'ADL_PARTIALLY_APPROVED' => 'Partially Approved',
            'ADL_REJECTED' => 'Declined',
            'RETURNED_FOR_REVISION' => 'Needs Revision',
            'PROCESSING' => 'Processing',
            'READY_FOR_RELEASE' => 'Ready for Release',
            'PARTIALLY_RELEASED' => 'Partially Released',
            'RELEASED' => 'Released',
            'COMPLETED' => 'Received',
            'CANCELLED' => 'Cancelled',
        ];
        if (isset($labels[$status])) return $labels[$status];
        return ucwords(strtolower(str_replace('_', ' ', $status)));
    }
}

if (!function_exists('supply_status_class')) {
    function supply_status_class($status) {
        $status = strtoupper((string)$status);
        if (in_array($status, ['COMPLETED','ADL_APPROVED','RELEASED'], true)) return 'green';
        if (in_array($status, ['ADMIN_PENDING','PENDING_ADL_APPROVAL','ADL_PARTIALLY_APPROVED','PROCESSING','READY_FOR_RELEASE','PARTIALLY_RELEASED'], true)) return 'orange';
        if (in_array($status, ['RETURNED_FOR_REVISION'], true)) return 'blue';
        if (in_array($status, ['ADL_REJECTED','CANCELLED'], true)) return 'red';
        return 'gray';
    }
}
?>
