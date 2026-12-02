<?php
/** Linked manual charges. Imported and bulk records retain their existing workflow. */
function acd_query($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if ($result === false) throw new Exception('Unable to save linked Charges Details.');
    return $result;
}

function acd_ensure_schema($conn) {
    acd_query($conn, "CREATE TABLE IF NOT EXISTS audit_charge_details_links (
        financial_charge_id INT NOT NULL PRIMARY KEY,
        employee_charge_id INT NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_acd_financial FOREIGN KEY (financial_charge_id)
            REFERENCES audit_charge_monitoring(id) ON DELETE RESTRICT,
        CONSTRAINT fk_acd_employee FOREIGN KEY (employee_charge_id)
            REFERENCES audit_charge_monitoring(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function acd_pair($conn, $id) {
    $id = intval($id);
    $result = acd_query($conn, "SELECT financial_charge_id, employee_charge_id
        FROM audit_charge_details_links WHERE financial_charge_id={$id} OR employee_charge_id={$id}");
    return mysqli_fetch_assoc($result) ?: null;
}

/** Caller owns the transaction. Always lock in financial / employee order. */
function acd_lock($conn, $id) {
    $id = intval($id);
    $pair = acd_pair($conn, $id);
    $ids = $pair ? [intval($pair['financial_charge_id']), intval($pair['employee_charge_id'])] : [$id];
    foreach ($ids as $chargeId) {
        $result = acd_query($conn, "SELECT id, category, status FROM audit_charge_monitoring WHERE id={$chargeId} FOR UPDATE");
        $row = mysqli_fetch_assoc($result);
        if (!$row) throw new Exception('Charge record not found.');
        if ($pair && $chargeId === intval($pair['employee_charge_id']) && $row['category'] !== 'EMPLOYEE') {
            throw new Exception('Invalid employee link. Contact System Support.');
        }
    }
    return $ids[0];
}

function acd_log($conn, $chargeId, $recordNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail) {
    $stmt = mysqli_prepare($conn, 'INSERT INTO audit_charge_monitoring_logs
        (charge_id,record_no,action,old_status,new_status,details,user_id,user_email) VALUES (?,?,?,?,?,?,?,?)');
    if (!$stmt) throw new Exception('Unable to prepare charge history.');
    try {
        mysqli_stmt_bind_param($stmt, 'isssssis', $chargeId, $recordNo, $action, $oldStatus, $newStatus, $details, $userId, $userEmail);
        if (!mysqli_stmt_execute($stmt)) throw new Exception('Unable to save charge history.');
    } finally {
        mysqli_stmt_close($stmt);
    }
}

/** Copy shared details without changing either identity or imported history. */
function acd_sync($conn, $financialId, $userId, $userEmail, $action, $create = false) {
    $financialId = intval($financialId);
    $pair = acd_pair($conn, $financialId);
    if (!$pair && !$create) return;
    $result = acd_query($conn, "SELECT * FROM audit_charge_monitoring WHERE id={$financialId}");
    $financial = mysqli_fetch_assoc($result);
    if (!$financial || !in_array($financial['category'], ['LOST_PRODUCT','SR','ACCOUNTABILITY','OTHER_CHARGES'], true)) {
        throw new Exception('Select a valid Charges Type.');
    }
    $columns = [
        'detail_category','negative_category','positive_category','transaction_date',
        'report_year','report_month','report_quarter','business_group','area_ho',
        'branch_section','company','control_no','employee_code','employee_name',
        'employee_status','charge_status','code','code_negative','qty_negative',
        'code_positive','qty_positive','particular','charge_amount','status','remarks',
        'attachment_path','attachment_name','duplicate_override','posted_by','posted_by_email',
        'posted_at','closed_at','submitter_department','submitter_section','submitter_branch'
    ];
    if ($pair) {
        $employeeId = intval($pair['employee_charge_id']);
        $result = acd_query($conn, "SELECT record_no,status FROM audit_charge_monitoring WHERE id={$employeeId} FOR UPDATE");
        $employee = mysqli_fetch_assoc($result);
        if (!$employee) throw new Exception('Linked employee charge is missing.');
        $assignments = array_map(function ($column) { return "e.`{$column}`=f.`{$column}`"; }, $columns);
        acd_query($conn, 'UPDATE audit_charge_monitoring e JOIN audit_charge_monitoring f ON f.id=' . $financialId .
            ' SET ' . implode(',', $assignments) . ",e.quantity=1 WHERE e.id={$employeeId} AND e.category='EMPLOYEE'");
        $oldStatus = $employee['status'];
        $recordNo = $employee['record_no'];
    } else {
        $recordNo = acm_record_no($conn, 'EMPLOYEE');
        $names = implode(',', array_map(function ($column) { return '`' . $column . '`'; }, $columns));
        acd_query($conn, 'INSERT INTO audit_charge_monitoring (record_no,category,quantity,created_by,created_by_email,' . $names .
            ') SELECT ' . acm_q($conn, $recordNo) . ",'EMPLOYEE',1," . intval($userId) . ',' . acm_q($conn, $userEmail) . ',' .
            $names . " FROM audit_charge_monitoring WHERE id={$financialId}");
        if (mysqli_affected_rows($conn) !== 1) throw new Exception('Unable to create employee charge.');
        $employeeId = intval(mysqli_insert_id($conn));
        acd_query($conn, "INSERT INTO audit_charge_details_links (financial_charge_id,employee_charge_id) VALUES ({$financialId},{$employeeId})");
        $oldStatus = '';
    }
    // Billing flow: the linked Employee Charge follows the financial charge. While Billing has not approved, it carries a
    // marker (PENDING_LINK, shown "For Receiving") that no Billing queue or bell lists, so the bell is not doubled; dashboards DO count it from submit (see acm_counted_sql). DRAFT stays DRAFT so the copy is private too.
    $bs = (string)($financial['billing_status'] ?? '');
    // RETURNED copy = RETURNED_LINK: not counted (like its main charge) and not 'RETURNED', so the submitter's Returned bell/badge is not doubled.
    $mirrorBs = $bs === '' ? 'NULL' : (in_array($bs, ['APPROVED', 'CANCELLED', 'RECEIVED', 'DRAFT'], true) ? "'{$bs}'" : ($bs === 'RETURNED' ? "'RETURNED_LINK'" : "'PENDING_LINK'"));
    acd_query($conn, "UPDATE audit_charge_monitoring SET billing_status={$mirrorBs} WHERE id={$employeeId} AND category='EMPLOYEE'");
    acd_log($conn, $employeeId, $recordNo, $action, $oldStatus, $financial['status'],
        'Linked Charges Details: ' . $financial['record_no'], $userId, $userEmail);
}

/** Mirror the per-charge settlement so each record retains its own correct balance. */
function acd_sync_settlement($conn, $financialId, $settlementId) {
    $pair = acd_pair($conn, $financialId);
    if (!$pair) return;
    $employeeId = intval($pair['employee_charge_id']);
    $settlementId = intval($settlementId);
    acd_query($conn, "INSERT INTO audit_charge_monitoring_settlements
        (charge_id,settlement_type,amount,settlement_date,reference_no,remarks,created_by,created_by_email)
        SELECT {$employeeId},settlement_type,amount,settlement_date,reference_no,remarks,created_by,created_by_email
        FROM audit_charge_monitoring_settlements WHERE id={$settlementId} AND charge_id=" . intval($financialId));
    if (mysqli_affected_rows($conn) !== 1) throw new Exception('Unable to link settlement.');
}
