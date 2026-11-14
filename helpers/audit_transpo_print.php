<?php /* V2.863: printable Weekly Release Sheet, one sheet per employee release. Served by audit_calendar.php action=transpo_print (gated there), no page layout. */
if (!$canManage || !acal_can_reset_import()) ordesk_forbidden('Only the Audit Team Coordinator or System Admin can print release sheets.');
// Input from the GET route: $transpoWeek (Monday) and $transpoReleases (atr_week rows with lines/files/totals).
$atrWeek = $transpoWeek;
$atrOnly = (int) ($_GET['release'] ?? 0);
$atrSheets = array_values(array_filter($transpoReleases, function ($r) use ($atrOnly) { return !$atrOnly || (int) $r['id'] === $atrOnly; }));
$atrAmt = function ($v) { return atr_cents($v === null || $v === '' ? '0' : (string) $v); };
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Weekly Release Sheet | ORDESK</title>
<!-- patch-v2.863-transpo-print -->
<style>
body{font:16px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#172033;margin:0;background:#f4f7fb}
.bar{display:flex;gap:12px;align-items:center;padding:12px 16px;background:#fff;border-bottom:1px solid #dfe7f3}
.bar button,.bar a{min-height:44px;padding:0 16px;border-radius:8px;border:1px solid #cfdced;background:#244a95;color:#fff;font:inherit;cursor:pointer;display:inline-flex;align-items:center;text-decoration:none}
.bar a{background:#fff;color:#244a95}
.sheet{background:#fff;max-width:800px;margin:16px auto;padding:24px;border:1px solid #dfe7f3;border-radius:8px}
h1{font-size:20px;margin:0 0 4px}.meta{color:#5f6f86;margin:0 0 16px}
table{width:100%;border-collapse:collapse}th,td{padding:8px;border-bottom:1px solid #dfe7f3;text-align:left}th{font-size:14px;text-transform:uppercase;color:#4b5c75}
.num{text-align:right;font-variant-numeric:tabular-nums}tfoot td{font-weight:700;border-top:2px solid #172033}
.sign{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:48px}.sign div{border-top:1px solid #172033;padding-top:6px;font-size:14px}
.empty{max-width:800px;margin:16px auto;padding:16px}
@media print{body{background:#fff}.bar{display:none}.sheet{border:0;margin:0;max-width:none;padding:0;break-after:page}.sheet:last-child{break-after:auto}}
@media (max-width:600px){.sign{grid-template-columns:1fr}.sheet{padding:16px;margin:8px}}
</style></head><body>
<div class="bar"><button type="button" onclick="window.print()">Print</button><a href="audit_calendar.php?view=dashboard&amp;workspace=transpo&amp;week=<?php echo acal_h($atrWeek); ?>">&larr; Back to Transpo Liquidation</a></div>
<?php if (!$atrSheets): ?><p class="empty" role="status">No releases for this week.</p>
<?php endif; ?>
<?php foreach ($atrSheets as $s): $rel = $s; ?>
<section class="sheet">
    <h1>Weekly Transpo Release Sheet</h1>
    <p class="meta"><?php echo acal_h($rel['employee_code'] . ' ' . $rel['employee_name']); ?> · Week <?php echo acal_h(date('M j', strtotime($rel['week_start'])) . ' - ' . date('M j, Y', strtotime($rel['week_end']))); ?> · Status <?php echo acal_h(atr_statuses()[$rel['status']] ?? $rel['status']); ?></p>
    <table><thead><tr><th>Date</th><th>Branch</th><th>Route</th><th class="num">Fare</th><th class="num">Meal</th><th class="num">Advance</th></tr></thead><tbody>
    <?php if (!$s['lines']): ?><tr><td colspan="6">No visits in this release.</td></tr><?php endif; ?>
    <?php foreach ($s['lines'] as $l): $f = $atrAmt($l['adv_fare']); $m = $atrAmt($l['adv_meal']); ?>
        <tr><td><?php echo acal_h(date('D, M j', strtotime($l['visit_date']))); ?></td><td><?php echo acal_h($l['branch_code']); ?></td><td><?php echo acal_h($l['route_label']); ?></td><td class="num"><?php echo acal_h(atr_money($f)); ?></td><td class="num"><?php echo acal_h(atr_money($m)); ?></td><td class="num"><?php echo acal_h(atr_money($f + $m)); ?></td></tr>
    <?php endforeach; ?>
    </tbody><tfoot><tr><td colspan="5">Total advance (PHP)</td><td class="num"><?php echo acal_h(atr_money($s['totals']['advance'])); ?></td></tr></tfoot></table>
    <div class="sign"><div>Received by (printed name)<br><br><?php echo acal_h((string) ($rel['received_by_name'] ?: '')); ?></div><div>Signature</div><div>Date</div></div>
</section>
<?php endforeach; ?>
</body></html>
