/** V2.519: Stable, per-panel ordering of already-authorised dashboard values. */
(() => {
    'use strict';

    const originalOrder = new WeakMap();
    let sequence = 0;
    const number = element => {
        if (!element) return null;
        const raw = element.matches('[data-total]') ? element : element.querySelector('[data-total]');
        const clone = element.cloneNode(true);
        clone.querySelectorAll('small, svg, button, .movement-share').forEach(child => child.remove());
        const value = String(raw ? raw.dataset.total : clone.textContent).trim().replace(/[,₱\s]/g, '');
        return /^-?\d+(\.\d+)?$/.test(value) ? Number(value) : null;
    };
    const remember = rows => rows.forEach(row => {
        if (!originalOrder.has(row)) originalOrder.set(row, sequence++);
    });
    const metric = panel => {
        if (panel.dataset.chargesMetric === 'records') return 'records';
        let summaryMetric = panel.dataset.summaryMetric;
        if (panel.querySelector('[data-company-summary-name]')) {
            summaryMetric = panel.closest('.adjustment-dashboard')?.querySelector('[data-summary-domain="company"]')?.dataset.summaryMetric;
        }
        return summaryMetric === 'records' ? 'records' : summaryMetric === 'sku' ? 'sku' : 'amount';
    };

    function rowValue(row, panel) {
        const selected = metric(panel);
        const plot = row.querySelector('[data-summary-graph-period]');
        if (plot) {
            const key = selected === 'records' ? 'records' : selected === 'sku' ? 'sku' : 'qty';
            return plot.dataset[key + 'Available'] === '0' ? null : Number(plot.dataset[key]);
        }
        if (row.hasAttribute('data-location-row')) {
            const key = selected === 'records' ? 'Records' : selected === 'sku' ? 'Sku' : 'Qty';
            return row.dataset['location' + key + 'Available'] === '0' ? null : Number(row.dataset['location' + key]);
        }
        if (row.hasAttribute('data-company-summary-name')) {
            return number(row.querySelector('[data-company-summary-' + (selected === 'sku' ? 'sku' : 'qty') + ']'));
        }
        if (row.matches('.rank-row')) return number(selected === 'sku' ? row.children[2] : row.querySelector('strong'));
        if (row.matches('.category-row')) return number(selected === 'records' ? row.children[1] : row.querySelector('strong'));
        if (row.matches('.hbar-row')) return number(row.querySelector('.hbar-value'));
        if (row.matches('.bar-col')) return Number(row.dataset.reportValue) || number(row.querySelector('.bar-value'));
        if (row.matches('tr')) {
            const heads = [...row.closest('table').querySelectorAll('thead th')];
            const preferred = selected === 'sku' ? /sku/i : selected === 'records' ? /records/i : /net|amount|total|qty|quantity/i;
            const indexes = heads.map((head, index) => {
                const label = head.textContent;
                if (index === 0 || !preferred.test(label) || /blank|share|%/i.test(label)) return null;
                const priority = /net/i.test(label) ? 100 : /amount/i.test(label) ? 90 : /qty|quantity/i.test(label) ? 80 : 70;
                return {index, priority};
            }).filter(Boolean).sort((a, b) => b.priority - a.priority || b.index - a.index).map(column => column.index);
            for (const index of indexes) {
                const value = number(row.children[index]);
                if (value !== null) return value;
            }
        }
        return null;
    }

    function rowsFor(panel) {
        for (const selector of ['.summary-period-card', '[data-location-row]', '[data-company-summary-name]', '.rank-row:not(.rank-head)', '.hbar-row', '.category-row:not(.category-head)', '.bar-col', 'table tbody tr']) {
            const rows = [...panel.querySelectorAll(selector)];
            if (rows.length > 0 && rows.some(row => rowValue(row, panel) !== null)) return rows;
        }
        return [];
    }

    function apply(panel) {
        if (panel.hasAttribute('data-charges-panel')) return;
        const rows = rowsFor(panel);
        remember(rows);
        const order = panel.dataset.dashboardSortOrder || 'default';
        rows.sort((a, b) => {
            if (order === 'default') return originalOrder.get(a) - originalOrder.get(b);
            const first = rowValue(a, panel);
            const second = rowValue(b, panel);
            if (first === null) return second === null ? originalOrder.get(a) - originalOrder.get(b) : 1;
            if (second === null) return -1;
            return (order === 'descending' ? second - first : first - second) || originalOrder.get(a) - originalOrder.get(b);
        });
        rows.forEach(row => row.parentElement.append(row));
        rows.filter(row => row.matches('.rank-row')).forEach((row, index) => {
            const rank = row.querySelector('.rank-pill');
            if (rank) rank.textContent = index + 1;
        });
    }

    function refresh(root = document) {
        root.querySelectorAll('section.panel').forEach(panel => {
            if (!panel.closest('[data-ordesk-report-root]')) return;
            if (panel.matches('.customizer, .adjustment-kpi-panel, .kpi-panel')) return;
            if (!panel.hasAttribute('data-charges-panel') && rowsFor(panel).length < 1) return;
            let control = panel.querySelector('[data-dashboard-sort]');
            if (!control) {
                const identity = panel.dataset.reportSectionId || panel.id || panel.querySelector('h2')?.textContent.trim();
                if (!identity) return;
                const reportRoot = panel.closest('[data-report-context]');
                let account = 0;
                try { account = JSON.parse(reportRoot?.dataset.reportContext || '{}').accountId || 0; } catch (_) { /* Optional metadata. */ }
                const key = ['ordesk.dashboard.sort.v519', account, reportRoot?.classList.contains('adjustment-dashboard') ? 'adjustment' : 'charges', identity].join(':');
                const label = document.createElement('label');
                label.className = 'dashboard-sort-control';
                label.dataset.dashboardSortUi = '';
                label.append(document.createTextNode('Sort'));
                control = document.createElement('select');
                control.dataset.dashboardSort = '';
                control.setAttribute('aria-label', 'Sort ' + (panel.querySelector('h2')?.textContent || 'dashboard'));
                [['default','Default order'], ['descending','Highest to Lowest'], ['ascending','Lowest to Highest']].forEach(([value, text]) => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = text;
                    control.append(option);
                });
                let order = panel.dataset.dashboardSortOrder || 'default';
                if (!panel.hasAttribute('data-charges-panel')) {
                    try { order = localStorage.getItem(key) || order; } catch (_) { /* Optional storage. */ }
                }
                if (!['default','descending','ascending'].includes(order)) order = 'default';
                control.value = order;
                panel.dataset.dashboardSortOrder = order;
                label.append(control);
                const basis = document.createElement('small');
                basis.dataset.dashboardSortBasis = '';
                label.append(basis);
                (panel.querySelector('.charges-controls, .trend-toolbar') || panel.querySelector('.panel-head') || panel).append(label);
                control.addEventListener('change', () => {
                    panel.dataset.dashboardSortOrder = control.value;
                    if (panel.hasAttribute('data-charges-panel')) panel.dispatchEvent(new CustomEvent('charges:sort-change', {detail:control.value}));
                    else {
                        try { localStorage.setItem(key, control.value); } catch (_) { /* Optional storage. */ }
                        apply(panel);
                    }
                });
            }
            const selected = metric(panel);
            const module = panel.closest('.adjustment-dashboard') ? 'adjustment' : 'charges';
            panel.querySelector('[data-dashboard-sort-basis]').textContent = 'By ' + (selected === 'records' ? 'Records' : selected === 'sku' ? 'SKU' : module === 'adjustment' ? 'signed Qty / movement' : 'signed Amount');
            apply(panel);
        });
    }

    window.ORDESKDashboardSort = { refresh };
    document.addEventListener('charges:visual-change', () => refresh());
    refresh();
})();
