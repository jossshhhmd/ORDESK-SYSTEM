<?php
/**
 * V2.519: Charges presentation only. Accept existing authorised aggregates;
 * never query, classify, reconcile or mutate financial records here.
 */
function cdv_controls(): void
{
    ?>
    <div class="charges-controls" data-charges-controls>
        <div class="charges-control">
            <span>Graph Data</span>
            <div class="charges-switch" role="group" aria-label="Graph data">
                <?php foreach (['amount' => 'Amount', 'records' => 'Records', 'both' => 'Both'] as $value => $label): ?>
                    <button type="button" data-charges-metric="<?php echo $value; ?>" aria-pressed="<?php echo $value === 'amount' ? 'true' : 'false'; ?>"><?php echo $label; ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="charges-control">
            <span>Display</span>
            <div class="charges-switch" role="group" aria-label="Value display">
                <?php foreach (['total' => 'Total', 'percent' => '%', 'both' => 'Total + %'] as $value => $label): ?>
                    <button type="button" data-charges-display="<?php echo $value; ?>" aria-pressed="<?php echo $value === 'total' ? 'true' : 'false'; ?>"><?php echo $label; ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <details class="charges-colors">
            <summary>Colors <span aria-hidden="true">▾</span></summary>
            <div class="charges-color-popover">
                <?php foreach (['positive' => ['Amount', '#4c80df'], 'negative' => ['Negative amount', '#c65054'], 'records' => ['Records', '#8054cc']] as $key => $color): ?>
                    <label><?php echo $color[0]; ?><input type="color" data-charges-color="<?php echo $key; ?>" value="<?php echo $color[1]; ?>"></label>
                <?php endforeach; ?>
                <button type="button" data-charges-reset-colors>Reset colors</button>
            </div>
        </details>
    </div>
    <?php
}

function cdv_model(array $rows, string $labelKey): array
{
    return array_map(static function (array $row) use ($labelKey): array {
        return [
            'label' => (string)($row[$labelKey] ?? ''),
            'amount' => (float)($row['total'] ?? 0),
            'records' => (int)($row['records'] ?? 0),
        ];
    }, $rows);
}

function cdv_payload(array $rows): string
{
    return htmlspecialchars(
        json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function cdv_basis(): void
{
    ?>
    <p class="charges-basis">Amount % = signed group amount ÷ sum of absolute group amounts in this panel. Records % = group records ÷ total records in this panel. Both uses separate scales. Amounts and counts retain the current Charges rules.</p>
    <?php
}

function cdv_performance(array $rows, string $labelKey, string $title, string $id, string $countLabel): void
{
    $model = cdv_model($rows, $labelKey);
    ?>
    <section class="panel charges-performance-panel" data-charges-panel="<?php echo acm_h($id); ?>" data-charges-kind="performance" data-charges-model="<?php echo cdv_payload($model); ?>">
        <div class="panel-head charges-panel-head">
            <div>
                <h2><?php echo acm_h($title); ?></h2>
                <div class="sub">Current filtered activity, including existing zero-activity catalog entries.</div>
            </div>
            <span class="full-list-count"><?php echo ad_int(count($rows)) . ' ' . acm_h($countLabel); ?></span>
        </div>
        <?php cdv_controls(); ?>
        <div class="charges-performance-scroll" tabindex="0" role="region" aria-label="<?php echo acm_h($title); ?>">
            <table class="charges-performance-table">
                <thead><tr><th><?php echo $labelKey === 'company' ? 'Company' : 'Branch / Section'; ?></th><th>Records</th><th>Movement</th><th>Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($model as $row): ?>
                        <tr>
                            <th scope="row" title="<?php echo acm_h($row['label']); ?>"><?php echo acm_h($row['label']); ?></th>
                            <td><?php echo ad_int($row['records']); ?></td>
                            <td></td>
                            <td><?php echo ad_money($row['amount']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$model): ?><tr><td colspan="4" class="empty">No activity matches the current filters.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php cdv_basis(); ?>
    </section>
    <?php
}

function cdv_trend(array $model, string $chartType, string $display): void
{
    ?>
    <div data-charges-model="<?php echo cdv_payload($model); ?>" data-charges-kind="trend" data-charges-chart="<?php echo acm_h($chartType); ?>" data-charges-default-display="<?php echo acm_h($display); ?>">
        <div class="charges-trend-visual" data-charges-visual></div>
        <div class="charges-period-values" data-charges-values>
            <?php foreach ($model as $row): ?>
                <div><b><?php echo acm_h($row['label']); ?></b><span><?php echo ad_money($row['amount']); ?></span><small><?php echo ad_int($row['records']); ?> records</small></div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php cdv_basis(); ?>
    <?php
}
