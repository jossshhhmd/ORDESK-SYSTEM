<?php /* V2.863: P2P transpo rates (Audit Settings). Everyone on this page can read; only TC or System Admin can change. Required by audit_calendar.php (view=import). */
$atrEdit = $canManage && acal_can_reset_import();
$atrReady = atr_ready($conn);
$atrRates = $atrReady ? atr_rates($conn, false) : [];
$atrBranches = $atrReady && $atrEdit ? acal_branch_suggestions($conn)['branches'] : [];
$atrRateFields = function (array $r) use ($atrBranches) {
    $opts = '<option value="">Choose a branch</option>';
    foreach ($atrBranches as $code => $b) {
        $opts .= '<option value="' . acal_h($code) . '"' . ((string) ($r['branch_code'] ?? '') === (string) $code ? ' selected' : '') . '>' . acal_h(implode(' · ', array_filter([$code, $b['company'], $b['area']]))) . '</option>';
    }
    $v = function ($k) use ($r) { return acal_h((string) ($r[$k] ?? '')); };
    $fare = atr_cents((string) ($r['fare_amount'] ?? '0'));
    $meal = atr_cents((string) ($r['meal_amount'] ?? '0'));
    $money = 'inputmode="decimal" pattern="\d{1,5}(\.\d{1,2})?" title="0 to 99999.99, up to 2 decimals" required';
    return '<div class="acmi-grid" data-atr-total-scope>'
        . '<label>Branch <span class="meta">(Company and Area fill in from the branch)</span><select name="branch_code" required>' . $opts . '</select></label>'
        . '<label>Route<input name="route_label" maxlength="120" required placeholder="H.O - Jose" value="' . $v('route_label') . '"></label>'
        . '<label>Vehicle / notes <span class="meta">(optional)</span><input name="vehicle_notes" maxlength="190" value="' . $v('vehicle_notes') . '"></label>'
        . '<label>Fare (PHP)<input name="fare_amount" ' . $money . ' data-atr-fare value="' . atr_dec($fare) . '"></label>'
        . '<label>Meal (PHP)<input name="meal_amount" ' . $money . ' data-atr-meal value="' . atr_dec($meal) . '"></label>'
        . '<p class="atr-total">Total <output data-atr-total>' . atr_money($fare + $meal) . '</output></p>'
        . '<label>Order<input type="number" name="sort" min="0" max="100000" value="' . (int) ($r['sort'] ?? 999) . '"></label>'
        . '<input type="hidden" name="active" value="0"><label class="acmi-check"><input type="checkbox" name="active" value="1"' . (($r['active'] ?? 1) ? ' checked' : '') . '> Active (used for new releases)</label></div>';
};
?>
<!-- patch-v2.863-transpo-rates -->
<div class="panel acmi atr-rates" id="transpo-rates">
    <div class="section-title"><div><h2>P2P transpo rates</h2><div class="meta">Fare and meal per branch trip from Head Office. A release keeps the rate it was prepared with, so later changes never alter old releases. Rates are deactivated, not deleted.<?php if (!$atrEdit) echo ' Only the Audit Team Coordinator or System Admin can change rates.'; ?></div></div></div>
    <?php if (!$atrReady): ?>
        <p class="atr-note" role="status"><?php echo $atrEdit ? acal_h(atr_notice()) : 'Not available yet.'; ?></p>
    <?php else: ?>
        <?php if (!$atrRates): ?><p class="atr-empty" role="status">No P2P rates yet.<?php if ($atrEdit) echo ' Add a rate below.'; ?></p><?php endif; ?>
        <?php foreach ($atrRates as $r): ?>
        <details class="acmi-item"><summary><b><?php echo acal_h($r['branch_code']); ?></b> <span class="meta"><?php echo acal_h(implode(' · ', array_filter([$r['route_label'], $r['company'], $r['area']]))); ?></span> <span class="atr-money">PHP <?php echo acal_h(atr_money(atr_cents($r['total']))); ?></span><?php if (!$r['active']): ?> <span class="acmi-off">Inactive</span><?php endif; ?></summary>
            <?php if ($atrEdit): ?>
            <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_save_rate"><input type="hidden" name="rate_id" value="<?php echo (int) $r['id']; ?>">
                <?php echo $atrRateFields($r); ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Save rate</button></div>
            </form>
            <?php else: ?>
            <p class="meta">Fare <?php echo acal_h(atr_money(atr_cents($r['fare_amount']))); ?> · Meal <?php echo acal_h(atr_money(atr_cents($r['meal_amount']))); ?><?php if ((string) $r['vehicle_notes'] !== '') echo ' · ' . acal_h($r['vehicle_notes']); ?></p>
            <?php endif; ?>
        </details>
        <?php endforeach; ?>
        <?php if ($atrEdit): ?>
        <details class="acmi-item acmi-add"<?php if (!$atrRates) echo ' open'; ?>><summary><b>+ Add rate</b></summary>
            <form method="post" data-busy-submit><?php echo csrf_field(); ?><input type="hidden" name="action" value="transpo_save_rate"><input type="hidden" name="rate_id" value="0">
                <?php echo $atrRateFields(['active' => 1]); ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Add rate</button></div>
            </form>
        </details>
        <link rel="stylesheet" href="assets/ordesk-select.css?v=20261112"><script src="assets/ordesk-select.js?v=2.863" data-scope=".atr-rates" defer></script>
        <?php endif; ?>
    <?php endif; ?>
</div>
