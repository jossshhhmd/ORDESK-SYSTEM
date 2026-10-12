<?php
/* V2.478: Explicit movement unit, period Qty and Total SKU; source values stay distinct. */
/* V2.477: Remove Overview record clutter and place movement % beside Qty/Amount values. */
/* V2.476: Prevent Total + % overlap and show Total SKU across every Overview breakdown. */
/* V2.475: Remove duplicate Overview display toolbar and show Total SKU in Summary buckets. */
/* V2.474: KPI display control and Adjustment Summary title. */
/* V2.473: Interactive record display and Net Qty last. */
/* V2.472: Every dashboard record count includes its share of the applied result. */
/* V2.471: Corporate Company, Inventory Category and separate SW/Ocampos dashboards. */
/* V2.470: Compact Reason/Adjustment Type dashboards on Overview. */
/* V2.460: One shared renderer for full page and authenticated tab responses. */
if (!defined('ORDESK_ADJUSTMENT_TAB_VIEW') || ORDESK_ADJUSTMENT_TAB_VIEW !== true) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/dashboard_report_export.php';
ob_start();
// Keep the renderer readable while the Admin uploads this helper before the controller.
$dashboardYearLabel=$dashboardYearLabel??(string)intval($dashboardYear);
$categoryTotals=$categoryTotals??[];$businessGroupTotals=$businessGroupTotals??[];
$categoryMax=$categoryMax??1;$businessGroupMax=$businessGroupMax??1;
$recordShareTotal=intval($kpis['records']??0);
$metricDisplay=function($total,$value,$denominator,$basis){
    $ratio=$denominator>0?round(100*(float)$value/(float)$denominator,2):0;
    if(abs($ratio)<0.005)$ratio=0;
    $percent=number_format($ratio,2).'%';
    return '<span class="adjustment-record-value" data-adjustment-record-value data-total="'.arm_h($total).'" data-percent="'.arm_h($percent).'" title="'.arm_h($basis).'">'.arm_h($total).'</span>';
};
$grossMovement=abs((float)($kpis['positive']??0))+abs((float)($kpis['negative']??0));
$grossQuantity=abs((float)($movementStats['qty_positive']??0))+abs((float)($movementStats['qty_negative']??0));
$movementValueDisplay=function($value)use($metricDisplay,$grossMovement,$dashboardUsesQuantityMovement){
    return $metricDisplay(arm_dashboard_movement_value($value,$dashboardUsesQuantityMovement),$value,$grossMovement,'Signed Qty/Amount divided by positive plus absolute negative movement');
};
$recordCountDisplay=function($count)use($recordShareTotal){
    $total=number_format(intval($count));
    $percent=$recordShareTotal>0?number_format(100*intval($count)/$recordShareTotal,2).'%':'0.00%';
    return '<span class="adjustment-record-value" data-adjustment-record-value data-total="'.arm_h($total).'" data-percent="'.arm_h($percent).'" title="'.arm_h($percent.' of records in current results').'">'.arm_h($total).'</span>';
};
$skuShareTotal=(float)($kpis['sku_total']??0);
$skuCountDisplay=function($count)use($skuShareTotal){
    $total=arm_num((float)$count);
    $percent=$skuShareTotal>0?number_format(100*(float)$count/$skuShareTotal,2).'%':'0.00%';
    return '<span class="adjustment-record-value" data-adjustment-record-value data-total="'.arm_h($total).'" data-percent="'.arm_h($percent).'" title="'.arm_h($percent.' of Total SKU in current results').'">'.arm_h($total).'</span>';
};
$plainSkuDisplay=function($count){
    return arm_num((float)$count);
};
$absoluteMovementTotal=function($rows,$key='total'){
    $total=0.0;
    foreach((array)$rows as $row){
        $total+=abs((float)($row[$key]??0));
    }
    return $total;
};
$movementShareDisplay=function($value,$denominator,$basis)use($metricDisplay,$dashboardUsesQuantityMovement){
    return $metricDisplay(
        arm_dashboard_movement_value($value,$dashboardUsesQuantityMovement),
        $value,
        $denominator,
        $basis
    );
};
$analysisPeriods=$analysisPeriods??[];
$analysisPeriodToolbar=function($domain)use($analysisPeriods){
    if(!isset($analysisPeriods[$domain]))return;
    echo '<div class="trend-control"><span class="trend-control-label">Period</span><div class="adjustment-display-switch" role="group" aria-label="Graph period"><button type="button" data-analysis-period-mode="monthly" class="active" aria-pressed="true">Monthly</button><button type="button" data-analysis-period-mode="quarterly" aria-pressed="false">Quarterly</button></div></div>';
};
$analysisPeriodOptions=function($domain)use($analysisPeriods){
    if(!isset($analysisPeriods[$domain])){echo '<p class="analysis-period-note">Period selections are unavailable. Current filtered totals remain shown.</p>';return;}
    echo '<div class="company-period-options" aria-label="Graph periods"><div data-analysis-period-list="monthly" class="company-period-buttons"><button type="button" data-analysis-period="all" class="active" aria-pressed="true">All Months</button>';
    for($m=1;$m<=12;$m++)echo '<button type="button" data-analysis-period="m'.$m.'" aria-pressed="false">'.arm_h(strtoupper(substr(arm_month_name($m),0,3))).'</button>';
    echo '</div><div data-analysis-period-list="quarterly" class="company-period-buttons" hidden><button type="button" data-analysis-period="all" class="active" aria-pressed="true">All Quarters</button>';
    for($q=1;$q<=4;$q++)echo '<button type="button" data-analysis-period="q'.$q.'" aria-pressed="false">Q'.$q.'</button>';
    echo '</div><span class="company-period-caption" data-local-period-caption>All applied periods · Click periods to add/remove · This graph only</span></div>';
};
$recordDisplayControl=function($controlLabel="Display"){
    echo '<div class="trend-control adjustment-record-display"><span class="trend-control-label">'.arm_h($controlLabel).'</span><div class="adjustment-display-switch" role="group" aria-label="Dashboard value display">';
    foreach(['total'=>'Total','percent'=>'%','both'=>'Total + %'] as $mode=>$label)echo '<button type="button" data-adjustment-display-mode="'.$mode.'" aria-pressed="'.($mode==='total'?'true':'false').'" class="'.($mode==='total'?'active':'').'">'.$label.'</button>';
    echo '</div></div>';
};
?>
<div class="adjustment-dashboard" id="adjustmentDashboardContent" data-report-context="<?php echo arm_h(json_encode(
    arm_download_report_context($dashboardQueryBase, $workspace, $_SESSION, (float) ($kpis['sku_total'] ?? 0)),
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
)); ?>" data-palette-owner="<?php echo intval($userId??0); ?>" data-workspace="<?php echo arm_h($workspace); ?>">
<?php if(!in_array($workspace,['overview','trends','analysis','location_company'],true)): ?>
<div class="adjustment-view-tools">
    <div class="adjustment-display-bar"><?php $recordDisplayControl('List Display'); ?></div>
</div>
<?php endif; ?>
<?php if ($workspace === 'overview'): ?>

<section class="panel adjustment-kpi-panel ordesk-kpi-panel">
    <?php $signedQuantity=(float)($movementStats['qty_positive']??0)+(float)($movementStats['qty_negative']??0); ?>
    <div class="adjustment-kpi-grid adjustment-records-grid ordesk-kpi-grid">
        <article class="adjustment-kpi records adjustment-records-bar ordesk-kpi-card">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M5 4h14v16H5zM8 8h8M8 12h8M8 16h5"/></svg></span>
            <div>
                <span>Total Records</span>
                <strong><?php echo number_format(intval($kpis['records'])); ?></strong>
                <small>Posted records in current filters</small>
            </div>
        </article>
    </div>
    <div class="adjustment-kpi-grid ordesk-kpi-grid">
        <article class="adjustment-kpi records total-qty ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="m4 8 8-4 8 4-8 4zM4 12l8 4 8-4M4 16l8 4 8-4"/>
                </svg>
            </span>
            <div>
                <span>Total Quantity</span>
                <strong><?php echo $metricDisplay(arm_num($grossQuantity),$grossQuantity,$grossQuantity,'Total quantity in current filters: positive Qty plus absolute negative Qty'); ?></strong>
                <small>All quantity in current filters</small>
            </div>
        </article>

        <article class="adjustment-kpi qty ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M5 7h14M7 4v6M17 4v6M5 12h14M5 17h14"/>
                </svg>
            </span>
            <div>
                <span>Item Qty</span>
                <strong><?php echo $metricDisplay(arm_num($grossQuantity),$grossQuantity,$grossQuantity,'Total quantity movement: positive Qty plus absolute negative Qty'); ?></strong>
                <small>Positive Qty + absolute Negative Qty</small>
            </div>
        </article>

        <article class="adjustment-kpi positive ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 19V5M6 11l6-6 6 6"/>
                </svg>
            </span>
            <div>
                <span>Positive Qty</span>
                <strong>
                    <?php echo $metricDisplay(arm_num($movementStats['qty_positive']),$movementStats['qty_positive'],$grossQuantity,'Positive Qty share of total quantity movement'); ?>
                </strong>
                <small>
                    Positive inventory quantity
                </small>
            </div>
        </article>

        <article class="adjustment-kpi negative ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 5v14M6 13l6 6 6-6"/>
                </svg>
            </span>
            <div>
                <span>Negative Qty</span>
                <strong>
                    <?php echo $metricDisplay(arm_num($movementStats['qty_negative']),$movementStats['qty_negative'],$grossQuantity,'Negative Qty share of total quantity movement'); ?>
                </strong>
                <small>
                    Negative inventory quantity
                </small>
            </div>
        </article>

        <article class="adjustment-kpi sum ordesk-kpi-card">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M6 5h12M6 19h12M17 5l-7 7 7 7"/></svg></span>
            <div>
                <span>Total Sum</span>
                <strong><?php echo $metricDisplay(arm_num($signedQuantity),$signedQuantity,$grossQuantity,'Signed quantity sum: Positive Qty plus Negative Qty'); ?></strong>
                <small>Positive Qty + Negative Qty</small>
            </div>
        </article>
    </div>
    <?php
    $skuMovementStats=$skuMovementStats??null;
    $skuSplitReady=is_array($skuMovementStats);
    $skuPositive=$skuSplitReady?(float)$skuMovementStats['positive']:0;
    $skuNegative=$skuSplitReady?(float)$skuMovementStats['negative']:0;
    $skuGross=$skuPositive+abs($skuNegative);$skuSigned=$skuPositive+$skuNegative;
    $skuMetric=function($value,$basis)use($skuSplitReady,$skuGross,$metricDisplay){
        return $skuSplitReady?$metricDisplay(arm_num($value),$value,$skuGross,$basis):'—';
    };
    ?>
    <div class="adjustment-kpi-grid adjustment-sku-grid ordesk-kpi-grid">
        <article class="adjustment-kpi sku ordesk-kpi-card">
            <span class="kpi-icon">
                <svg viewBox="0 0 24 24">
                    <path d="m4 8 8-4 8 4-8 4zM4 8v8l8 4 8-4V8M12 12v8"/>
                </svg>
            </span>
            <div>
                <span>Total SKUs</span>
                <strong><?php echo arm_h($skuSplitReady?arm_num($skuGross):$plainSkuDisplay($kpis['sku_total'])); ?></strong>
                <small><?php echo $skuSplitReady?'Total SKU in current filters · excludes zero/blank':'Total SKU in current filters'; ?></small>
            </div>
        </article>
        <article class="adjustment-kpi qty sku-qty ordesk-kpi-card" data-sku-metric="qty">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M5 8h14M5 16h14M9 5v6M15 13v6"/></svg></span>
            <div><span>Item SKU</span>
                <strong><?php echo $skuMetric($skuGross,'Item SKU: positive plus negative SKU count (Total SKUs minus zero/blank rows); percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>Positive + negative SKUs · excludes zero/blank</small>
            </div>
        </article>
        <article class="adjustment-kpi positive sku-positive ordesk-kpi-card" data-sku-metric="positive">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M12 19V5M6 11l6-6 6 6"/></svg></span>
            <div><span>Positive Qty</span>
                <strong><?php echo $skuMetric($skuPositive,'SKU count on positive Quantity records; percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>SKU count on positive Quantity records</small>
            </div>
        </article>
        <article class="adjustment-kpi negative sku-negative ordesk-kpi-card" data-sku-metric="negative">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M12 5v14M6 13l6 6 6-6"/></svg></span>
            <div><span>Negative Qty</span>
                <strong><?php echo $skuMetric($skuNegative,'SKU count on negative Quantity records; percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>SKU count on negative Quantity records</small>
            </div>
        </article>
        <article class="adjustment-kpi sum sku-sum ordesk-kpi-card" data-sku-metric="sum">
            <span class="kpi-icon"><svg viewBox="0 0 24 24"><path d="M6 5h12M6 19h12M17 5l-7 7 7 7"/></svg></span>
            <div><span>Total Sum</span>
                <strong><?php echo $skuMetric($skuSigned,'SKU count: positive + negative; percentage of positive plus absolute negative SKU counts'); ?></strong>
                <small>SKU count: positive + negative</small>
            </div>
        </article>
    </div>
    <p class="meta" data-sku-split-note>
    <?php if(!$skuSplitReady): ?>
        <?php if(($skuInvalidRows??0)>0): ?>SKU split unavailable: negative SKU counts need review.<?php else: ?>SKU split not prepared. System Admin: prepare each selected year in Dashboard Setup.<?php endif; ?>
    <?php else: ?>
        SKU row counts encoded SKUs, not inventory quantity or distinct item codes. Total SKUs and Item SKU count only SKUs with positive or negative Quantity; <?php echo arm_h(arm_num((float)$skuMovementStats['neutral'])); ?> zero/blank Quantity SKUs are not counted in these cards.
    <?php endif; ?>
    </p>
</section>
<?php endif; ?>

<?php if (in_array($workspace, ['overview', 'trends'], true)): ?>
<section class="panel approved-adjustment-trend" data-adjustment-summary data-summary-metric="qty" data-summary-records>
    <div class="panel-head trend-panel-head">
        <div>
            <h2><?php echo arm_h($dashboardYearLabel); ?> Adjustment Summary</h2>
            <div class="sub">
                <span data-summary-metric-description>Net Qty by period · signed inventory quantity</span>
            </div>
        </div>
        <details class="adjustment-graph-options" data-graph-options>
            <summary class="adjustment-graph-options-button" aria-label="Graph Options for the Adjustment Summary"><span class="adjustment-graph-chips" data-summary-chips><?php echo $trendPeriod === 'quarterly' ? 'Quarterly' : 'Monthly'; ?> · Qty · Total</span><span class="adjustment-graph-options-label">Graph Options</span></summary>
            <div class="adjustment-graph-options-body">
        <div class="trend-toolbar">
            <div class="trend-control">
                <span class="trend-control-label">Trend Period</span>
                <div class="trend-switch">
                    <a
                        class="<?php echo $trendPeriod === 'monthly' ? 'active' : ''; ?>"
                        href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                            $dashboardQueryBase,
                            ['workspace' => $workspace, 'trend_period' => 'monthly']
                        ))); ?>"
                    >Monthly</a>
                    <a
                        class="<?php echo $trendPeriod === 'quarterly' ? 'active' : ''; ?>"
                        href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                            $dashboardQueryBase,
                            ['workspace' => $workspace, 'trend_period' => 'quarterly']
                        ))); ?>"
                    >Quarterly</a>
                </div>
            </div>
            <div class="trend-control summary-period-control">
                <span class="trend-control-label">Periods</span>
                <div class="summary-period-picker" data-summary-period-picker>
                    <div class="summary-period-picker-actions"><button type="button" data-summary-period-all>All</button><button type="button" data-summary-period-none>Clear</button><span data-summary-period-count><?php echo count($trendSeries); ?> of <?php echo count($trendSeries); ?> <?php echo $trendPeriod === 'quarterly' ? 'quarters' : 'months'; ?></span></div>
                    <div class="summary-period-options" role="group" aria-label="Periods shown in the graph">
                        <?php foreach ($trendSeries as $periodOption): ?><label><input type="checkbox" data-summary-period-option value="<?php echo arm_h($periodOption['label']); ?>" checked><span><?php echo arm_h($periodOption['label']); ?></span></label><?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="trend-control summary-metric-control">
                <span class="trend-control-label">Graph Data</span>
                <div class="adjustment-display-switch" role="group" aria-label="Adjustment Summary graph data">
                    <button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button>
                    <button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button>
                    <button type="button" data-adjustment-graph-metric="records" aria-pressed="false">Records</button>
                    <button type="button" data-adjustment-graph-metric="both" aria-pressed="false" title="Qty and SKU">Both</button>
                </div>
            </div>
            <?php $recordDisplayControl(); ?>
        </div>
            </div>
        </details>
    </div>

    <div class="summary-both-legend" data-summary-both-legend hidden>
        <span><i class="legend-qty"></i>Qty <small>(negative: red)</small></span><span><i class="legend-sku"></i>SKU</span>
        <small>Each series uses its own scale. Compare exact values in the aligned rows below.</small>
    </div>
    <?php $trendQuantityShareTotal=$absoluteMovementTotal($trendSeries,'qty_total');$trendQuantityMax=max(array_merge([1],array_map(function($r){return abs((float)($r['qty_total']??0));},$trendSeries))); ?>
    <div class="adjustment-summary-scroll" role="region" aria-label="Adjustment Summary by period">
        <div class="summary-period-grid" style="--summary-periods:<?php echo max(1,count($trendSeries)); ?>">
            <div class="summary-axis">
                <div class="summary-grid-axis" aria-hidden="true"></div>
                <div class="summary-grid-label summary-label-period">Period</div>
                <div class="summary-grid-label summary-qty-cell" data-summary-row-label="qty">Qty</div>
                <div class="summary-grid-label summary-sku-cell" data-summary-row-label="sku">SKU</div>
                <div class="summary-grid-label summary-records-cell" data-summary-row-label="records">Records</div>
            </div>
            <?php foreach ($trendSeries as $index=>$row): ?>
                <?php
                $summaryColumn=$index+2;
                $summaryRecordsMissing=!array_key_exists('records',$row);
                $summaryRecords=$summaryRecordsMissing?'—':number_format(intval($row['records']));
                $summaryRecordsPercent=$summaryRecordsMissing?'—':number_format($recordShareTotal>0?100*intval($row['records'])/$recordShareTotal:0,2).'%';
                $trendHeight=max(7,(int)round(abs((float)($row['qty_total']??0))/$trendQuantityMax*175));
                $trendDisplayValue=arm_dashboard_movement_value($row['net'],$dashboardUsesQuantityMovement);
                $summaryQtyMissing=intval($row['records']??0)>0 && intval($row['numeric_qty_rows']??0)===0;
                $summaryQty=$summaryQtyMissing?'—':arm_num((float)($row['qty_total']??0));
                $summaryQtyRatio=$trendQuantityShareTotal>0?100*(float)($row['qty_total']??0)/$trendQuantityShareTotal:0;
                if(abs($summaryQtyRatio)<0.005)$summaryQtyRatio=0;
                $summaryQtyPercent=$summaryQtyMissing?'—':number_format($summaryQtyRatio,2).'%';
                $summarySku=arm_num((float)($row['sku_total']??0));
                $summarySkuPercent=number_format($skuShareTotal>0?100*(float)($row['sku_total']??0)/$skuShareTotal:0,2).'%';
                ?>
                <div class="summary-period-card">
                <div class="summary-period-plot <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" data-summary-graph-period data-period-title="<?php echo arm_h($row['full_label']); ?>" data-records="<?php echo arm_h((string)($row['records']??0)); ?>" data-records-available="<?php echo $summaryRecordsMissing?'0':'1'; ?>" data-records-total="<?php echo arm_h($summaryRecords); ?>" data-records-percent="<?php echo arm_h($summaryRecordsPercent); ?>" data-qty="<?php echo arm_h((string)($row['qty_total']??0)); ?>" data-qty-available="<?php echo $summaryQtyMissing?'0':'1'; ?>" data-qty-total="<?php echo arm_h($summaryQty); ?>" data-qty-percent="<?php echo arm_h($summaryQtyPercent); ?>" data-sku="<?php echo arm_h((string)($row['sku_total']??0)); ?>" data-sku-total="<?php echo arm_h($summarySku); ?>" data-sku-percent="<?php echo arm_h($summarySkuPercent); ?>">
                    <div class="summary-primary-series">
                    <small class="summary-series-label" data-summary-primary-label hidden>Qty</small>
                    <span class="summary-period-value">
                        <span class="adjustment-record-value" data-adjustment-graph-value><?php echo arm_h($summaryQty); ?></span>
                    </span>
                    <div class="summary-period-bar" style="height:<?php echo $trendHeight; ?>px" title="<?php echo arm_h($row['full_label'].' • Net Qty '.$summaryQty.' • '.$summaryQtyPercent); ?>"></div>
                    </div>
                    <div class="summary-secondary-series" hidden>
                        <small class="summary-series-label">SKU</small>
                        <span class="summary-period-value"><span class="adjustment-record-value" data-adjustment-secondary-value></span></span>
                        <div class="summary-period-bar"></div>
                    </div>
                </div>
                <div class="summary-period-heading" ><?php echo arm_h($row['label']); ?></div>
                <div class="summary-period-cell summary-qty-cell <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Qty '.$summaryQty); ?>">
                    <small class="summary-inline-label">Qty</small><strong data-summary-qty-total="<?php echo arm_h((string)($row['qty_total']??0)); ?>" title="Signed sum of Quantity for this period"><?php echo $summaryQtyMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$metricDisplay($summaryQty,(float)($row['qty_total']??0),$trendQuantityShareTotal,'Signed period Qty divided by absolute net Qty across displayed periods')); ?></strong>
                </div>
                <div class="summary-period-cell summary-sku-cell"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Total SKU '.arm_num((float)($row['sku_total']??0))); ?>">
                    <small class="summary-inline-label">SKU</small><strong data-summary-sku-total="<?php echo arm_h((string)($row['sku_total']??0)); ?>" title="Sum of SKU counts for this period"><?php echo str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$skuCountDisplay($row['sku_total']??0)); ?></strong>
                </div>
                <div class="summary-period-cell summary-records-cell" data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Records '.$summaryRecords); ?>">
                    <small class="summary-inline-label">Records</small><strong data-summary-records-total="<?php echo arm_h((string)($row['records']??0)); ?>" title="Posted record count for this period; percentage of all filtered records"><?php echo $summaryRecordsMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$recordCountDisplay($row['records'])); ?></strong>
                </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="analysis-period-note" data-summary-period-empty hidden>Choose at least one period in Graph Options to show the graph.</p>
    <p class="adjustment-summary-key"><span data-summary-percentage-description>Qty % uses signed period Qty divided by absolute net Qty across displayed periods.</span> SKU counts rows with an Item for Inventory imports. Percentages are rounded to 2 decimals.</p>
</section>
<?php endif; ?>

<?php if ($workspace === 'overview'): ?>
<div class="overview-lower overview-analysis" id="adjustmentOverviewAnalysis">
<?php foreach ([
    ['id'=>'reasons','title'=>'Type of Adjustment','rows'=>$allReasons,'max'=>$reasonMax],
    ['id'=>'category','title'=>'Inventory Category','rows'=>$categoryTotals,'max'=>$categoryMax],
    ['id'=>'business-group','title'=>'SW/Ocampos','rows'=>$businessGroupTotals,'max'=>$businessGroupMax],
] as $overviewBreakdown): ?>
    <section class="panel overview-card" id="overview-<?php echo arm_h($overviewBreakdown['id']); ?>-dashboard">
        <div class="panel-head">
            <div>
                <h2><?php echo arm_h($overviewBreakdown['title']); ?></h2>
                <div class="sub">Top 5 by absolute <?php echo arm_h($movementNetLabel); ?> · <?php echo number_format(count($overviewBreakdown['rows'])); ?> categories</div>
            </div>
            <a class="view-all" aria-label="<?php echo arm_h('View all '.$overviewBreakdown['title']); ?>"
                href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge($dashboardQueryBase,['workspace'=>$overviewBreakdown['id']==='business-group'?'location_company':'analysis']))); ?>"
            >View All <span aria-hidden="true">→</span></a>
        </div>
        <div class="meta">Total SKU and <?php echo arm_h($movementNetLabel); ?> · Current filters</div>
        <?php $overviewMovementShareTotal=$absoluteMovementTotal($overviewBreakdown['rows']); ?>
        <div class="full-breakdown-list">
        <?php foreach (array_slice($overviewBreakdown['rows'],0,5) as $row): ?>
            <?php $percentage=abs((float)$row['total'])>0
                ? min(100,max(2,abs((float)$row['total'])/$overviewBreakdown['max']*100)) : 0; ?>
            <div class="hbar-row">
                <span class="hbar-name" title="<?php echo arm_h($row['label']); ?>">
                    <?php echo arm_h($row['label']); ?>
                    <small>Total SKU: <?php echo arm_h($plainSkuDisplay($row['sku_total'] ?? 0)); ?></small>
                </span>
                <div class="hbar-track" aria-hidden="true"><div class="hbar-fill" data-graph-sign="<?php echo (float)($row['total']??$row['qty_total']??0)<0?'negative':'positive'; ?>" style="width:<?php echo number_format($percentage,3,'.',''); ?>%;<?php echo (float)$row['total']<0?'background:#c55353':''; ?>"></div></div>
                <span class="hbar-value"><?php echo $movementShareDisplay($row['total'],$overviewMovementShareTotal,'Share of absolute movement in this breakdown'); ?></span>
            </div>
        <?php endforeach; ?>
        <?php if (!$overviewBreakdown['rows']): ?><div class="empty">No data match the current filters.</div><?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
<section class="panel overview-card" id="overview-alliance-dashboard">
    <?php $overviewAllianceRows=$allianceSummary['rows']??[];$overviewAllianceMax=1;$overviewAllianceQtyBase=0;foreach($overviewAllianceRows as $prefixRow){$overviewAllianceMax=max($overviewAllianceMax,abs((float)($prefixRow['qty_total']??0)));$overviewAllianceQtyBase+=abs((float)($prefixRow['qty_total']??0));} ?>
    <div class="panel-head">
        <div><h2>Reason of Adjustment</h2><div class="sub">Top 5 by absolute Net Qty · <?php echo number_format(count($overviewAllianceRows)); ?> prefixes</div></div>
        <a class="view-all" aria-label="View all Reasons of Adjustment in Analysis" href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge($dashboardQueryBase,['workspace'=>'analysis','alliance_page'=>1,'alliance_code'=>'']))); ?>#reason-of-adjustment-analysis">View All <span aria-hidden="true">→</span></a>
    </div>
    <div class="meta">SKU and Net Qty · Current filters</div>
    <div class="full-breakdown-list">
        <?php foreach(array_slice($overviewAllianceRows,0,5) as $row): ?>
        <?php $prefixQty=(float)($row['qty_total']??0);$prefixQtyAvailable=array_key_exists('qty_total',$row)&&(!array_key_exists('numeric_qty_rows',$row)||(int)$row['records']===0||(int)$row['numeric_qty_rows']>0);$prefixBarWidth=$prefixQtyAvailable?100*abs($prefixQty)/$overviewAllianceMax:0; ?>
        <div class="hbar-row">
            <span class="hbar-name" title="<?php echo arm_h($row['label']); ?>"><?php echo arm_h($row['label']); ?><small>SKU: <?php echo array_key_exists('sku_total',$row)?arm_h($plainSkuDisplay($row['sku_total'])):'—'; ?></small></span>
            <div class="hbar-track" aria-hidden="true"><div class="hbar-fill" data-graph-sign="<?php echo (float)($row['total']??$row['qty_total']??0)<0?'negative':'positive'; ?>" style="width:<?php echo number_format($prefixBarWidth,3,'.',''); ?>%;<?php echo $prefixQty<0?'background:#c55353':''; ?>"></div></div>
            <span class="hbar-value"><?php echo $prefixQtyAvailable?$metricDisplay(arm_num($prefixQty),$prefixQty,$overviewAllianceQtyBase,'Signed prefix Qty divided by absolute net Qty across matching prefixes'):'—'; ?></span>
        </div>
        <?php endforeach; ?>
        <?php if(!empty($allianceSummary['error'])): ?><div class="empty">Reason summary is unavailable. Please check the Analysis report.</div><?php elseif(!$overviewAllianceRows): ?><div class="empty">No Alliance prefixes match the current filters.</div><?php endif; ?>
    </div>
</section>
</div>
<div class="overview-lower">
    <section class="panel overview-card">
        <div class="panel-head">
            <div>
                <h2>Transacting Location Performance</h2>
                <div class="sub">Top locations by absolute net adjustment movement.</div>
            </div>
            <a
                class="view-all"
                href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                    $dashboardQueryBase,
                    ['workspace' => 'location_company']
                ))); ?>"
            >View All <span>→</span></a>
        </div>
        <div class="rank-table">
            <div class="rank-row rank-head">
                <span>Rank</span>
                <span>Location</span>
                <span>Total SKU</span>
                <span><?php echo arm_h($movementNetLabel); ?></span>
                <span></span>
            </div>
            <?php $locationMovementShareTotal=$absoluteMovementTotal($allLocations); ?>
            <?php foreach (array_slice($allLocations, 0, 5) as $index => $row): ?>
                <?php
                $percentage = max(
                    2,
                    min(100, abs((float) $row['total']) / $locationMax * 100)
                );
                ?>
                <div class="rank-row">
                    <span class="rank-pill rank-<?php echo min($index + 1, 4); ?>">
                        <?php echo $index + 1; ?>
                    </span>
                    <b><?php echo arm_h($row['label']); ?></b>
                    <span><?php echo arm_h($plainSkuDisplay($row['sku_total'] ?? 0)); ?></span>
                    <strong>
                        <?php echo $movementShareDisplay(
                            $row['total'],
                            $locationMovementShareTotal,
                            'Share of absolute movement across all transacting locations'
                        ); ?>
                    </strong>
                    <span class="progress-track">
                        <i data-graph-sign="<?php echo (float)($row['total']??$row['qty_total']??0)<0?'negative':'positive'; ?>" style="width:<?php echo $percentage; ?>%"></i>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$allLocations): ?>
                <div class="empty">Location ranking is loaded only in the Location &amp; Company tab to keep the main dashboard fast.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel overview-card">
        <div class="panel-head">
            <div>
                <h2>Company Performance</h2>
                <div class="sub">Subsidiary / Company from Inventory Excel; Charges names and codes are matched where available.</div>
            </div>
            <a
                class="view-all"
                href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge(
                    $dashboardQueryBase,
                    ['workspace' => 'location_company']
                ))); ?>"
            >View All <span>→</span></a>
        </div>
        <?php $unmappedCompanyRecords=0;foreach($companyTotals as $companyRow)if($companyRow['label']==='UNMAPPED')$unmappedCompanyRecords+=(int)$companyRow['records']; ?>
        <?php if($unmappedCompanyRecords>0): ?><p class="sub">Unmapped entries remain included under UNMAPPED.<?php if($isSystemAdminActor): ?> <a href="adjustment_dashboard_setup.php?year=<?php echo intval($dashboardYear); ?>">Map raw Subsidiaries in Dashboard Setup</a>.<?php endif; ?></p><?php endif; ?>
        <div class="breakdown-table">
            <div class="breakdown-row breakdown-head">
                <span>Company</span>
                <span>Total SKU</span>
                <span><?php echo arm_h($movementNetLabel); ?></span>
                <span>Distribution</span>
            </div>
            <?php
            $companyAbsTotal = 0;
            foreach ($companyTotals as $companyRow) {
                $companyAbsTotal += abs((float) $companyRow['total']);
            }
            ?>
            <?php foreach ($companyTotals as $row): ?>
                <?php
                $share = $companyAbsTotal > 0
                    ? abs((float) $row['total']) / $companyAbsTotal * 100
                    : 0;
                ?>
                <div class="breakdown-row">
                    <span class="breakdown-name"><?php echo arm_h($row['label']); ?></span>
                    <span><?php echo arm_h($plainSkuDisplay($row['sku_total'] ?? 0)); ?></span>
                    <strong>
                        <?php echo $movementShareDisplay(
                            $row['total'],
                            $companyAbsTotal,
                            'Share of absolute movement across all companies'
                        ); ?>
                    </strong>
                    <span class="share-cell share-cell-bar-only">
                        <span class="progress-track">
                            <i data-graph-sign="<?php echo (float)($row['total']??$row['qty_total']??0)<0?'negative':'positive'; ?>" style="width:<?php echo max(1, min(100, $share)); ?>%"></i>
                        </span>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$companyTotals): ?>
                <div class="empty">No company data match the current filters.</div>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php endif; ?>

<?php if ($workspace === 'trends'): ?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h2><?php echo $trendPeriod === 'quarterly' ? 'Quarterly' : 'Monthly'; ?> Calculation</h2>
            <div class="sub">
                Records, positive, negative and net <?php echo arm_h($movementUnitDescription); ?> from the same filtered dataset.
            </div>
        </div>
    </div>
    <div class="table-wrap">
        <table class="month-calc-table">
            <thead>
                <tr>
                    <th>Period</th>
                    <th>Records</th>
                    <th><?php echo arm_h($movementPositiveLabel); ?></th>
                    <th><?php echo arm_h($movementNegativeLabel); ?></th>
                    <th><?php echo arm_h($movementNetLabel); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($trendSeries as $row): ?>
                    <tr>
                        <td><b><?php echo arm_h($row['full_label']); ?></b></td>
                        <td><?php echo $recordCountDisplay($row['records']); ?></td>
                        <td class="money-pos">
                            <?php echo arm_h(arm_dashboard_movement_value(
                                $row['positive'],
                                $dashboardUsesQuantityMovement
                            )); ?>
                        </td>
                        <td class="money-neg">
                            <?php echo arm_h(arm_dashboard_movement_value(
                                $row['negative'],
                                $dashboardUsesQuantityMovement
                            )); ?>
                        </td>
                        <td>
                            <b><?php echo arm_h(arm_dashboard_movement_value(
                                $row['net'],
                                $dashboardUsesQuantityMovement
                            )); ?></b>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($workspace==='location_company'): ?>
<?php
$companySeries=[];
foreach($companyTotals as $reasonRow){$reasonRow['full_label']=$reasonRow['label'];$companySeries[]=$reasonRow;}
?>
<section id="company-performance" data-company-months="<?php echo arm_h(json_encode($dimensionBundle['company_periods']??null,JSON_UNESCAPED_UNICODE)); ?>" class="panel approved-adjustment-trend" data-adjustment-summary data-summary-metric="qty" data-summary-domain="company" data-alliance-many="<?php echo count($companySeries)>18?'true':'false'; ?>">
    <div class="panel-head trend-panel-head">
        <div>
            <h2>Company Performance</h2>
            <div class="sub">
                <span data-summary-metric-description>Net Qty by company · current applied filters</span>
            </div>
        </div>
        <div class="trend-toolbar">
            <?php if(isset($dimensionBundle['company_periods'])): ?><div class="trend-control"><span class="trend-control-label">Period</span><div class="adjustment-display-switch" role="group" aria-label="Company period selection"><button type="button" data-company-period-mode="monthly" class="active" aria-pressed="true">Monthly</button><button type="button" data-company-period-mode="quarterly" aria-pressed="false">Quarterly</button></div></div><?php endif; ?>

            <div class="trend-control summary-metric-control">
                <span class="trend-control-label">Graph Data</span>
                <div class="adjustment-display-switch" role="group" aria-label="Company Performance graph data">
                    <button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button>
                    <button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button>
                    <button type="button" data-adjustment-graph-metric="both" aria-pressed="false">Both</button>
                </div>
            </div>
            <?php $recordDisplayControl(); ?>
        </div>
    </div>

    <?php if(isset($dimensionBundle['company_periods'])): ?>
    <div class="company-period-options" aria-label="Company period">
        <div data-company-period-list="monthly" class="company-period-buttons"><button type="button" data-company-period="all" aria-pressed="true" class="active">All Months</button><?php for($m=1;$m<=12;$m++): ?><button type="button" data-company-period="m<?php echo $m; ?>" aria-pressed="false"><?php echo arm_h(strtoupper(substr(arm_month_name($m),0,3))); ?></button><?php endfor; ?></div>
        <div data-company-period-list="quarterly" class="company-period-buttons" hidden><button type="button" data-company-period="all" aria-pressed="true" class="active">All Quarters</button><?php for($q=1;$q<=4;$q++): ?><button type="button" data-company-period="q<?php echo $q; ?>" aria-pressed="false">Q<?php echo $q; ?></button><?php endfor; ?></div>
        <span class="company-period-caption" data-company-period-caption>All applied periods · Company graph and Summary only</span>
    </div>
<?php endif; ?>
    <div class="summary-both-legend" data-summary-both-legend hidden>
        <span><i class="legend-qty"></i>Qty <small>(negative: red)</small></span><span><i class="legend-sku"></i>SKU</span>
        <small>Each series uses its own scale. Compare exact values in the aligned rows below.</small>
    </div>
    <?php $trendQuantityShareTotal=$absoluteMovementTotal($companySeries,'qty_total');$trendQuantityMax=max(array_merge([1],array_map(function($r){return abs((float)($r['qty_total']??0));},$companySeries))); ?>
    <?php if(!$companySeries): ?><div class="empty">No inventory categories match the current filters.</div><?php endif; ?>
    <div class="adjustment-summary-scroll" role="region" aria-label="Company Performance by company">
        <div class="summary-period-grid" style="--summary-periods:<?php echo max(1,count($companySeries)); ?>">
            <div class="summary-axis">
                <div class="summary-grid-axis" aria-hidden="true"></div>
                <div class="summary-grid-label summary-label-period">Company</div>
                <div class="summary-grid-label summary-qty-cell" data-summary-row-label="qty">Qty</div>
                <div class="summary-grid-label summary-sku-cell" data-summary-row-label="sku">SKU</div>
            </div>
            <?php foreach ($companySeries as $index=>$row): ?>
                <?php
                $summaryColumn=$index+2;
                $trendHeight=max(7,(int)round(abs((float)($row['qty_total']??0))/$trendQuantityMax*175));
                
                $summaryQtyMissing=!array_key_exists('qty_total',$row) || (array_key_exists('numeric_qty_rows',$row) && intval($row['records']??0)>0 && intval($row['numeric_qty_rows'])===0);
                $summarySkuMissing=!array_key_exists('sku_total',$row);
                $summaryQty=$summaryQtyMissing?'—':arm_num((float)($row['qty_total']??0));
                $summaryQtyRatio=$trendQuantityShareTotal>0?100*(float)($row['qty_total']??0)/$trendQuantityShareTotal:0;
                if(abs($summaryQtyRatio)<0.005)$summaryQtyRatio=0;
                $summaryQtyPercent=$summaryQtyMissing?'—':number_format($summaryQtyRatio,2).'%';
                $summarySku=$summarySkuMissing?'—':arm_num((float)$row['sku_total']);
                $summarySkuPercent=$summarySkuMissing?'—':number_format($skuShareTotal>0?100*(float)$row['sku_total']/$skuShareTotal:0,2).'%';
                ?>
                <div class="summary-period-card">
                <div class="summary-period-plot <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" data-summary-graph-period data-period-title="<?php echo arm_h($row['full_label']); ?>" data-qty="<?php echo arm_h((string)($row['qty_total']??0)); ?>" data-qty-available="<?php echo $summaryQtyMissing?'0':'1'; ?>" data-qty-total="<?php echo arm_h($summaryQty); ?>" data-qty-percent="<?php echo arm_h($summaryQtyPercent); ?>" data-sku-available="<?php echo $summarySkuMissing?'0':'1'; ?>" data-sku="<?php echo arm_h((string)($row['sku_total']??0)); ?>" data-sku-total="<?php echo arm_h($summarySku); ?>" data-sku-percent="<?php echo arm_h($summarySkuPercent); ?>">
                    <div class="summary-primary-series">
                    <small class="summary-series-label" data-summary-primary-label hidden>Qty</small>
                    <span class="summary-period-value">
                        <span class="adjustment-record-value" data-adjustment-graph-value><?php echo arm_h($summaryQty); ?></span>
                    </span>
                    <div class="summary-period-bar" style="height:<?php echo $trendHeight; ?>px" title="<?php echo arm_h($row['full_label'].' • Net Qty '.$summaryQty.' • '.$summaryQtyPercent); ?>"></div>
                    </div>
                    <div class="summary-secondary-series" hidden>
                        <small class="summary-series-label">SKU</small>
                        <span class="summary-period-value"><span class="adjustment-record-value" data-adjustment-secondary-value></span></span>
                        <div class="summary-period-bar"></div>
                    </div>
                </div>
                <?php $companyNameParts=preg_split('/\s+/',trim($row['full_label']),2); ?>
                <div class="summary-period-heading company-name-cell" title="<?php echo arm_h($row['full_label']); ?>" aria-label="<?php echo arm_h($row['full_label']); ?>">
                    <strong class="company-name-primary"><?php echo arm_h($companyNameParts[0]??$row['label']); ?></strong>
                    <?php if(!empty($companyNameParts[1])): ?><span class="company-name-secondary"><?php echo arm_h($companyNameParts[1]); ?></span><?php endif; ?>
                </div>
                <div class="summary-period-cell summary-qty-cell <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Qty '.$summaryQty); ?>">
                    <small class="summary-inline-label">Qty</small><strong data-summary-qty-total="<?php echo arm_h((string)($row['qty_total']??0)); ?>" title="Signed sum of Quantity for this company"><?php echo $summaryQtyMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$metricDisplay($summaryQty,(float)($row['qty_total']??0),$trendQuantityShareTotal,'Signed company Qty divided by absolute net Qty across displayed companies')); ?></strong>
                </div>
                <div class="summary-period-cell summary-sku-cell"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Total SKU '.arm_num((float)($row['sku_total']??0))); ?>">
                    <small class="summary-inline-label">SKU</small><strong data-summary-sku-total="<?php echo arm_h((string)($row['sku_total']??0)); ?>" title="Sum of SKU counts for this company"><?php echo $summarySkuMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$skuCountDisplay($row['sku_total'])); ?></strong>
                </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="adjustment-summary-key"><span data-summary-percentage-description>Qty % uses signed period Qty divided by absolute net Qty across displayed companies.</span> SKU counts rows with an Item for Inventory imports. Percentages are rounded to 2 decimals.</p>
</section>
<section id="company-summary" class="panel company-summary-panel">
<div class="panel-head"><div><h2>Company Summary</h2><div class="sub">Same selected periods and Graph Data as Company Performance · Qty: blue/red; SKU: purple</div></div></div>
<div class="company-summary-head" aria-hidden="true"><span>Company</span><span>Records</span><span data-company-summary-movement-label>Movement · Qty</span><span>Qty</span><span>SKU</span></div>
<?php $companyBarQtyMax=1;$companyBarSkuMax=1;foreach($companySeries as $barRow){$companyBarQtyMax=max($companyBarQtyMax,abs((float)($barRow['qty_total']??0)));$companyBarSkuMax=max($companyBarSkuMax,abs((float)($barRow['sku_total']??0)));} ?>
<?php foreach($companySeries as $row): ?><div class="company-summary-row" data-company-summary-name="<?php echo arm_h($row['full_label']); ?>"><strong class="company-summary-name"><?php echo arm_h($row['full_label']); ?></strong><span><small>Records</small><span data-company-summary-records><?php echo number_format($row['records']); ?></span></span><div class="company-summary-bars" aria-hidden="true">
<div class="company-summary-bar-series" data-company-summary-bar-series="qty"><small>Qty</small><div class="company-summary-bar-track"><i data-company-summary-bar="qty" class="<?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>" style="width:<?php echo min(100,100*abs((float)($row['qty_total']??0))/$companyBarQtyMax); ?>%" title="<?php echo arm_h('Qty '.arm_num($row['qty_total']??0)); ?>"></i></div></div>
<div class="company-summary-bar-series" data-company-summary-bar-series="sku" hidden><small>SKU</small><div class="company-summary-bar-track"><i data-company-summary-bar="sku" style="width:<?php echo min(100,100*abs((float)($row['sku_total']??0))/$companyBarSkuMax); ?>%" title="<?php echo arm_h('SKU '.arm_num($row['sku_total']??0)); ?>"></i></div></div>
</div><span><small>Qty</small><span data-company-summary-qty><?php echo arm_num($row['qty_total']??0); ?></span></span><span><small>SKU</small><span data-company-summary-sku><?php echo arm_num($row['sku_total']??0); ?></span></span></div><?php endforeach; ?>
<?php if(!$companySeries): ?><div class="empty">No companies match the current filters.</div><?php endif; ?>
</section>

<?php endif; ?>

<?php if ($workspace === 'location_company'): ?>
    <section class="panel full-breakdown-panel locations-performance" data-adjustment-summary data-summary-domain="locations" data-summary-records>
        <div class="panel-head trend-panel-head">
            <div class="location-heading"><h2>All Transacting Locations</h2><div class="sub">Qty and SKU matching the applied dashboard filters.</div></div>
            <div class="trend-toolbar">
                <span class="full-list-count"><?php echo number_format(count($allLocations)); ?> locations</span>
                <div class="trend-control"><span class="trend-control-label">Graph Data</span><div class="adjustment-display-switch" role="group" aria-label="Locations graph data"><button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button><button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button><button type="button" data-adjustment-graph-metric="records" aria-pressed="false">Records</button><button type="button" data-adjustment-graph-metric="both" aria-pressed="false" title="Qty and SKU">Both</button></div></div>
                <?php $recordDisplayControl(); ?>
            </div>
        </div>
        <?php $locationQtyMax=1;$locationSkuMax=1;foreach($allLocations as $locationRow){$locationQtyMax=max($locationQtyMax,abs((float)($locationRow['qty_total']??0)));$locationSkuMax=max($locationSkuMax,abs((float)($locationRow['sku_total']??0)));} ?>
        <div class="location-list-head" aria-hidden="true"><span>Location</span><span>Records</span><span data-location-movement-heading>Movement · Qty</span><span>Qty</span><span>SKU</span></div>
        <div class="full-breakdown-list location-performance-list" role="region" aria-label="Transacting locations, Qty and SKU" tabindex="0">
            <?php foreach($allLocations as $row): ?>
                <?php $locationQty=(float)($row['qty_total']??0);$locationSku=(float)($row['sku_total']??0);$locationQtyAvailable=array_key_exists('qty_total',$row)&&(!array_key_exists('numeric_qty_rows',$row)||(int)$row['records']===0||(int)$row['numeric_qty_rows']>0);$locationSkuAvailable=array_key_exists('sku_total',$row); ?>
                <div class="hbar-row" data-location-row data-location-records="<?php echo intval($row['records']); ?>" data-location-records-total="<?php echo arm_h(number_format(intval($row['records']))); ?>" data-location-records-available="1" data-location-qty="<?php echo arm_h((string)$locationQty); ?>" data-location-sku="<?php echo arm_h((string)$locationSku); ?>" data-location-qty-total="<?php echo $locationQtyAvailable?arm_h(arm_num($locationQty)):'—'; ?>" data-location-sku-total="<?php echo $locationSkuAvailable?arm_h(arm_num($locationSku)):'—'; ?>" data-location-qty-available="<?php echo $locationQtyAvailable?'1':'0'; ?>" data-location-sku-available="<?php echo $locationSkuAvailable?'1':'0'; ?>">
                    <span class="hbar-name" title="<?php echo arm_h($row['label']); ?>"><?php echo arm_h($row['label']); ?></span>
                    <span class="location-records"><small class="location-inline-label">Records</small><span data-location-value="records" data-total="<?php echo arm_h(number_format(intval($row['records']))); ?>"><?php echo number_format($row['records']); ?></span></span>
                    <div class="location-movement-bars" aria-hidden="true">
                        <div class="location-bar-series" data-location-series="qty"><small>Qty</small><div class="hbar-track"><div class="hbar-fill <?php echo $locationQty<0?'location-negative':''; ?>" data-location-bar="qty" style="width:<?php echo $locationQtyAvailable?100*abs($locationQty)/$locationQtyMax:0; ?>%"></div></div></div>
                        <div class="location-bar-series" data-location-series="sku" hidden><small>SKU</small><div class="hbar-track"><div class="hbar-fill" data-location-bar="sku" style="width:<?php echo $locationSkuAvailable?100*abs($locationSku)/$locationSkuMax:0; ?>%"></div></div></div>
                        <div class="location-bar-series" data-location-series="records" hidden><small>Records</small><div class="hbar-track"><div class="hbar-fill" data-location-bar="records"></div></div></div>
                    </div>
                    <span class="hbar-value location-qty-value"><small class="location-inline-label">Qty</small><span data-location-value="qty"><?php echo $locationQtyAvailable?arm_h(arm_num($locationQty)):'—'; ?></span></span>
                    <span class="hbar-value location-sku-value"><small class="location-inline-label">SKU</small><span data-location-value="sku"><?php echo $locationSkuAvailable?arm_h(arm_num($locationSku)):'—'; ?></span></span>
                </div>
            <?php endforeach; ?>
            <?php if(!$allLocations): ?><div class="empty">No location data.</div><?php endif; ?>
        </div>
        <p class="location-controls-note">Controls apply to Locations only. Qty % uses signed location Qty / absolute net Qty across locations; SKU % uses location SKU / filtered total SKU. Each series has its own bar scale. Records % uses each group count divided by records across this list. Both shows Qty and SKU; each control applies to this panel only.</p>
    </section>
<?php endif; ?>

<?php if ($workspace === 'analysis'): ?>
<?php
$reasonSeries=[];
foreach($allReasons as $reasonRow){$reasonRow['full_label']=$reasonRow['label'];$reasonSeries[]=$reasonRow;}
?>
<section class="panel approved-adjustment-trend" data-adjustment-summary data-summary-metric="qty" data-summary-domain="reason" data-analysis-periods="<?php echo arm_h(json_encode($analysisPeriods['reason']??null,JSON_UNESCAPED_UNICODE)); ?>" data-analysis-period-bases="<?php echo arm_h(json_encode($monthlyMovementRows,JSON_UNESCAPED_UNICODE)); ?>" data-summary-records>
    <div class="panel-head trend-panel-head">
        <div>
            <h2>Type of Adjustment</h2>
            <div class="sub">
                <span data-summary-metric-description>Net Qty by reason · current applied filters</span>
            </div>
        </div>
        <div class="trend-toolbar">
            <?php $analysisPeriodToolbar('reason'); ?>
            <div class="trend-control summary-metric-control">
                <span class="trend-control-label">Graph Data</span>
                <div class="adjustment-display-switch" role="group" aria-label="Type of Adjustment graph data">
                    <button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button>
                    <button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button>
                    <button type="button" data-adjustment-graph-metric="records" aria-pressed="false">Records</button>
                    <button type="button" data-adjustment-graph-metric="both" aria-pressed="false" title="Qty and SKU">Both</button>
                </div>
            </div>
            <?php $recordDisplayControl(); ?>
        </div>
    </div>

    <?php $analysisPeriodOptions('reason'); ?>
    <div class="summary-both-legend" data-summary-both-legend hidden>
        <span><i class="legend-qty"></i>Qty <small>(negative: red)</small></span><span><i class="legend-sku"></i>SKU</span>
        <small>Each series uses its own scale. Compare exact values in the aligned rows below.</small>
    </div>
    <?php $trendQuantityShareTotal=$absoluteMovementTotal($reasonSeries,'qty_total');$trendQuantityMax=max(array_merge([1],array_map(function($r){return abs((float)($r['qty_total']??0));},$reasonSeries))); ?>
    <?php if(!$reasonSeries): ?><div class="empty">No reasons match the current filters.</div><?php endif; ?>
    <div class="adjustment-summary-scroll" role="region" aria-label="Type of Adjustment by category">
        <div class="summary-period-grid" style="--summary-periods:<?php echo max(1,count($reasonSeries)); ?>">
            <div class="summary-axis">
                <div class="summary-grid-axis" aria-hidden="true"></div>
                <div class="summary-grid-label summary-label-period">Reason</div>
                <div class="summary-grid-label summary-qty-cell" data-summary-row-label="qty">Qty</div>
                <div class="summary-grid-label summary-sku-cell" data-summary-row-label="sku">SKU</div>
                <div class="summary-grid-label summary-records-cell" data-summary-row-label="records">Records</div>
            </div>
            <?php foreach ($reasonSeries as $index=>$row): ?>
                <?php
                $summaryColumn=$index+2;
                $summaryRecordsMissing=!array_key_exists('records',$row);
                $summaryRecords=$summaryRecordsMissing?'—':number_format(intval($row['records']));
                $summaryRecordsPercent=$summaryRecordsMissing?'—':number_format($recordShareTotal>0?100*intval($row['records'])/$recordShareTotal:0,2).'%';
                $trendHeight=max(7,(int)round(abs((float)($row['qty_total']??0))/$trendQuantityMax*175));
                
                $summaryQtyMissing=!array_key_exists('qty_total',$row) || !array_key_exists('numeric_qty_rows',$row) || (intval($row['records']??0)>0 && intval($row['numeric_qty_rows'])===0);
                $summarySkuMissing=!array_key_exists('sku_total',$row);
                $summaryQty=$summaryQtyMissing?'—':arm_num((float)($row['qty_total']??0));
                $summaryQtyRatio=$trendQuantityShareTotal>0?100*(float)($row['qty_total']??0)/$trendQuantityShareTotal:0;
                if(abs($summaryQtyRatio)<0.005)$summaryQtyRatio=0;
                $summaryQtyPercent=$summaryQtyMissing?'—':number_format($summaryQtyRatio,2).'%';
                $summarySku=$summarySkuMissing?'—':arm_num((float)$row['sku_total']);
                $summarySkuPercent=$summarySkuMissing?'—':number_format($skuShareTotal>0?100*(float)$row['sku_total']/$skuShareTotal:0,2).'%';
                ?>
                <div class="summary-period-card">
                <div class="summary-period-plot <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" data-summary-graph-period data-period-title="<?php echo arm_h($row['full_label']); ?>" data-records="<?php echo arm_h((string)($row['records']??0)); ?>" data-records-available="<?php echo $summaryRecordsMissing?'0':'1'; ?>" data-records-total="<?php echo arm_h($summaryRecords); ?>" data-records-percent="<?php echo arm_h($summaryRecordsPercent); ?>" data-qty="<?php echo arm_h((string)($row['qty_total']??0)); ?>" data-qty-available="<?php echo $summaryQtyMissing?'0':'1'; ?>" data-qty-total="<?php echo arm_h($summaryQty); ?>" data-qty-percent="<?php echo arm_h($summaryQtyPercent); ?>" data-sku-available="<?php echo $summarySkuMissing?'0':'1'; ?>" data-sku="<?php echo arm_h((string)($row['sku_total']??0)); ?>" data-sku-total="<?php echo arm_h($summarySku); ?>" data-sku-percent="<?php echo arm_h($summarySkuPercent); ?>">
                    <div class="summary-primary-series">
                    <small class="summary-series-label" data-summary-primary-label hidden>Qty</small>
                    <span class="summary-period-value">
                        <span class="adjustment-record-value" data-adjustment-graph-value><?php echo arm_h($summaryQty); ?></span>
                    </span>
                    <div class="summary-period-bar" style="height:<?php echo $trendHeight; ?>px" title="<?php echo arm_h($row['full_label'].' • Net Qty '.$summaryQty.' • '.$summaryQtyPercent); ?>"></div>
                    </div>
                    <div class="summary-secondary-series" hidden>
                        <small class="summary-series-label">SKU</small>
                        <span class="summary-period-value"><span class="adjustment-record-value" data-adjustment-secondary-value></span></span>
                        <div class="summary-period-bar"></div>
                    </div>
                </div>
                <div class="summary-period-heading" title="<?php echo arm_h($row['full_label']); ?>"><?php echo arm_h($row['label']); ?></div>
                <div class="summary-period-cell summary-qty-cell <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Qty '.$summaryQty); ?>">
                    <small class="summary-inline-label">Qty</small><strong data-summary-qty-total="<?php echo arm_h((string)($row['qty_total']??0)); ?>" title="Signed sum of Quantity for this reason"><?php echo $summaryQtyMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$metricDisplay($summaryQty,(float)($row['qty_total']??0),$trendQuantityShareTotal,'Signed reason Qty divided by absolute net Qty across displayed reasons')); ?></strong>
                </div>
                <div class="summary-period-cell summary-sku-cell"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Total SKU '.arm_num((float)($row['sku_total']??0))); ?>">
                    <small class="summary-inline-label">SKU</small><strong data-summary-sku-total="<?php echo arm_h((string)($row['sku_total']??0)); ?>" title="Sum of SKU counts for this reason"><?php echo $summarySkuMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$skuCountDisplay($row['sku_total'])); ?></strong>
                </div>
                <div class="summary-period-cell summary-records-cell" data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Records '.$summaryRecords); ?>">
                    <small class="summary-inline-label">Records</small><strong data-summary-records-total="<?php echo arm_h((string)($row['records']??0)); ?>" title="Posted record count for this group; percentage of all filtered records"><?php echo $summaryRecordsMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$recordCountDisplay($row['records'])); ?></strong>
                </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="adjustment-summary-key"><span data-summary-percentage-description>Qty % uses signed period Qty divided by absolute net Qty across displayed reasons.</span> SKU counts rows with an Item for Inventory imports. Percentages are rounded to 2 decimals.</p>
</section>
<?php
$allianceSeries=[];foreach($allianceSummary['rows'] as $codeRow){$codeRow['full_label']=$codeRow['label'];$allianceSeries[]=$codeRow;}
$allianceQuery=array_merge($dashboardQueryBase,['workspace'=>'analysis']);
?>
<section id="reason-of-adjustment-analysis" class="panel approved-adjustment-trend" data-adjustment-summary data-summary-metric="qty" data-summary-domain="alliance" data-analysis-periods="<?php echo arm_h(json_encode($analysisPeriods['alliance']??null,JSON_UNESCAPED_UNICODE)); ?>" data-analysis-period-bases="<?php echo arm_h(json_encode($monthlyMovementRows,JSON_UNESCAPED_UNICODE)); ?>" data-summary-records data-alliance-many="<?php echo count($allianceSeries)>18?'true':'false'; ?>">
    <div class="panel-head trend-panel-head">
        <div>
            <h2>Reason of Adjustment</h2>
            <div class="sub">
                <span data-summary-metric-description>Net Qty by Alliance Reference Code · current filters</span>
            </div>
        </div>
        <div class="trend-toolbar">
            <?php $analysisPeriodToolbar('alliance'); ?>
            <div class="trend-control summary-metric-control">
                <span class="trend-control-label">Graph Data</span>
                <div class="adjustment-display-switch" role="group" aria-label="Reason of Adjustment graph data">
                    <button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button>
                    <button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button>
                    <button type="button" data-adjustment-graph-metric="records" aria-pressed="false">Records</button>
                    <button type="button" data-adjustment-graph-metric="both" aria-pressed="false" title="Qty and SKU">Both</button>
                </div>
            </div>
            <?php $recordDisplayControl(); ?>
        </div>
    </div>


    <?php $analysisPeriodOptions('alliance'); ?>
    <div class="summary-both-legend" data-summary-both-legend hidden>
        <span><i class="legend-qty"></i>Qty <small>(negative: red)</small></span><span><i class="legend-sku"></i>SKU</span>
        <small>Each series uses its own scale. Compare exact values in the aligned rows below.</small>
    </div>
    <?php $trendQuantityShareTotal=$grossQuantity;$trendQuantityMax=max(array_merge([1],array_map(function($r){return abs((float)($r['qty_total']??0));},$allianceSeries))); ?>
    <?php if(!empty($allianceSummary['error'])): ?><div class="empty">Alliance prefix summary is unavailable. Please ask System Admin to check database compatibility or prefix group limits.</div><?php endif; ?>
    <?php if(!$allianceSeries && empty($allianceSummary['error'])): ?><div class="empty">No Alliance prefixes match the current filters.</div><?php endif; ?>
    <div class="adjustment-summary-scroll" role="region" aria-label="Reason of Adjustment by category">
        <div class="summary-period-grid" style="--summary-periods:<?php echo max(1,count($allianceSeries)); ?>">
            <div class="summary-axis">
                <div class="summary-grid-axis" aria-hidden="true"></div>
                <div class="summary-grid-label summary-label-period">Prefix</div>
                <div class="summary-grid-label summary-qty-cell" data-summary-row-label="qty">Qty</div>
                <div class="summary-grid-label summary-sku-cell" data-summary-row-label="sku">SKU</div>
                <div class="summary-grid-label summary-records-cell" data-summary-row-label="records">Records</div>
            </div>
            <?php foreach ($allianceSeries as $index=>$row): ?>
                <?php
                $summaryColumn=$index+2;
                $summaryRecordsMissing=!array_key_exists('records',$row);
                $summaryRecords=$summaryRecordsMissing?'—':number_format(intval($row['records']));
                $summaryRecordsPercent=$summaryRecordsMissing?'—':number_format($recordShareTotal>0?100*intval($row['records'])/$recordShareTotal:0,2).'%';
                $trendHeight=max(7,(int)round(abs((float)($row['qty_total']??0))/$trendQuantityMax*175));
                
                $summaryQtyMissing=!array_key_exists('qty_total',$row) || !array_key_exists('numeric_qty_rows',$row) || (intval($row['records']??0)>0 && intval($row['numeric_qty_rows'])===0);
                $summarySkuMissing=!array_key_exists('sku_total',$row);
                $summaryQty=$summaryQtyMissing?'—':arm_num((float)($row['qty_total']??0));
                $summaryQtyRatio=$trendQuantityShareTotal>0?100*(float)($row['qty_total']??0)/$trendQuantityShareTotal:0;
                if(abs($summaryQtyRatio)<0.005)$summaryQtyRatio=0;
                $summaryQtyPercent=$summaryQtyMissing?'—':number_format($summaryQtyRatio,2).'%';
                $summarySku=$summarySkuMissing?'—':arm_num((float)$row['sku_total']);
                $summarySkuPercent=$summarySkuMissing?'—':number_format($skuShareTotal>0?100*(float)$row['sku_total']/$skuShareTotal:0,2).'%';
                ?>
                <div class="summary-period-card">
                <div class="summary-period-plot <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" data-summary-graph-period data-period-title="<?php echo arm_h($row['full_label']); ?>" data-records="<?php echo arm_h((string)($row['records']??0)); ?>" data-records-available="<?php echo $summaryRecordsMissing?'0':'1'; ?>" data-records-total="<?php echo arm_h($summaryRecords); ?>" data-records-percent="<?php echo arm_h($summaryRecordsPercent); ?>" data-qty="<?php echo arm_h((string)($row['qty_total']??0)); ?>" data-qty-available="<?php echo $summaryQtyMissing?'0':'1'; ?>" data-qty-total="<?php echo arm_h($summaryQty); ?>" data-qty-percent="<?php echo arm_h($summaryQtyPercent); ?>" data-sku-available="<?php echo $summarySkuMissing?'0':'1'; ?>" data-sku="<?php echo arm_h((string)($row['sku_total']??0)); ?>" data-sku-total="<?php echo arm_h($summarySku); ?>" data-sku-percent="<?php echo arm_h($summarySkuPercent); ?>">
                    <div class="summary-primary-series">
                    <small class="summary-series-label" data-summary-primary-label hidden>Qty</small>
                    <span class="summary-period-value">
                        <span class="adjustment-record-value" data-adjustment-graph-value><?php echo arm_h($summaryQty); ?></span>
                    </span>
                    <div class="summary-period-bar" style="height:<?php echo $trendHeight; ?>px" title="<?php echo arm_h($row['full_label'].' • Net Qty '.$summaryQty.' • '.$summaryQtyPercent); ?>"></div>
                    </div>
                    <div class="summary-secondary-series" hidden>
                        <small class="summary-series-label">SKU</small>
                        <span class="summary-period-value"><span class="adjustment-record-value" data-adjustment-secondary-value></span></span>
                        <div class="summary-period-bar"></div>
                    </div>
                </div>
                <div class="summary-period-heading alliance-code-label" title="<?php echo arm_h($row['full_label']); ?>"><?php echo arm_h($row['label']); ?></div>
                <div class="summary-period-cell summary-qty-cell <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Qty '.$summaryQty); ?>">
                    <small class="summary-inline-label">Qty</small><strong data-summary-qty-total="<?php echo arm_h((string)($row['qty_total']??0)); ?>" title="Signed sum of Quantity for this reason"><?php echo $summaryQtyMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$metricDisplay($summaryQty,(float)($row['qty_total']??0),$trendQuantityShareTotal,'Signed code Qty divided by positive plus absolute negative Qty in all filtered records')); ?></strong>
                </div>
                <div class="summary-period-cell summary-sku-cell"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Total SKU '.arm_num((float)($row['sku_total']??0))); ?>">
                    <small class="summary-inline-label">SKU</small><strong data-summary-sku-total="<?php echo arm_h((string)($row['sku_total']??0)); ?>" title="Sum of SKU counts for this reason"><?php echo $summarySkuMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$skuCountDisplay($row['sku_total'])); ?></strong>
                </div>
                <div class="summary-period-cell summary-records-cell" data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Records '.$summaryRecords); ?>">
                    <small class="summary-inline-label">Records</small><strong data-summary-records-total="<?php echo arm_h((string)($row['records']??0)); ?>" title="Posted record count for this group; percentage of all filtered records"><?php echo $summaryRecordsMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$recordCountDisplay($row['records'])); ?></strong>
                </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="adjustment-summary-key"><span data-summary-percentage-description>Qty % uses signed code Qty divided by positive plus absolute negative Qty in all filtered records.</span> SKU counts rows with an Item for Inventory imports. Percentages are rounded to 2 decimals.</p>


</section>
<?php endif; ?>


<?php if ($workspace==='analysis'): ?>
<?php
$categorySeries=[];
foreach($categoryTotals as $reasonRow){$reasonRow['full_label']=$reasonRow['label'];$categorySeries[]=$reasonRow;}
?>
<section class="panel approved-adjustment-trend" data-adjustment-summary data-summary-metric="qty" data-summary-domain="category" data-analysis-periods="<?php echo arm_h(json_encode($analysisPeriods['category']??null,JSON_UNESCAPED_UNICODE)); ?>" data-analysis-period-bases="<?php echo arm_h(json_encode($monthlyMovementRows,JSON_UNESCAPED_UNICODE)); ?>" data-summary-records data-alliance-many="<?php echo count($categorySeries)>18?'true':'false'; ?>">
    <div class="panel-head trend-panel-head">
        <div>
            <h2>Inventory Category Breakdown</h2>
            <div class="sub">
                <span data-summary-metric-description>Net Qty by inventory category · current applied filters</span>
            </div>
        </div>
        <div class="trend-toolbar">
            <?php $analysisPeriodToolbar('category'); ?>
            <div class="trend-control summary-metric-control">
                <span class="trend-control-label">Graph Data</span>
                <div class="adjustment-display-switch" role="group" aria-label="Inventory Category Breakdown graph data">
                    <button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button>
                    <button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button>
                    <button type="button" data-adjustment-graph-metric="records" aria-pressed="false">Records</button>
                    <button type="button" data-adjustment-graph-metric="both" aria-pressed="false" title="Qty and SKU">Both</button>
                </div>
            </div>
            <?php $recordDisplayControl(); ?>
        </div>
    </div>

    <?php $analysisPeriodOptions('category'); ?>
    <div class="summary-both-legend" data-summary-both-legend hidden>
        <span><i class="legend-qty"></i>Qty <small>(negative: red)</small></span><span><i class="legend-sku"></i>SKU</span>
        <small>Each series uses its own scale. Compare exact values in the aligned rows below.</small>
    </div>
    <?php $trendQuantityShareTotal=$absoluteMovementTotal($categorySeries,'qty_total');$trendQuantityMax=max(array_merge([1],array_map(function($r){return abs((float)($r['qty_total']??0));},$categorySeries))); ?>
    <?php if(!$categorySeries): ?><div class="empty">No inventory categories match the current filters.</div><?php endif; ?>
    <div class="adjustment-summary-scroll" role="region" aria-label="Inventory Category Breakdown by category">
        <div class="summary-period-grid" style="--summary-periods:<?php echo max(1,count($categorySeries)); ?>">
            <div class="summary-axis">
                <div class="summary-grid-axis" aria-hidden="true"></div>
                <div class="summary-grid-label summary-label-period">Category</div>
                <div class="summary-grid-label summary-qty-cell" data-summary-row-label="qty">Qty</div>
                <div class="summary-grid-label summary-sku-cell" data-summary-row-label="sku">SKU</div>
                <div class="summary-grid-label summary-records-cell" data-summary-row-label="records">Records</div>
            </div>
            <?php foreach ($categorySeries as $index=>$row): ?>
                <?php
                $summaryColumn=$index+2;
                $summaryRecordsMissing=!array_key_exists('records',$row);
                $summaryRecords=$summaryRecordsMissing?'—':number_format(intval($row['records']));
                $summaryRecordsPercent=$summaryRecordsMissing?'—':number_format($recordShareTotal>0?100*intval($row['records'])/$recordShareTotal:0,2).'%';
                $trendHeight=max(7,(int)round(abs((float)($row['qty_total']??0))/$trendQuantityMax*175));
                
                $summaryQtyMissing=!array_key_exists('qty_total',$row) || (array_key_exists('numeric_qty_rows',$row) && intval($row['records']??0)>0 && intval($row['numeric_qty_rows'])===0);
                $summarySkuMissing=!array_key_exists('sku_total',$row);
                $summaryQty=$summaryQtyMissing?'—':arm_num((float)($row['qty_total']??0));
                $summaryQtyRatio=$trendQuantityShareTotal>0?100*(float)($row['qty_total']??0)/$trendQuantityShareTotal:0;
                if(abs($summaryQtyRatio)<0.005)$summaryQtyRatio=0;
                $summaryQtyPercent=$summaryQtyMissing?'—':number_format($summaryQtyRatio,2).'%';
                $summarySku=$summarySkuMissing?'—':arm_num((float)$row['sku_total']);
                $summarySkuPercent=$summarySkuMissing?'—':number_format($skuShareTotal>0?100*(float)$row['sku_total']/$skuShareTotal:0,2).'%';
                ?>
                <div class="summary-period-card">
                <div class="summary-period-plot <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" data-summary-graph-period data-period-title="<?php echo arm_h($row['full_label']); ?>" data-records="<?php echo arm_h((string)($row['records']??0)); ?>" data-records-available="<?php echo $summaryRecordsMissing?'0':'1'; ?>" data-records-total="<?php echo arm_h($summaryRecords); ?>" data-records-percent="<?php echo arm_h($summaryRecordsPercent); ?>" data-qty="<?php echo arm_h((string)($row['qty_total']??0)); ?>" data-qty-available="<?php echo $summaryQtyMissing?'0':'1'; ?>" data-qty-total="<?php echo arm_h($summaryQty); ?>" data-qty-percent="<?php echo arm_h($summaryQtyPercent); ?>" data-sku-available="<?php echo $summarySkuMissing?'0':'1'; ?>" data-sku="<?php echo arm_h((string)($row['sku_total']??0)); ?>" data-sku-total="<?php echo arm_h($summarySku); ?>" data-sku-percent="<?php echo arm_h($summarySkuPercent); ?>">
                    <div class="summary-primary-series">
                    <small class="summary-series-label" data-summary-primary-label hidden>Qty</small>
                    <span class="summary-period-value">
                        <span class="adjustment-record-value" data-adjustment-graph-value><?php echo arm_h($summaryQty); ?></span>
                    </span>
                    <div class="summary-period-bar" style="height:<?php echo $trendHeight; ?>px" title="<?php echo arm_h($row['full_label'].' • Net Qty '.$summaryQty.' • '.$summaryQtyPercent); ?>"></div>
                    </div>
                    <div class="summary-secondary-series" hidden>
                        <small class="summary-series-label">SKU</small>
                        <span class="summary-period-value"><span class="adjustment-record-value" data-adjustment-secondary-value></span></span>
                        <div class="summary-period-bar"></div>
                    </div>
                </div>
                <div class="summary-period-heading" title="<?php echo arm_h($row['full_label']); ?>"><?php echo arm_h($row['label']); ?></div>
                <div class="summary-period-cell summary-qty-cell <?php echo (float)($row['qty_total']??0)<0?'negative':''; ?>"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Qty '.$summaryQty); ?>">
                    <small class="summary-inline-label">Qty</small><strong data-summary-qty-total="<?php echo arm_h((string)($row['qty_total']??0)); ?>" title="Signed sum of Quantity for this inventory category"><?php echo $summaryQtyMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$metricDisplay($summaryQty,(float)($row['qty_total']??0),$trendQuantityShareTotal,'Signed category Qty divided by absolute net Qty across displayed categories')); ?></strong>
                </div>
                <div class="summary-period-cell summary-sku-cell"  data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Total SKU '.arm_num((float)($row['sku_total']??0))); ?>">
                    <small class="summary-inline-label">SKU</small><strong data-summary-sku-total="<?php echo arm_h((string)($row['sku_total']??0)); ?>" title="Sum of SKU counts for this inventory category"><?php echo $summarySkuMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$skuCountDisplay($row['sku_total'])); ?></strong>
                </div>
                <div class="summary-period-cell summary-records-cell" data-summary-period="<?php echo $index; ?>" aria-label="<?php echo arm_h($row['full_label'].' Records '.$summaryRecords); ?>">
                    <small class="summary-inline-label">Records</small><strong data-summary-records-total="<?php echo arm_h((string)($row['records']??0)); ?>" title="Posted record count for this group; percentage of all filtered records"><?php echo $summaryRecordsMissing?'—':str_replace('data-adjustment-record-value','data-adjustment-summary-value data-adjustment-record-value',$recordCountDisplay($row['records'])); ?></strong>
                </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="adjustment-summary-key"><span data-summary-percentage-description>Qty % uses signed period Qty divided by absolute net Qty across displayed categories.</span> SKU counts rows with an Item for Inventory imports. Percentages are rounded to 2 decimals.</p>
</section>
<?php endif; ?>

<?php if ($workspace==='location_company'): ?>
<section id="business-group-breakdown" class="panel full-breakdown-panel locations-performance business-group-performance" data-adjustment-summary data-summary-domain="business_group" data-summary-records>
        <div class="panel-head trend-panel-head">
            <div class="location-heading"><h2>SW/Ocampos Breakdown</h2><div class="sub">Qty and SKU by SW/Ocampos group · current applied filters.</div></div>
            <div class="trend-toolbar">
                <span class="full-list-count"><?php echo number_format(count($businessGroupTotals)); ?> groups</span>
                <div class="trend-control"><span class="trend-control-label">Graph Data</span><div class="adjustment-display-switch" role="group" aria-label="SW/Ocampos graph data"><button type="button" data-adjustment-graph-metric="qty" class="active" aria-pressed="true">Qty</button><button type="button" data-adjustment-graph-metric="sku" aria-pressed="false">SKU</button><button type="button" data-adjustment-graph-metric="records" aria-pressed="false">Records</button><button type="button" data-adjustment-graph-metric="both" aria-pressed="false" title="Qty and SKU">Both</button></div></div>
                <?php $recordDisplayControl(); ?>
            </div>
        </div>
        <?php $groupQtyMax=1;$groupSkuMax=1;foreach($businessGroupTotals as $groupRow){$groupQtyMax=max($groupQtyMax,abs((float)($groupRow['qty_total']??0)));$groupSkuMax=max($groupSkuMax,abs((float)($groupRow['sku_total']??0)));} ?>
        <div class="location-list-head" aria-hidden="true"><span>Group</span><span>Records</span><span data-location-movement-heading>Movement · Qty</span><span>Qty</span><span>SKU</span></div>
        <div class="full-breakdown-list location-performance-list" role="region" aria-label="SW/Ocampos groups, Qty and SKU" tabindex="0">
            <?php foreach($businessGroupTotals as $row): ?>
                <?php $groupQty=(float)($row['qty_total']??0);$groupSku=(float)($row['sku_total']??0);$groupQtyAvailable=array_key_exists('qty_total',$row)&&(!array_key_exists('numeric_qty_rows',$row)||(int)$row['records']===0||(int)$row['numeric_qty_rows']>0);$groupSkuAvailable=array_key_exists('sku_total',$row); ?>
                <div class="hbar-row" data-location-row data-location-records="<?php echo intval($row['records']); ?>" data-location-records-total="<?php echo arm_h(number_format(intval($row['records']))); ?>" data-location-records-available="1" data-location-qty="<?php echo arm_h((string)$groupQty); ?>" data-location-sku="<?php echo arm_h((string)$groupSku); ?>" data-location-qty-total="<?php echo $groupQtyAvailable?arm_h(arm_num($groupQty)):'—'; ?>" data-location-sku-total="<?php echo $groupSkuAvailable?arm_h(arm_num($groupSku)):'—'; ?>" data-location-qty-available="<?php echo $groupQtyAvailable?'1':'0'; ?>" data-location-sku-available="<?php echo $groupSkuAvailable?'1':'0'; ?>">
                    <span class="hbar-name" title="<?php echo arm_h($row['label']); ?>"><?php echo arm_h($row['label']); ?></span>
                    <span class="location-records"><small class="location-inline-label">Records</small><span data-location-value="records" data-total="<?php echo arm_h(number_format(intval($row['records']))); ?>"><?php echo number_format($row['records']); ?></span></span>
                    <div class="location-movement-bars" aria-hidden="true">
                        <div class="location-bar-series" data-location-series="qty"><small>Qty</small><div class="hbar-track"><div class="hbar-fill <?php echo $groupQty<0?'location-negative':''; ?>" data-location-bar="qty" style="width:<?php echo $groupQtyAvailable?100*abs($groupQty)/$groupQtyMax:0; ?>%"></div></div></div>
                        <div class="location-bar-series" data-location-series="sku" hidden><small>SKU</small><div class="hbar-track"><div class="hbar-fill" data-location-bar="sku" style="width:<?php echo $groupSkuAvailable?100*abs($groupSku)/$groupSkuMax:0; ?>%"></div></div></div>
                        <div class="location-bar-series" data-location-series="records" hidden><small>Records</small><div class="hbar-track"><div class="hbar-fill" data-location-bar="records"></div></div></div>
                    </div>
                    <span class="hbar-value location-qty-value"><small class="location-inline-label">Qty</small><span data-location-value="qty"><?php echo $groupQtyAvailable?arm_h(arm_num($groupQty)):'—'; ?></span></span>
                    <span class="hbar-value location-sku-value"><small class="location-inline-label">SKU</small><span data-location-value="sku"><?php echo $groupSkuAvailable?arm_h(arm_num($groupSku)):'—'; ?></span></span>
                </div>
            <?php endforeach; ?>
            <?php if(!$businessGroupTotals): ?><div class="empty">No SW/Ocampos group data.</div><?php endif; ?>
        </div>
        <p class="location-controls-note">Controls apply to SW/Ocampos only. Qty % uses signed group Qty / absolute net Qty across groups; SKU % uses group SKU / filtered total SKU. Each series has its own bar scale. Records % uses each group count divided by records across this list. Both shows Qty and SKU; each control applies to this panel only.</p>
    </section>
<?php endif; ?>
<?php if ($workspace === 'management'): ?>

<section class="panel dashboard-layout-customizer" id="adjustmentDashboardCustomizer" aria-labelledby="adjustmentCustomizeTitle">
<div class="panel-head"><div><h2 id="adjustmentCustomizeTitle">Customize Dashboard</h2><div class="sub">Choose the layout and visible widgets across your Adjustment dashboard tabs.</div></div></div>
<form id="adjustmentLayoutForm">
<fieldset><legend>Dashboard Style</legend><div class="dash-style-options">
<?php foreach(['executive'=>'Executive','analytics'=>'Analytics','visual'=>'Visual','compact'=>'Compact','branch_focus'=>'Branch / Section Focus','audit_matrix'=>'Audit Matrix'] as $key=>$label): ?>
<label class="dash-layout-choice"><input type="radio" name="dash_style" value="<?php echo $key; ?>" <?php echo $key==='analytics'?'checked':''; ?>><span><?php echo arm_h($label); ?></span></label>
<?php endforeach; ?></div></fieldset>
<fieldset><legend>Widget Controls</legend><div class="dash-widget-options">
<?php foreach(['kpi'=>'KPI Cards','summary'=>'Adjustment Summary','type'=>'Type of Adjustment','reason'=>'Reason of Adjustment','category'=>'Inventory Category Breakdown','company'=>'Company Performance','company_summary'=>'Company Summary','locations'=>'Transacting Locations','business_group'=>'SW/Ocampos Breakdown','calculation'=>'Monthly / Quarterly Calculation','management'=>'Management Summary','warehouse'=>'Warehouse Summary','source'=>'Source Summary'] as $key=>$label): ?>
<label class="dash-layout-toggle"><span><?php echo arm_h($label); ?></span><input type="checkbox" name="dash_widgets" value="<?php echo $key; ?>" checked></label>
<?php endforeach; ?></div><p class="sub">Widget choices apply wherever that widget appears. Your graph data, display and color controls stay independent.</p></fieldset>
<div class="dash-layout-columns"><fieldset><legend>Chart View</legend><div class="dash-layout-segments">
<label class="dash-layout-choice"><input type="radio" name="dash_chart" value="bar" checked><span>Bar</span></label>
<label class="dash-layout-choice"><input type="radio" name="dash_chart" value="table"><span>Table</span></label>
</div><p class="sub">Table keeps the exact values and hides graph bars.</p></fieldset>
<fieldset><legend>Widget Size</legend><div class="dash-layout-segments">
<?php foreach(['small'=>'Small','medium'=>'Medium','large'=>'Large','full'=>'Full'] as $key=>$label): ?>
<label class="dash-layout-choice"><input type="radio" name="dash_size" value="<?php echo $key; ?>" <?php echo $key==='medium'?'checked':''; ?>><span><?php echo $label; ?></span></label>
<?php endforeach; ?></div></fieldset></div>
<div class="dash-layout-actions"><button type="submit" class="btn btn-primary">Save My Dashboard</button><button type="button" class="btn btn-light" id="adjustmentResetLayout">Reset to Default</button></div>
<p class="sub" id="adjustmentLayoutStatus" role="status" aria-live="polite">Saved per account in this browser. Use Management to change these preferences.</p>
</form></section>

<section class="panel">
    <div class="panel-head">
        <div>
            <h2>Management Summary</h2>
            <div class="sub">Operational indicators for the selected Adjustment Report filters.</div>
        </div>
    </div>
    <div class="management-grid">
        <div class="summary-box">
            <span>Records</span>
            <b><?php echo $recordCountDisplay($kpis['records']); ?></b>
            <small>Posted records</small>
        </div>
        <div class="summary-box">
            <span><?php echo arm_h($movementNetLabel); ?></span>
            <b>
                <?php echo $movementValueDisplay($kpis['net']); ?>
            </b>
            <small><?php echo arm_h($movementSubtitle); ?></small>
        </div>
        <div class="summary-box">
            <span>Warnings</span>
            <b><?php echo $recordCountDisplay($kpis['warnings']??0); ?></b>
            <small>Non-valid quality rows</small>
        </div>
        <div class="summary-box">
            <span>Errors</span>
            <b><?php echo $recordCountDisplay($kpis['errors']??0); ?></b>
            <small>Rows marked ERROR</small>
        </div>
    </div>
</section>

<div class="workspace-two-column">
    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>Warehouse Summary</h2>
                <div class="sub">Warehouses ranked by absolute net movement.</div>
            </div>
        </div>
        <div class="full-breakdown-list">
            <?php foreach ($warehouseTotals as $row): ?>
                <?php
                $percentage = abs((float) $row['total']) > 0
                    ? max(2, abs((float) $row['total']) / $warehouseMax * 100)
                    : 0;
                ?>
                <div class="hbar-row">
                    <span class="hbar-name">
                        <?php echo arm_h($row['label']); ?>
                        <small><?php echo $recordCountDisplay($row['records']); ?> records</small>
                    </span>
                    <div class="hbar-track">
                        <div class="hbar-fill" data-graph-sign="<?php echo (float)($row['total']??$row['qty_total']??0)<0?'negative':'positive'; ?>" style="width:<?php echo $percentage; ?>%"></div>
                    </div>
                    <span class="hbar-value">
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$warehouseTotals): ?>
                <div class="empty">No warehouse data.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel full-breakdown-panel">
        <div class="panel-head">
            <div>
                <h2>Source Summary</h2>
                <div class="sub">Excel import and ORDESK entry sources for the selected filters.</div>
            </div>
        </div>
        <div class="full-breakdown-list">
            <?php foreach ($sourceTotals as $row): ?>
                <?php
                $percentage = abs((float) $row['total']) > 0
                    ? max(2, abs((float) $row['total']) / $sourceMax * 100)
                    : 0;
                ?>
                <div class="hbar-row">
                    <span class="hbar-name">
                        <?php echo arm_h(str_replace('_', ' ', $row['label'])); ?>
                        <small><?php echo $recordCountDisplay($row['records']); ?> records</small>
                    </span>
                    <div class="hbar-track">
                        <div class="hbar-fill" data-graph-sign="<?php echo (float)($row['total']??$row['qty_total']??0)<0?'negative':'positive'; ?>" style="width:<?php echo $percentage; ?>%"></div>
                    </div>
                    <span class="hbar-value">
                        <?php echo arm_h(arm_dashboard_movement_value(
                            $row['total'],
                            $dashboardUsesQuantityMovement
                        )); ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <?php if (!$sourceTotals): ?>
                <div class="empty">No source data.</div>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php endif; ?>
</div>

<?php
$reportHtml = ob_get_clean();
$reportContext = arm_download_report_context($dashboardQueryBase, $workspace, $_SESSION, (float) ($kpis['sku_total'] ?? 0));
$reportContext['module'] = 'adjustment';
$reportContext['reportTitle'] = 'Adjustment Report';
echo odr_register_html($reportHtml, $reportContext);
?>

