<?php
/** Item detail storage; aggregate parent remains the existing reporting identity. */
function aci_ensure_schema($conn) {
    acd_query($conn, "CREATE TABLE IF NOT EXISTS audit_charge_item_details (
        charge_id INT NOT NULL PRIMARY KEY,
        items_json LONGTEXT NOT NULL,
        CONSTRAINT fk_aci_charge FOREIGN KEY (charge_id)
            REFERENCES audit_charge_monitoring(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function aci_load($conn, $id) {
    $pair = acd_pair($conn, $id);
    $id = intval($pair ? $pair['financial_charge_id'] : $id);
    $result = acd_query($conn, "SELECT items_json FROM audit_charge_item_details WHERE charge_id={$id}");
    $row = mysqli_fetch_assoc($result);
    return $row ? json_decode($row['items_json'], true, 512, JSON_THROW_ON_ERROR) : [];
}

function aci_decimal($value, $label, $allowZero = false) {
    if (!is_scalar($value) || !preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', trim((string)$value))) {
        throw new Exception($label . ' must be a valid number with at most two decimal places.');
    }
    $parts = explode('.', trim((string)$value));
    $scaled = intval($parts[0]) * 100 + intval(str_pad($parts[1] ?? '', 2, '0'));
    if (!$allowZero && $scaled <= 0) throw new Exception($label . ' must be greater than zero.');
    return $scaled;
}

function aci_prepare($category, $raw, $oldItems, $existing) {
    if (!is_array($raw) || count($raw) < 1 || count($raw) > 100) throw new Exception('Enter between 1 and 100 items.');
    $items = [];
    $total = 0;
    foreach (array_values($raw) as $index => $input) {
        if (!is_array($input)) throw new Exception('Invalid item data.');
        $item = [];
        foreach (['detail_category','negative_category','positive_category','code','code_negative','code_positive','particular'] as $field) {
            if (isset($input[$field]) && !is_scalar($input[$field])) throw new Exception('Invalid item field.');
            $value = trim((string)($input[$field] ?? ''));
            $limit = in_array($field, ['code','particular'], true) ? 255 : (strpos($field, 'category') !== false ? 160 : 180);
            if (strlen($value) > $limit) throw new Exception('Item ' . ($index + 1) . ': field is too long.');
            $item[$field] = strpos($field, 'category') !== false ? strtoupper($value) : $value;
        }
        $old = $oldItems[$index] ?? (count($raw) === 1 ? $existing : null);
        if ($old) $old['category'] = $existing['category'] ?? '';
        if ($category === 'SR') {
            $item['detail_category'] = $item['code'] = $item['particular'] = '';
            if ($item['code_negative'] === '' || $item['code_positive'] === '') throw new Exception('Each SR item requires both variance codes.');
            $negative = aci_decimal($input['qty_negative'] ?? '', 'Negative quantity');
            $positive = aci_decimal($input['qty_positive'] ?? '', 'Positive quantity');
            $item['qty_negative'] = $negative / 100;
            $item['qty_positive'] = $positive / 100;
            $item['quantity'] = max($negative, $positive) / 100;
            $item['unit_price'] = null;
            $cents = aci_decimal($input['amount'] ?? '', 'SR amount');
        } else {
            $item['negative_category'] = $item['positive_category'] = $item['code_negative'] = $item['code_positive'] = '';
            $item['qty_negative'] = $item['qty_positive'] = 0;
            if ($category === 'ACCOUNTABILITY' && $item['particular'] === '') throw new Exception('Each Accountability item requires Particular.');
            if ($category !== 'ACCOUNTABILITY' && $item['code'] === '' && $item['particular'] === '') throw new Exception('Each item requires a Code / Description or Particular / Details.');
            $qty = aci_decimal($input['quantity'] ?? '', 'Quantity');
            $price = aci_decimal($input['unit_price'] ?? '', 'Unit price');
            $item['quantity'] = $qty / 100;
            $item['unit_price'] = $price / 100;
            $cents = intdiv($qty * $price + 50, 100);
        }
        if ($cents <= 0) throw new Exception('Each item amount must be greater than zero.');
        acd_entry_validate($category, $item['detail_category'], $item['negative_category'], $item['positive_category'], $old);
        $item['amount'] = $cents / 100;
        $total += $cents;
        $items[] = $item;
    }
    if ($total > 99999999999900) throw new Exception('Total charge amount exceeds the supported limit.');
    if (strlen(json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 60000) {
        throw new Exception('Item details are too long. Shorten the descriptions or split the entry.');
    }
    $summary = $items[0];
    $summary['charge_amount'] = $total / 100;
    $summary['quantity'] = array_sum(array_column($items, 'quantity'));
    $summary['qty_negative'] = array_sum(array_column($items, 'qty_negative'));
    $summary['qty_positive'] = array_sum(array_column($items, 'qty_positive'));
    if (count($items) > 1) {
        if ($category === 'SR') {
            $summary['negative_category'] = $summary['positive_category'] = 'MULTIPLE';
            $summary['code_negative'] = $summary['code_positive'] = count($items) . ' items (see details)';
        } else {
            $summary['detail_category'] = 'MULTIPLE';
            $summary['code'] = $summary['particular'] = count($items) . ' items (see details)';
        }
    }
    return [$items, $summary];
}

function aci_save($conn, $id, $items, $userId, $userEmail, $status) {
    $json = json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $id = intval($id);
    acd_query($conn, "INSERT INTO audit_charge_item_details (charge_id,items_json) VALUES ({$id}," . acm_q($conn, $json) . ")
        ON DUPLICATE KEY UPDATE items_json=VALUES(items_json)");
    $record = acm_get_record($conn, $id);
    acd_log($conn, $id, $record['record_no'], 'SAVE_ITEM_DETAILS', $status, $status, aci_activity_text($items), $userId, $userEmail);
}

function aci_render($conn, $record) {
    $items = aci_load($conn, intval($record['id']));
    if (!$items) return;
    echo '<section class="drawer-section"><h3>Charge Items</h3>';
    foreach ($items as $index => $item) {
        echo '<div class="drawer-source"><div class="drawer-info drawer-wide"><label>Item ' . ($index + 1) . '</label>';
        if ($item['unit_price'] === null) {
            echo '<strong>' . acm_h($item['negative_category'] . ' / ' . $item['positive_category']) . '</strong></div>';
            echo '<div class="drawer-info"><label>Negative Code / Qty</label><strong>' . acm_h($item['code_negative']) . ' / ' . acm_number($item['qty_negative']) . '</strong></div>';
            echo '<div class="drawer-info"><label>Positive Code / Qty</label><strong>' . acm_h($item['code_positive']) . ' / ' . acm_number($item['qty_positive']) . '</strong></div>';
        } else {
            echo '<strong>' . acm_h($item['detail_category']) . '</strong></div>';
            echo '<div class="drawer-info drawer-wide"><label>Code / Particular</label><strong>' . acm_h($item['code'] . ' / ' . $item['particular']) . '</strong></div>';
            echo '<div class="drawer-info"><label>Quantity × Unit Price</label><strong>' . acm_number($item['quantity']) . ' × ' . acm_money($item['unit_price']) . '</strong></div>';
        }
        echo '<div class="drawer-info"><label>Item Amount</label><strong>' . acm_money($item['amount']) . '</strong></div></div>';
    }
    echo '</section>';
}

/** Readable Activity History text: "<n> items" header line, then one line per item. Also reads old rows that stored the raw items JSON. */
function aci_activity_text($items) {
    if (is_string($items)) { $items = json_decode($items, true); }
    if (!is_array($items) || !$items) return '';
    $lines = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $name = isset($it['unit_price']) && $it['unit_price'] !== null
            ? trim(($it['detail_category'] ?? '') . ' - ' . (($it['particular'] ?? '') !== '' ? $it['particular'] : ($it['code'] ?? '')), ' -')
            : trim(($it['negative_category'] ?? '') . ' / ' . ($it['positive_category'] ?? ''), ' /');
        $price = $it['unit_price'] ?? null;
        $lines[] = ($name !== '' ? $name : 'Item') . ' | ' . ($price !== null ? (float)($it['quantity'] ?? 0) . ' x P' . number_format((float)$price, 2) : 'P' . number_format((float)($it['amount'] ?? 0), 2));
    }
    return implode("\n", $lines);
}
