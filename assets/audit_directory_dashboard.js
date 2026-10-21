/* V2.695: adapters for the installed Charges chart and shared report contracts. */
(() => {
    'use strict';
    const panel = document.querySelector('[data-directory-position]');
    if (!panel) return;
    const totals = window.ORDESKTableTotals;
    if (totals) {
        const complete = totals.complete;
        totals.complete = function (table, options) {
            // Charges completes its table before mounting it into the panel.
            const ownSnapshot = options.columns.length === 1 && options.columns[0].key === 'snapshot';
            if (!panel.contains(table) && !ownSnapshot) return complete(table, options);
            table.tHead.rows[0].cells[1].textContent = 'Total';
            const result = complete(table, {...options, appendTotal: false,
                columns: options.columns.map(column => ({...column, label: 'Total'}))});
            table.tFoot.rows[0].cells[0].textContent = 'Grand total';
            result.rows[result.rows.length - 1].label = 'Grand total';
            table.dataset.ordeskTableSnapshot = JSON.stringify(result);
            return result;
        };
    }
    const links = JSON.parse(panel.dataset.positionLinks || '{}');
    const model = JSON.parse(panel.querySelector('[data-cov-chart]').dataset.covChart);
    const emptyScope = model.rows.every(row => row.records === 0);
    function linkLabels() {
        if (emptyScope) {
            panel.querySelectorAll('.cov-empty').forEach(note => {
                if (note.textContent !== 'No active employees match these filters.') note.textContent = 'No active employees match these filters.';
            });
            if (panel.querySelector('.cov-empty')) panel.querySelector('.empty')?.remove();
        }
        panel.querySelectorAll('.cov-name, .cov-values-table tbody th, .cov-pv-name').forEach(label => {
            if (label.querySelector('a')) return;
            const name = label.title || label.textContent.trim();
            if (!links[name]) return;
            const anchor = document.createElement('a');
            anchor.href = links[name]; anchor.textContent = label.textContent;
            anchor.setAttribute('aria-label', 'View active employees: ' + name);
            label.replaceChildren(anchor);
        });
    }
    new MutationObserver(linkLabels).observe(panel.querySelector('[data-cov-rows]'), {childList: true, subtree: true});
    linkLabels();
})();
