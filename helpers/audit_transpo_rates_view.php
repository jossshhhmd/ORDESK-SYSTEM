<?php /* V2.863: P2P transpo rates (Transpo Liquidation, P2P rates tab, V2.964). Managers, TC and Admin can read; only TC or System Admin can change. Required by audit_transpo_view.php. */
$atrEdit = $canManage && acal_can_reset_import();
$atrReady = atr_ready($conn);
$atrRates = $atrReady ? atr_rates($conn, false) : [];
$atrBranches = $atrReady && $atrEdit ? acal_branch_suggestions($conn)['branches'] : [];
$atrImp = $atrReady && $atrEdit ? atr_import_session_valid() : null;
$atrIsClosed = function ($code) use ($atrEdit, $atrBranches) { return $atrEdit && (string) $code !== '' && !isset($atrBranches[$code]); };
$atrClosedBadge = ' <span class="atr-closed">Closed / not in branch list</span>';
// Inline "Show route" panel: outbound, return, vehicle. Opened by [data-atr-route-toggle] in audit_calendar.js.
$atrRoute = function ($id, $route, $back, $vehicle) {
    $row = function ($k, $t) { return '<p><b>' . $k . ':</b> ' . ((string) $t !== '' ? acal_h($t) : '<span class="meta">Not provided</span>') . '</p>'; };
    return '<button type="button" class="btn atr-route-btn" data-atr-route-toggle aria-expanded="false" aria-controls="' . acal_h($id) . '">Show route</button>'
        . '<div class="atr-route" id="' . acal_h($id) . '" hidden>' . $row('Route', $route) . $row('Return route', $back) . $row('Vehicle', $vehicle) . '</div>';
};
$atrRateFields = function (array $r) use ($atrBranches) {
    $opts = '<option value="">Choose a branch</option>';
    $cur = (string) ($r['branch_code'] ?? '');
    if ($cur !== '' && !isset($atrBranches[$cur])) {
        $opts .= '<option value="' . acal_h($cur) . '" selected>' . acal_h($cur) . ' (closed / not in branch list)</option>';
    }
    foreach ($atrBranches as $code => $b) {
        $opts .= '<option value="' . acal_h($code) . '"' . ((string) ($r['branch_code'] ?? '') === (string) $code ? ' selected' : '') . '>' . acal_h(implode(' · ', array_filter([$code, $b['company'], $b['area']]))) . '</option>';
    }
    $v = function ($k) use ($r) { return acal_h((string) ($r[$k] ?? '')); };
    $fare = atr_cents((string) ($r['fare_amount'] ?? '0'));
    $meal = atr_cents((string) ($r['meal_amount'] ?? '0'));
    $money = 'inputmode="decimal" pattern="\d{1,5}(\.\d{1,2})?" title="0 to 99999.99, up to 2 decimals" required';
    return '<div class="acmi-grid atr-edit" data-atr-total-scope>'
        . '<label class="atr-s3">Branch <span class="meta">(Company and Area fill in from the branch)</span><select name="branch_code" required>' . $opts . '</select></label>'
        . '<label>Fare (PHP)<input name="fare_amount" ' . $money . ' data-atr-fare value="' . atr_dec($fare) . '"></label>'
        . '<label>Meal (PHP)<input name="meal_amount" ' . $money . ' data-atr-meal value="' . atr_dec($meal) . '"></label>'
        . '<p class="atr-total">Total <output data-atr-total>' . atr_money($fare + $meal) . '</output></p>'
        . '<label class="atr-s6">Route<input name="route_label" maxlength="120" required placeholder="H.O - Jose" value="' . $v('route_label') . '"></label>'
        . '<label class="atr-s3">Vehicle / notes <span class="meta">(optional)</span><input name="vehicle_notes" maxlength="255" value="' . $v('vehicle_notes') . '"></label>'
        . '<label class="atr-s3">Return route <span class="meta">(optional)</span><textarea name="route_back" rows="3" maxlength="255">' . $v('route_back') . '</textarea></label>'
        . '<input type="hidden" name="active" value="0"><label class="acmi-check atr-s4"><input type="checkbox" name="active" value="1"' . (($r['active'] ?? 1) ? ' checked' : '') . '> Active (used for new releases)</label>'
        . '<label class="atr-s2">Order<input type="number" name="sort" min="0" max="100000" value="' . (int) ($r['sort'] ?? 999) . '"></label></div>';
};
?>
<!-- patch-v2.863-transpo-rates -->
<div class="panel acmi atr-rates" id="transpo-rates">
    <div class="section-title"><div><h2>P2P transpo rates</h2><div class="meta">Fare and meal per branch trip from Head Office. A release keeps the rate it was prepared with, so later changes never alter old releases. Rates are deactivated, not deleted.<?php if (!$atrEdit) echo ' Only the Audit Team Coordinator or System Admin can change rates.'; ?></div></div></div>
    <?php if (!$atrReady): ?>
        <p class="atr-note" role="status"><?php echo $atrEdit ? acal_h(atr_notice()) : 'Not available yet.'; ?></p>
    <?php else: ?>
        <?php if ($atrEdit): ?>
        <section class="atr-import" aria-labelledby="atr-import-h">
            <h3 id="atr-import-h">Import rates from Excel</h3>
            <p class="meta">Upload the P2P workbook (.xlsx). You see a preview first; nothing is saved until you confirm. Rates are never deleted.</p>
            <form class="atr-import-form" method="post" enctype="multipart/form-data" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_import_preview">
                <label>Excel file (.xlsx)<input type="file" name="import_file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></label>
                <button class="btn btn-primary" type="submit">Preview import</button>
            </form>
            <?php if ($atrImp): $c = $atrImp['counts']; $n = (int) $c['NEW'] + (int) $c['UPDATED']; ?>
            <p class="atr-chips" role="status">
                <span class="atr-chip is-new"><?php echo (int) $c['NEW']; ?> new</span>
                <span class="atr-chip is-updated"><?php echo (int) $c['UPDATED']; ?> updated</span>
                <span class="atr-chip"><?php echo (int) $c['UNCHANGED']; ?> unchanged</span>
                <span class="atr-chip"><?php echo (int) $c['SKIPPED']; ?> skipped</span>
                <?php if ((int) $c['WARN'] > 0): ?><span class="atr-chip is-warn"><?php echo (int) $c['WARN']; ?> with warnings</span><?php endif; ?>
            </p>
            <div class="atr-table-wrap"><table class="atr-table">
                <caption>Preview of <?php echo acal_h($atrImp['filename']); ?></caption>
                <thead><tr><th scope="col">Status</th><th scope="col">Branch</th><th scope="col">Route</th><th scope="col" class="num">Fare</th><th scope="col" class="num">Meal</th><th scope="col" class="num">Total</th><th scope="col">Changes / notes</th></tr></thead>
                <tbody>
                <?php foreach ($atrImp['rows'] as $i => $p):
                    $o = $p['old'] ?? null; $chg = [];
                    if (is_array($o)) {
                        foreach (['fare' => 'Fare', 'meal' => 'Meal', 'route_label' => 'Route', 'vehicle_notes' => 'Vehicle', 'route_back' => 'Return route'] as $k => $lab) {
                            if ((string) ($o[$k] ?? '') !== (string) ($p[$k] ?? '')) {
                                $chg[] = $lab . ': ' . (string) ($o[$k] ?? '') . ' → ' . (string) ($p[$k] ?? '');
                            }
                        }
                    }
                    $cls = ['NEW' => 'atr-settled', 'UPDATED' => 'atr-released', 'UNCHANGED' => '', 'SKIPPED' => 'atr-liquidated'][$p['status']] ?? '';
                    $lbl = ['NEW' => 'New', 'UPDATED' => 'Updated', 'UNCHANGED' => 'Unchanged', 'SKIPPED' => 'Skipped'][$p['status']] ?? (string) $p['status']; ?>
                <tr>
                    <td data-label="Status"><span class="atr-status <?php echo $cls; ?>"><?php echo acal_h($lbl); ?></span></td>
                    <td data-label="Branch"><b><?php echo acal_h($p['branch']); ?></b><span class="meta"><?php echo acal_h(implode(' · ', array_filter([$p['company'], $p['area']]))); ?></span><?php if (!empty($p['closed'])) echo $atrClosedBadge; ?></td>
                    <td data-label="Route"><?php echo acal_h($p['route_label']); ?><?php echo $atrRoute('atr-prow-' . (int) $i, $p['route_label'], $p['route_back'], $p['vehicle_notes']); ?></td>
                    <td class="num" data-label="Fare"><?php echo acal_h($p['fare']); ?></td>
                    <td class="num" data-label="Meal"><?php echo acal_h($p['meal']); ?></td>
                    <td class="num" data-label="Total"><?php echo acal_h($p['total']); ?></td>
                    <td data-label="Changes / notes"><span class="meta">Excel row <?php echo (int) $p['excel_row']; ?></span><?php foreach ($chg as $t): ?><span class="meta"><?php echo acal_h($t); ?></span><?php endforeach; ?><?php if ((string) $p['reason'] !== ''): ?><span class="meta"><?php echo acal_h($p['reason']); ?></span><?php endif; ?><?php if ((string) $p['warn'] !== ''): ?><span class="atr-flag"><?php echo acal_h($p['warn']); ?></span><?php endif; ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <div class="actions">
                <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_import_confirm"><input type="hidden" name="token" value="<?php echo acal_h($atrImp['token']); ?>">
                    <button class="btn btn-primary" type="submit"<?php if (!$n) echo ' disabled'; ?>><?php echo $n ? 'Confirm import (' . $n . ' change' . ($n === 1 ? '' : 's') . ')' : 'Nothing to import'; ?></button>
                </form>
                <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_import_cancel"><button class="btn" type="submit">Cancel</button></form>
            </div>
            <?php endif; ?>
        </section>
        <details class="acmi-item acmi-add"<?php if (!$atrRates) echo ' open'; ?>><summary><b>+ Add rate</b></summary>
            <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_save_rate"><input type="hidden" name="rate_id" value="0">
                <?php echo $atrRateFields(['active' => 1]); ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Add rate</button></div>
            </form>
        </details>
        <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112"><script src="assets/ordesk-select.js?v=2.863" data-scope=".atr-rates" defer></script>
        <?php endif; ?>
        <?php if (!$atrRates): ?><p class="atr-empty" role="status">No P2P rates yet.<?php if ($atrEdit) echo ' Add a rate below.'; ?></p><?php endif; ?>
        <?php foreach ($atrRates as $r): ?>
        <details class="acmi-item"><summary class="atr-sum"><b class="atr-code"><?php echo acal_h($r['branch_code']); ?></b><span class="atr-route-line"><?php echo acal_h($r['route_label']); ?></span><span class="atr-money">PHP <?php echo acal_h(atr_money(atr_cents($r['total']))); ?></span><span class="atr-sub"><?php echo acal_h(implode(' · ', array_filter([$r['company'], $r['area']]))); ?><?php if (!$r['active']): ?> <span class="acmi-off">Inactive</span><?php endif; ?><?php if ($atrIsClosed($r['branch_code'])) echo $atrClosedBadge; ?></span></summary>
            <?php if ($atrEdit): ?>
            <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_save_rate"><input type="hidden" name="rate_id" value="<?php echo (int) $r['id']; ?>">
                <?php echo $atrRateFields($r); ?>
                <div class="actions atr-actions"><button class="btn btn-primary" type="submit">Save rate</button><button class="btn" type="button" data-atr-cancel>Cancel</button></div>
            </form>
            <?php else: ?>
            <p class="meta">Fare <?php echo acal_h(atr_money(atr_cents($r['fare_amount']))); ?> · Meal <?php echo acal_h(atr_money(atr_cents($r['meal_amount']))); ?><?php if ((string) $r['vehicle_notes'] !== '') echo ' · ' . acal_h($r['vehicle_notes']); ?></p>
            <?php echo $atrRoute('atr-route-' . (int) $r['id'], $r['route_label'], $r['route_back'] ?? '', $r['vehicle_notes']); ?>
            <?php endif; ?>
        </details>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
