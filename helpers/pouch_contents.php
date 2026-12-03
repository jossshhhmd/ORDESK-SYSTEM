<?php
/* PATCH V2 369: Barcode Request pouch source support. */
/* PATCH V2 327: Authoritative Pouch Contents service.
 * One Pouch ID -> one stable item list for every role and lifecycle screen.
 */

if (!function_exists('pouch_contents_table_exists')) {
    function pouch_contents_table_exists($conn, $table) {
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $res = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('pouch_contents_column_exists')) {
    function pouch_contents_column_exists($conn, $table, $column) {
        $safeTable = str_replace('`', '', (string)$table);
        $safeColumn = mysqli_real_escape_string($conn, (string)$column);
        $res = mysqli_query($conn, "SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
        return $res && mysqli_num_rows($res) > 0;
    }
}

if (!function_exists('pouch_contents_ensure_schema')) {
    function pouch_contents_ensure_schema($conn) {
        $snapshotSql = "CREATE TABLE IF NOT EXISTS pouch_dispatch_items (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            pouch_id INT NOT NULL,
            pouch_item_id INT NOT NULL,
            pouch_code VARCHAR(80) NOT NULL,
            item_source VARCHAR(30) NOT NULL,
            item_code VARCHAR(255) NULL,
            description TEXT NULL,
            quantity DECIMAL(14,2) NOT NULL DEFAULT 0,
            unit_label VARCHAR(30) NULL,
            stock_request_id INT NULL,
            stock_request_item_id INT NULL,
            linked_request_no VARCHAR(100) NULL,
            requested_text VARCHAR(120) NULL,
            release_text VARCHAR(120) NULL,
            attachment_path VARCHAR(255) NULL,
            attachment_name VARCHAR(255) NULL,
            added_by INT NULL,
            added_by_name VARCHAR(255) NULL,
            added_at DATETIME NULL,
            captured_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_pouch_dispatch_item (pouch_id, pouch_item_id),
            KEY idx_pouch_dispatch_pouch (pouch_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        if (!mysqli_query($conn, $snapshotSql)) {
            throw new RuntimeException('Unable to initialize pouch dispatch contents.');
        }

        $batchSql = "CREATE TABLE IF NOT EXISTS pouch_item_save_batches (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            pouch_id INT NOT NULL,
            submission_token CHAR(32) NOT NULL,
            created_by INT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_pouch_item_save_batch (pouch_id, submission_token),
            KEY idx_pouch_item_save_batch_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        if (!mysqli_query($conn, $batchSql)) {
            throw new RuntimeException('Unable to initialize Additional Item save protection.');
        }

        /* PATCH 328: source_type is explicit and stable. Zero-valued legacy link fields are
           not valid Stock Request relationships and must never cause Additional Items to be deleted. */
        if (!pouch_contents_column_exists($conn, 'pouch_items', 'source_type')) {
            if (!mysqli_query($conn, "ALTER TABLE pouch_items ADD source_type VARCHAR(30) NULL AFTER is_pasabay")) {
                throw new RuntimeException('Unable to add pouch item source tracking.');
            }
        }
        @mysqli_query($conn, "UPDATE pouch_items SET stock_request_id=NULL WHERE stock_request_id IS NOT NULL AND stock_request_id<=0");
        @mysqli_query($conn, "UPDATE pouch_items SET stock_request_item_id=NULL WHERE stock_request_item_id IS NOT NULL AND stock_request_item_id<=0");
        if (!pouch_contents_column_exists($conn, 'pouch_items', 'barcode_request_id')) {
            @mysqli_query($conn, "ALTER TABLE pouch_items ADD barcode_request_id INT NULL AFTER stock_request_item_id");
        }
        /* V2.1010: certificate rows keep CERTIFICATE_REQUEST; column missing = SQL unchanged. */
        $hasCert = pouch_contents_column_exists($conn, 'pouch_items', 'certificate_request_id');
        @mysqli_query($conn, "UPDATE pouch_items
            SET source_type=CASE
                " . ($hasCert ? "WHEN COALESCE(certificate_request_id,0)>0 THEN 'CERTIFICATE_REQUEST'" : "") . "
                WHEN COALESCE(barcode_request_id,0)>0 THEN 'BARCODE_REQUEST'
                WHEN COALESCE(is_pasabay,0)=1 THEN 'ADDITIONAL_ITEM'
                WHEN COALESCE(stock_request_id,0)>0 OR COALESCE(stock_request_item_id,0)>0 THEN 'STOCK_REQUEST'
                ELSE 'ADDITIONAL_ITEM'
            END
            WHERE source_type IS NULL OR source_type='' OR source_type NOT IN ('STOCK_REQUEST','BARCODE_REQUEST'," . ($hasCert ? "'CERTIFICATE_REQUEST'," : "") . "'ADDITIONAL_ITEM')");

        /* Keep the legacy UI flag synchronized for backward compatibility only. */
        if (pouch_contents_column_exists($conn, 'pouch_items', 'is_pasabay')) {
            @mysqli_query($conn, "UPDATE pouch_items
                SET is_pasabay=1
                WHERE stock_request_id IS NULL
                  AND stock_request_item_id IS NULL
                  AND barcode_request_id IS NULL
                  " . ($hasCert ? "AND certificate_request_id IS NULL" : "") . "
                  AND COALESCE(is_pasabay,0)<>1");
        }
    }
}

if (!function_exists('pouch_contents_qty_text')) {
    function pouch_contents_qty_text($qty, $unit = '') {
        $qty = (float)$qty;
        $num = rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
        $u = strtoupper(trim((string)$unit));
        if (in_array($u, ['PCS','PC','UNIT'], true)) return $num . ' ' . (abs($qty - 1.0) < 0.00001 ? 'pc' : 'pcs');
        if (in_array($u, ['LITER','LITERS'], true)) return $num . ' ' . (abs($qty - 1.0) < 0.00001 ? 'Liter' : 'Liters');
        if (in_array($u, ['GRAM','G'], true)) return $num . ' g';
        if ($u === 'ML') return $num . ' ML';
        return $u !== '' ? $num . ' ' . trim((string)$unit) : $num;
    }
}

if (!function_exists('pouch_contents_pouch')) {
    function pouch_contents_pouch($conn, $pouchId) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM pouches WHERE id=? LIMIT 1");
        if (!$stmt) return null;
        $id = (int)$pouchId;
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('pouch_contents_claim_save_batch')) {
    function pouch_contents_claim_save_batch($conn, $pouchId, $token, $userId) {
        $token = strtolower(trim((string)$token));
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            throw new RuntimeException('Invalid Additional Item submission. Please reopen the pouch and try again.');
        }
        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO pouch_item_save_batches (pouch_id,submission_token,created_by) VALUES (?,?,NULLIF(?,0))");
        if (!$stmt) throw new RuntimeException('Unable to protect this save request.');
        $pouchId = (int)$pouchId; $userId = (int)$userId;
        mysqli_stmt_bind_param($stmt, 'isi', $pouchId, $token, $userId);
        if (!mysqli_stmt_execute($stmt)) {
            $err = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            throw new RuntimeException('Unable to protect this save request' . ($err ? ': ' . $err : '.'));
        }
        $inserted = mysqli_stmt_affected_rows($stmt) === 1;
        mysqli_stmt_close($stmt);
        return $inserted;
    }
}

if (!function_exists('pouch_contents_requested_text')) {
    function pouch_contents_requested_text($row) {
        if (function_exists('stockreq_branch_requested_text')) {
            return stockreq_branch_requested_text([
                'unit_type' => $row['linked_unit_type'] ?? ($row['unit_type'] ?? 'UNIT'),
                'size_ml' => $row['linked_size_ml'] ?? ($row['size_ml'] ?? null),
                'requested_qty' => $row['linked_requested_qty'] ?? ($row['requested_qty'] ?? 0),
            ]);
        }
        return pouch_contents_qty_text((float)($row['linked_requested_qty'] ?? $row['requested_qty'] ?? 0), (string)($row['unit_label'] ?? ''));
    }
}

if (!function_exists('pouch_contents_release_text')) {
    function pouch_contents_release_text($row, $releaseBase = null) {
        if ($releaseBase === null) $releaseBase = (float)($row['linked_release_qty'] ?? $row['stock_release_qty'] ?? $row['quantity'] ?? 0);
        if (function_exists('stockreq_branch_release_text')) {
            $source = $row;
            if (!isset($source['unit_type']) && isset($row['linked_unit_type'])) $source['unit_type'] = $row['linked_unit_type'];
            if (!isset($source['size_ml']) && isset($row['linked_size_ml'])) $source['size_ml'] = $row['linked_size_ml'];
            return stockreq_branch_release_text($source, (float)$releaseBase);
        }
        return pouch_contents_qty_text((float)$releaseBase, (string)($row['unit_label'] ?? ''));
    }
}

/* Reconcile Draft request-linked rows into pouch_items. pouch_items is the canonical physical item table.
   This runs by Pouch ID only and never by viewer role. */
if (!function_exists('pouch_contents_reconcile_request_items')) {
    function pouch_contents_reconcile_request_items($conn, $pouchId) {
        $pouchId = (int)$pouchId;
        $pouch = pouch_contents_pouch($conn, $pouchId);
        if (!$pouch || strtoupper(trim((string)($pouch['status'] ?? ''))) !== 'DRAFT' || (int)($pouch['request_linked'] ?? 0) !== 1) return;
        if (!pouch_contents_table_exists($conn, 'stock_requests') || !pouch_contents_table_exists($conn, 'stock_request_items')) return;

        $sql = "SELECT sr.id AS request_id,sr.request_no,sr.branch,
                       sri.*
                FROM stock_requests sr
                INNER JOIN stock_request_items sri ON sri.request_id=sr.id
                WHERE sr.pouch_id=?
                  AND sr.request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION')
                ORDER BY sr.id ASC,sri.id ASC";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) throw new RuntimeException('Unable to load linked Stock Request items.');
        mysqli_stmt_bind_param($stmt, 'i', $pouchId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $expected = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $releaseBase = function_exists('stockreq_branch_release_base_qty')
                ? (float)stockreq_branch_release_base_qty($row)
                : (float)($row['stock_release_qty'] ?? 0);
            if ($releaseBase <= 0) continue;
            $requestItemId = (int)$row['id'];
            $expected[$requestItemId] = true;
            $requestId = (int)$row['request_id'];
            $pouchCode = (string)($pouch['pouch_code'] ?? '');
            $itemName = (string)($row['item_name'] ?? $row['item_code'] ?? 'Item');
            $stockCode = (string)($row['item_code'] ?? '');
            $unit = function_exists('stockreq_branch_base_unit') ? (string)stockreq_branch_base_unit($row) : (string)($row['unit_type'] ?? 'UNIT');
            $category = 'Stock Request ' . (string)$row['request_no'] . ' • Requested ' . pouch_contents_requested_text($row) . ' • Release ' . pouch_contents_release_text($row, $releaseBase);

            $find = mysqli_prepare($conn, "SELECT id,pouch_id FROM pouch_items WHERE stock_request_item_id=? LIMIT 1 FOR UPDATE");
            if (!$find) throw new RuntimeException('Unable to reconcile a linked pouch item.');
            mysqli_stmt_bind_param($find, 'i', $requestItemId);
            mysqli_stmt_execute($find);
            $fr = mysqli_stmt_get_result($find);
            $existing = $fr ? mysqli_fetch_assoc($fr) : null;
            mysqli_stmt_close($find);

            if ($existing) {
                $update = mysqli_prepare($conn, "UPDATE pouch_items
                    SET pouch_id=?,stock_request_id=?,pouch_code=?,source_branch='SM',item_code=?,stock_item_code=?,category=?,quantity=?,unit_label=?,is_pasabay=0,source_type='STOCK_REQUEST'
                    WHERE id=?");
                if (!$update) throw new RuntimeException('Unable to align a linked pouch item.');
                $id = (int)$existing['id'];
                mysqli_stmt_bind_param($update, 'iissssdsi', $pouchId,$requestId,$pouchCode,$itemName,$stockCode,$category,$releaseBase,$unit,$id);
                if (!mysqli_stmt_execute($update)) {
                    $err = mysqli_stmt_error($update); mysqli_stmt_close($update);
                    throw new RuntimeException('Unable to align a linked pouch item' . ($err ? ': ' . $err : '.'));
                }
                mysqli_stmt_close($update);
            } else {
                $insert = mysqli_prepare($conn, "INSERT INTO pouch_items
                    (pouch_id,stock_request_id,stock_request_item_id,pouch_code,source_branch,item_code,stock_item_code,category,quantity,unit_label,is_pasabay,source_type,added_by)
                    VALUES (?,?,?,?,'SM',?,?,?,?,?,0,'STOCK_REQUEST',NULL)");
                if (!$insert) throw new RuntimeException('Unable to restore a linked pouch item.');
                mysqli_stmt_bind_param($insert, 'iiissssds', $pouchId,$requestId,$requestItemId,$pouchCode,$itemName,$stockCode,$category,$releaseBase,$unit);
                if (!mysqli_stmt_execute($insert)) {
                    $err = mysqli_stmt_error($insert); mysqli_stmt_close($insert);
                    throw new RuntimeException('Unable to restore a linked pouch item' . ($err ? ': ' . $err : '.'));
                }
                mysqli_stmt_close($insert);
            }
        }
        mysqli_stmt_close($stmt);

        /* Remove only stale request-linked rows from this Draft. Additional Items are never touched. */
        $linkedRows = mysqli_prepare($conn, "SELECT id,stock_request_item_id FROM pouch_items WHERE pouch_id=? AND source_type='STOCK_REQUEST' AND COALESCE(stock_request_item_id,0)>0 FOR UPDATE");
        if ($linkedRows) {
            mysqli_stmt_bind_param($linkedRows, 'i', $pouchId);
            mysqli_stmt_execute($linkedRows);
            $lr = mysqli_stmt_get_result($linkedRows);
            $stale = [];
            while ($lr && ($r = mysqli_fetch_assoc($lr))) {
                $iid = (int)$r['stock_request_item_id'];
                if (!isset($expected[$iid])) $stale[] = (int)$r['id'];
            }
            mysqli_stmt_close($linkedRows);
            foreach ($stale as $id) {
                $del = mysqli_prepare($conn, "DELETE FROM pouch_items WHERE id=? AND pouch_id=? AND source_type='STOCK_REQUEST' AND COALESCE(stock_request_item_id,0)>0");
                if ($del) { mysqli_stmt_bind_param($del, 'ii', $id, $pouchId); mysqli_stmt_execute($del); mysqli_stmt_close($del); }
            }
        }
    }
}

if (!function_exists('pouch_contents_live')) {
    function pouch_contents_live($conn, $pouchId, $reconcile = true, $strict = false) {
        $pouchId = (int)$pouchId;
        if ($reconcile) pouch_contents_reconcile_request_items($conn, $pouchId);
        $certJoin = pouch_contents_certificate_join($conn);
        $sql = "SELECT pi.*,
                       COALESCE(sr.request_no,br.request_no" . ($certJoin !== '' ? ",cr.request_no" : "") . ") AS linked_request_no,
                       br.barcode_for_label AS barcode_label,
                       br.barcode_for_type AS barcode_type,
                       br.requested_qty AS barcode_requested_qty,
                       br.prepared_qty AS barcode_prepared_qty,
                       sri.item_name AS linked_item_name,
                       sri.requested_qty AS linked_requested_qty,
                       sri.stock_release_qty AS linked_release_qty,
                       sri.unit_type AS linked_unit_type,
                       sri.size_ml AS linked_size_ml,
                       u.full_name AS added_by_name
                FROM pouch_items pi
                LEFT JOIN stock_requests sr ON sr.id=pi.stock_request_id
                LEFT JOIN stock_request_items sri ON sri.id=pi.stock_request_item_id
                LEFT JOIN barcode_requests br ON br.id=pi.barcode_request_id
                {$certJoin}
                LEFT JOIN users u ON u.id=pi.added_by
                WHERE pi.pouch_id=?
                ORDER BY CASE WHEN COALESCE(pi.stock_request_item_id,0)>0 OR COALESCE(pi.stock_request_id,0)>0 THEN 0 ELSE 1 END, pi.id ASC";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) { if($strict) throw new RuntimeException('Unable to read pouch contents. Please try again.'); return []; }
        mysqli_stmt_bind_param($stmt, 'i', $pouchId);
        if (!mysqli_stmt_execute($stmt) && $strict) { mysqli_stmt_close($stmt); throw new RuntimeException('Unable to read pouch contents. Please try again.'); }
        $res = mysqli_stmt_get_result($stmt);
        if (!$res && $strict) { mysqli_stmt_close($stmt); throw new RuntimeException('Unable to read pouch contents. Please try again.'); }
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $hasStockLink = (int)($row['stock_request_item_id'] ?? 0) > 0 || (int)($row['stock_request_id'] ?? 0) > 0;
            $hasBarcodeLink = (int)($row['barcode_request_id'] ?? 0) > 0;
            $storedSource = strtoupper(trim((string)($row['source_type'] ?? '')));
            $source = ($storedSource === 'BARCODE_REQUEST' || $hasBarcodeLink) ? 'BARCODE_REQUEST' : (($storedSource === 'STOCK_REQUEST' || $hasStockLink) ? 'STOCK_REQUEST' : 'ADDITIONAL_ITEM');
            if ($storedSource === 'CERTIFICATE_REQUEST' || (int)($row['certificate_request_id'] ?? 0) > 0) $source = 'CERTIFICATE_REQUEST';
            $unit = trim((string)($row['unit_label'] ?? ''));
            if ($unit === '') $unit = 'PCS';
            $row['pouch_item_id'] = (int)($row['id'] ?? 0);
            $row['source_type'] = $source;
            $row['content_source'] = $source === 'ADDITIONAL_ITEM' ? 'ADDITIONAL' : $source;
            $row['display_item_name'] = $source === 'BARCODE_REQUEST' ? trim((string)($row['barcode_label'] ?: $row['item_code'] ?: 'Barcode Request')) : ($source === 'CERTIFICATE_REQUEST' ? 'Certificate Request ' . ($row['linked_request_no'] ?: $row['item_code']) : trim((string)($row['item_code'] ?: ($row['linked_item_name'] ?? 'Item'))));
            $row['display_description'] = $source === 'STOCK_REQUEST' ? '' : trim((string)($row['category'] ?? ''));
            $row['display_unit'] = $unit;
            $row['display_requested'] = $source === 'STOCK_REQUEST' ? pouch_contents_requested_text($row) : ($source === 'BARCODE_REQUEST' ? pouch_contents_qty_text((float)($row['barcode_requested_qty'] ?? 0), 'PCS') : ($source === 'CERTIFICATE_REQUEST' ? pouch_contents_qty_text((float)($row['quantity'] ?? 0), 'PCS') : ''));
            $row['display_release'] = $source === 'STOCK_REQUEST' ? pouch_contents_release_text($row, (float)($row['quantity'] ?? 0)) : (((float)($row['quantity'] ?? 0) > 0) ? pouch_contents_qty_text((float)$row['quantity'], $unit) : '—');
            $rows[(int)$row['pouch_item_id']] = $row;
        }
        mysqli_stmt_close($stmt);
        return array_values($rows);
    }
}

if (!function_exists('pouch_contents_snapshot')) {
    function pouch_contents_snapshot($conn, $pouchId, $strict = false) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM pouch_dispatch_items WHERE pouch_id=? ORDER BY id ASC");
        if (!$stmt) { if($strict) throw new RuntimeException('Unable to read pouch contents. Please try again.'); return []; }
        $pouchId = (int)$pouchId;
        mysqli_stmt_bind_param($stmt, 'i', $pouchId);
        if (!mysqli_stmt_execute($stmt) && $strict) { mysqli_stmt_close($stmt); throw new RuntimeException('Unable to read pouch contents. Please try again.'); }
        $res = mysqli_stmt_get_result($stmt);
        if (!$res && $strict) { mysqli_stmt_close($stmt); throw new RuntimeException('Unable to read pouch contents. Please try again.'); }
        $rows = [];
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $id = (int)($row['pouch_item_id'] ?? 0);
            if ($id <= 0) continue;
            $rows[$id] = [
                'id'=>$id,'pouch_item_id'=>$id,'pouch_id'=>(int)$row['pouch_id'],
                'item_code'=>(string)($row['item_code'] ?? ''),'category'=>(string)($row['description'] ?? ''),
                'quantity'=>(float)($row['quantity'] ?? 0),'unit_label'=>(string)($row['unit_label'] ?? ''),
                'stock_request_id'=>$row['stock_request_id'],'stock_request_item_id'=>$row['stock_request_item_id'],
                'linked_request_no'=>(string)($row['linked_request_no'] ?? ''),
                'attachment_path'=>(string)($row['attachment_path'] ?? ''),'attachment_name'=>(string)($row['attachment_name'] ?? ''),
                'added_by'=>$row['added_by'],'added_by_name'=>(string)($row['added_by_name'] ?? ''),'created_at'=>$row['added_at'],
                'source_type'=>(string)($row['item_source'] ?? 'ADDITIONAL_ITEM'),'content_source'=>(in_array((string)($row['item_source'] ?? ''), ['STOCK_REQUEST','BARCODE_REQUEST','CERTIFICATE_REQUEST'], true) ? (string)$row['item_source'] : 'ADDITIONAL'),
                'display_item_name'=>(string)($row['item_code'] ?? 'Item'),'display_description'=>(string)($row['description'] ?? ''),
                'display_unit'=>(string)($row['unit_label'] ?? ''),'display_requested'=>(string)($row['requested_text'] ?? ''),
                'display_release'=>(string)($row['release_text'] ?? ''),
            ];
        }
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

/* V2.1010: LEFT JOIN for Certificate Requests, or '' when the table/column is not installed yet. */
function pouch_contents_certificate_join($conn) {
    $table = mysqli_query($conn, "SHOW TABLES LIKE 'certificate_requests'");
    return $table && mysqli_num_rows($table) > 0 && pouch_contents_column_exists($conn, 'pouch_items', 'certificate_request_id')
        ? 'LEFT JOIN certificate_requests cr ON cr.id=pi.certificate_request_id' : '';
}

/* PATCH V2.696: read-only reference index. Caller supplies ONLY authorized, filtered pouches.
   Match the authoritative reader's stable-ID snapshot precedence without reconciliation. */
function pouch_contents_search_references($conn, $pouches) {
    $statuses = [];
    $references = [];
    foreach ($pouches as $pouch) {
        $id = (int)($pouch['id'] ?? 0);
        if ($id <= 0) continue;
        $statuses[$id] = strtoupper(trim((string)($pouch['status'] ?? '')));
        $references[$id] = [];
    }
    foreach (array_chunk(array_keys($statuses), 200) as $ids) {
        // IDs are integers derived from the authorized server dataset, never raw GET values.
        $in = implode(',', $ids);
        $seen = [];
        $snapshot = mysqli_query($conn, "SELECT pouch_id,pouch_item_id,item_code,linked_request_no
            FROM pouch_dispatch_items WHERE pouch_id IN ($in) ORDER BY id ASC");
        if (!$snapshot) throw new RuntimeException('Unable to read pouch reference snapshots.');
        while ($row = mysqli_fetch_assoc($snapshot)) {
            $pid = (int)$row['pouch_id'];
            $itemId = (int)$row['pouch_item_id'];
            if ($statuses[$pid] === 'DRAFT' || $itemId <= 0) continue;
            // Last snapshot for a stable ID wins, just as pouch_contents_snapshot().
            $seen[$pid][$itemId] = [(string)$row['item_code'], (string)$row['linked_request_no']];
        }
        mysqli_free_result($snapshot);
        $certJoin = pouch_contents_certificate_join($conn);
        $live = mysqli_query($conn, "SELECT pi.id,pi.pouch_id,pi.source_type,pi.barcode_request_id,pi.item_code,
                br.barcode_for_label AS barcode_label,sri.item_name AS linked_item_name,
                COALESCE(sr.request_no,br.request_no" . ($certJoin !== '' ? ",cr.request_no" : "") . ") AS linked_request_no
            FROM pouch_items pi
            LEFT JOIN stock_requests sr ON sr.id=pi.stock_request_id
            LEFT JOIN stock_request_items sri ON sri.id=pi.stock_request_item_id
            LEFT JOIN barcode_requests br ON br.id=pi.barcode_request_id
            {$certJoin}
            WHERE pi.pouch_id IN ($in) ORDER BY pi.id ASC");
        if (!$live) throw new RuntimeException('Unable to read pouch references.');
        while ($row = mysqli_fetch_assoc($live)) {
            $pid = (int)$row['pouch_id'];
            $itemId = (int)$row['id'];
            if ($itemId <= 0 || isset($seen[$pid][$itemId])) continue;
            $barcode = strtoupper(trim((string)$row['source_type'])) === 'BARCODE_REQUEST'
                || (int)$row['barcode_request_id'] > 0;
            // Same display-name fallback as pouch_contents_live(); no numeric ID search.
            $name = $barcode
                ? ($row['barcode_label'] ?: $row['item_code'] ?: 'Barcode Request')
                : (strtoupper(trim((string)$row['source_type'])) === 'CERTIFICATE_REQUEST'
                    ? 'Certificate Request ' . ($row['linked_request_no'] ?: $row['item_code'])
                    : ($row['item_code'] ?: ($row['linked_item_name'] ?? 'Item')));
            $seen[$pid][$itemId] = [trim((string)$name), (string)$row['linked_request_no']];
        }
        mysqli_free_result($live);
        foreach ($seen as $pid => $items) {
            $values = [];
            foreach ($items as $fields) {
                foreach ($fields as $value) {
                    if ($value !== '') $values[$value] = $value;
                }
            }
            $references[$pid] = array_values($values);
        }
    }
    return $references;
}

/* THE authoritative reader. No role is accepted as an argument by design. */
if (!function_exists('getPouchContents')) {
    function getPouchContents($conn, $pouchId, $strict = false) {
        $pouchId = (int)$pouchId;
        $pouch = pouch_contents_pouch($conn, $pouchId);
        if (!$pouch) { if($strict) throw new RuntimeException('Unable to read the delivery pouch. Please try again.'); return []; }
        $status = strtoupper(trim((string)($pouch['status'] ?? '')));
        if ($status === 'DRAFT') return pouch_contents_live($conn, $pouchId, true, $strict);

        $snapshot = pouch_contents_snapshot($conn, $pouchId, $strict);
        $live = pouch_contents_live($conn, $pouchId, false, $strict);
        $byId = $snapshot;
        /* Legacy/self-heal: if an older partial snapshot missed a stable pouch_item_id,
           include the immutable live row. Add-item endpoints reject non-Draft pouches. */
        foreach ($live as $row) {
            $id = (int)($row['pouch_item_id'] ?? $row['id'] ?? 0);
            if ($id > 0 && !isset($byId[$id])) $byId[$id] = $row;
        }
        uasort($byId, function($a,$b){
            $rank=function($row){$s=(string)($row['content_source']??'');return $s==='STOCK_REQUEST'?0:($s==='BARCODE_REQUEST'?1:($s==='CERTIFICATE_REQUEST'?2:3));};
            $sa = $rank($a);
            $sb = $rank($b);
            if ($sa !== $sb) return $sa <=> $sb;
            return ((int)($a['pouch_item_id'] ?? 0)) <=> ((int)($b['pouch_item_id'] ?? 0));
        });
        return array_values($byId);
    }
}

if (!function_exists('capturePouchContentsForDispatch')) {
    function capturePouchContentsForDispatch($conn, $pouchId) {
        $pouchId = (int)$pouchId;
        $pouch = pouch_contents_pouch($conn, $pouchId);
        if (!$pouch || strtoupper(trim((string)($pouch['status'] ?? ''))) !== 'DRAFT') {
            throw new RuntimeException('Pouch contents can only be captured from a Draft pouch.');
        }
        $items = pouch_contents_live($conn, $pouchId, true);
        if (!$items) throw new RuntimeException('Cannot dispatch an empty pouch.');

        $clear = mysqli_prepare($conn, "DELETE FROM pouch_dispatch_items WHERE pouch_id=?");
        if (!$clear) throw new RuntimeException('Unable to prepare pouch contents snapshot.');
        mysqli_stmt_bind_param($clear, 'i', $pouchId);
        if (!mysqli_stmt_execute($clear)) { mysqli_stmt_close($clear); throw new RuntimeException('Unable to refresh pouch contents snapshot.'); }
        mysqli_stmt_close($clear);

        $sql = "INSERT INTO pouch_dispatch_items
            (pouch_id,pouch_item_id,pouch_code,item_source,item_code,description,quantity,unit_label,
             stock_request_id,stock_request_item_id,linked_request_no,requested_text,release_text,
             attachment_path,attachment_name,added_by,added_by_name,added_at)
            VALUES (?,?,?,?,?,?,?,?,NULLIF(?,0),NULLIF(?,0),?,?,?,?,?,NULLIF(?,0),?,NULLIF(?,''))";
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) throw new RuntimeException('Unable to prepare pouch contents snapshot.');
        $savedIds = [];
        foreach ($items as $item) {
            $pouchItemId=(int)($item['pouch_item_id'] ?? $item['id'] ?? 0);
            if ($pouchItemId <= 0 || isset($savedIds[$pouchItemId])) { mysqli_stmt_close($stmt); throw new RuntimeException('Invalid or duplicate pouch item identifier during dispatch.'); }
            $savedIds[$pouchItemId]=true;
            $pouchCode=(string)($pouch['pouch_code'] ?? '');$source=(string)($item['source_type'] ?? (($item['content_source'] ?? '')==='STOCK_REQUEST'?'STOCK_REQUEST':'ADDITIONAL_ITEM'));
            $itemName=(string)($item['display_item_name'] ?? 'Item');$description=(string)($item['display_description'] ?? '');
            $qty=(float)($item['quantity'] ?? 0);$unit=(string)($item['display_unit'] ?? '');
            $requestId=(int)($item['stock_request_id'] ?? 0);$requestItemId=(int)($item['stock_request_item_id'] ?? 0);
            $requestNo=(string)($item['linked_request_no'] ?? '');$requested=(string)($item['display_requested'] ?? '');$release=(string)($item['display_release'] ?? '');
            $attachmentPath=(string)($item['attachment_path'] ?? '');$attachmentName=(string)($item['attachment_name'] ?? '');
            $addedBy=(int)($item['added_by'] ?? 0);$addedByName=(string)($item['added_by_name'] ?? '');$addedAt=(string)($item['created_at'] ?? '');
            mysqli_stmt_bind_param($stmt, 'iissssdsiisssssiss', $pouchId,$pouchItemId,$pouchCode,$source,$itemName,$description,$qty,$unit,$requestId,$requestItemId,$requestNo,$requested,$release,$attachmentPath,$attachmentName,$addedBy,$addedByName,$addedAt);
            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) {
                $err=mysqli_stmt_error($stmt);mysqli_stmt_close($stmt);
                throw new RuntimeException('Unable to preserve complete pouch contents' . ($err ? ': ' . $err : '.'));
            }
        }
        mysqli_stmt_close($stmt);
        $count = mysqli_prepare($conn, "SELECT COUNT(*) total,COUNT(DISTINCT pouch_item_id) distinct_total FROM pouch_dispatch_items WHERE pouch_id=?");
        if (!$count) throw new RuntimeException('Unable to verify pouch contents snapshot.');
        mysqli_stmt_bind_param($count,'i',$pouchId);mysqli_stmt_execute($count);$cr=mysqli_stmt_get_result($count);$row=$cr?mysqli_fetch_assoc($cr):null;mysqli_stmt_close($count);
        if (!$row || (int)$row['total'] !== count($items) || (int)$row['distinct_total'] !== count($items)) {
            throw new RuntimeException('Pouch contents snapshot is incomplete. Dispatch was cancelled.');
        }
        return $items;
    }
}
