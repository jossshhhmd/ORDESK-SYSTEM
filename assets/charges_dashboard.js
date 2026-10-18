/** V2.519: Independent Charges chart preferences over existing aggregates. */
(() => {
    'use strict';

    const defaults = { positive: '#4c80df', negative: '#c65054', records: '#8054cc' };
    const money = new Intl.NumberFormat('en-PH', {
        style: 'currency', currency: 'PHP', minimumFractionDigits: 2
    });
    const integer = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 0 });
    const percentage = value => value.toFixed(2) + '%';
    const node = (tag, className, content) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (content !== undefined) element.textContent = content;
        return element;
    };
    const svgNode = (tag, attributes) => {
        const element = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
        return element;
    };

    document.querySelectorAll('[data-charges-panel]').forEach(panel => {
        const modelElement = panel.querySelector('[data-charges-model]') || panel;
        let rows;
        try {
            rows = JSON.parse(modelElement.dataset.chargesModel);
            if (!Array.isArray(rows)) return;
        } catch (_) {
            return;
        }
        const originalRows = rows.slice();
        const tableRows = new Map([...panel.querySelectorAll('.charges-performance-table tbody tr')].map(tr => [tr.firstElementChild.textContent, tr]));
        const context = JSON.parse(panel.closest('[data-report-context]')?.dataset.reportContext || '{}');
        const key = ['ordesk.charges.visual.v519', context.accountId || 0, panel.dataset.chargesPanel].join(':');
        const state = {
            metric: 'amount',
            sort: 'default',
            display: modelElement.dataset.chargesDefaultDisplay || 'total',
            colors: { ...defaults }
        };
        try {
            const saved = JSON.parse((window.ORDESKPrefs||localStorage).getItem(key) || '{}');
            if (['amount', 'records', 'both'].includes(saved.metric)) state.metric = saved.metric;
            if (['total', 'percent', 'both'].includes(saved.display)) state.display = saved.display;
            if (['default', 'descending', 'ascending'].includes(saved.sort)) state.sort = saved.sort;
            Object.keys(defaults).forEach(series => {
                if (/^#[0-9a-f]{6}$/i.test(saved.colors?.[series] || '')) state.colors[series] = saved.colors[series];
            });
        } catch (_) {
            // Blocked browser storage does not prevent using the controls.
        }
        const amountBase = rows.reduce((sum, row) => sum + Math.abs(row.amount), 0);
        const recordsBase = rows.reduce((sum, row) => sum + row.records, 0);
        const maxima = {
            amount: Math.max(1, ...rows.map(row => Math.abs(row.amount))),
            records: Math.max(1, ...rows.map(row => row.records))
        };
        const share = (row, series) => {
            const base = series === 'amount' ? amountBase : recordsBase;
            return base ? row[series] / base * 100 : 0;
        };
        const color = (row, series) => row[series] === 0 ? '#bac5d5'
            : series === 'records' ? state.colors.records
                : row.amount < 0 ? state.colors.negative : state.colors.positive;
        const metrics = () => state.metric === 'both' ? ['amount', 'records'] : [state.metric];
        const value = (row, series) => {
            const label = series === 'amount' ? money.format(row.amount) : integer.format(row.records);
            if (state.display === 'percent') return percentage(share(row, series));
            return label;
        };
        const valueNode = (row, series) => {
            const wrapper = node('span', 'charges-value');
            wrapper.style.color = color(row, series);
            wrapper.append(node('strong', '', value(row, series)));
            if (state.display === 'both') wrapper.append(node('small', '', '(' + percentage(share(row, series)) + ')'));
            return wrapper;
        };
        const bar = (row, series, vertical) => {
            const track = node('div', vertical ? 'charges-bar-track' : 'charges-movement-track');
            const fill = node('i', 'charges-movement-fill');
            const size = row[series] ? Math.max(2, Math.abs(row[series]) / maxima[series] * 100) : 0;
            fill.style[vertical ? 'height' : 'width'] = size + '%';
            fill.style.backgroundColor = color(row, series);
            track.title = row.label + ' · ' + (series === 'amount' ? 'Amount: ' + money.format(row.amount) : 'Records: ' + integer.format(row.records));
            track.append(fill);
            return track;
        };

        function drawPerformance() {
            const table = panel.querySelector('.charges-performance-table');
            rows.forEach(row => {
                const tr = tableRows.get(row.label);
                if (tr) table.tBodies[0].append(tr);
            });
            const headings = table.querySelectorAll('thead th');
            headings[1].textContent = 'Records';
            headings[3].textContent = state.metric === 'records' ? 'Records' : state.metric === 'both' ? 'Amount / Records' : 'Amount';
            [...table.tBodies[0].rows].forEach((tr, index) => {
                const row = rows[index];
                if (!row) return;
                tr.classList.toggle('charges-zero', row.amount === 0 && row.records === 0);
                const cells = tr.children;
                cells[1].textContent = integer.format(row.records);
                cells[2].replaceChildren();
                cells[3].replaceChildren();
                metrics().forEach(series => {
                    const movement = node('div', 'charges-movement');
                    if (state.metric === 'both') movement.append(node('span', '', series === 'amount' ? 'Amount' : 'Records'));
                    movement.append(bar(row, series, false));
                    cells[2].append(movement);
                    const output = valueNode(row, series);
                    output.title = series === 'amount' ? 'Amount' : 'Records';
                    if (state.metric === 'both') output.prepend(node('span', 'charges-series-label', series === 'amount' ? 'Amount' : 'Records'));
                    cells[3].append(output);
                });
            });
        }

        function drawLine(container, series) {
            const drawing = svgNode('svg', { viewBox: '0 0 1000 220', role: 'img', 'aria-label': series === 'amount' ? 'Signed amount trend' : 'Record count trend' });
            const min = series === 'amount' ? Math.min(0, ...rows.map(row => row.amount)) : 0;
            const max = Math.max(1, ...rows.map(row => row[series]));
            const y = amount => 194 - (amount - min) / (max - min) * 174;
            drawing.append(svgNode('line', { x1: 20, x2: 980, y1: y(0), y2: y(0), stroke: '#dce6f5', 'stroke-width': 2 }));
            const points = rows.map((row, index) => [20 + index * 960 / Math.max(1, rows.length - 1), y(row[series])]);
            drawing.append(svgNode('polyline', {
                points: points.map(point => point.join(',')).join(' '),
                fill: 'none', stroke: state.colors[series === 'records' ? 'records' : 'positive'], 'stroke-width': 3
            }));
            points.forEach((point, index) => {
                const dot = svgNode('circle', { cx: point[0], cy: point[1], r: 5, fill: color(rows[index], series) });
                const title = svgNode('title', {});
                title.textContent = rows[index].label + ' · ' + value(rows[index], series);
                dot.append(title);
                drawing.append(dot);
            });
            container.append(drawing);
        }

        function drawDonut(container, series) {
            const wrapper = node('div', 'charges-donut');
            const drawing = svgNode('svg', { viewBox: '0 0 200 200', role: 'img', 'aria-label': (series === 'amount' ? 'Absolute amount' : 'Records') + ' distribution' });
            const base = series === 'amount' ? amountBase : recordsBase;
            let offset = 0;
            drawing.append(svgNode('circle', { cx: 100, cy: 100, r: 72, fill: 'none', stroke: '#edf2f8', 'stroke-width': 28 }));
            rows.forEach(row => {
                const size = base ? Math.abs(row[series]) / base * 100 : 0;
                if (!size) return;
                const segment = svgNode('circle', {
                    cx: 100, cy: 100, r: 72, fill: 'none', stroke: color(row, series),
                    'stroke-width': 28, pathLength: 100, 'stroke-dasharray': size + ' ' + (100 - size),
                    'stroke-dashoffset': -offset, transform: 'rotate(-90 100 100)'
                });
                const title = svgNode('title', {});
                title.textContent = row.label + ' · ' + value(row, series);
                segment.append(title);
                drawing.append(segment);
                offset += size;
            });
            wrapper.append(drawing, node('span', 'charges-donut-label', series === 'amount' ? 'Amount magnitude' : 'Records'));
            container.append(wrapper);
        }

        function drawTrend() {
            const chart = modelElement.dataset.chargesChart;
            const visual = panel.querySelector('[data-charges-visual]');
            const values = panel.querySelector('[data-charges-values]');
            visual.replaceChildren();
            values.replaceChildren();
            visual.dataset.chart = chart;
            visual.hidden = chart === 'table';
            if (chart === 'bar') {
                rows.forEach(row => {
                    const period = node('div', 'charges-period-plot');
                    period.setAttribute('aria-label', row.label);
                    const group = node('div', 'charges-bar-group');
                    metrics().forEach(series => {
                        const column = node('div', 'charges-bar-column');
                        if (state.metric === 'both') column.append(node('small', '', series === 'amount' ? 'Amt' : 'Rec'));
                        column.append(bar(row, series, true));
                        group.append(column);
                    });
                    period.append(group, node('b', '', row.label));
                    visual.append(period);
                });
            } else if (chart === 'line' || chart === 'donut') {
                metrics().forEach(series => {
                    const seriesContainer = node('div', 'charges-series-plot');
                    seriesContainer.append(node('b', '', series === 'amount' ? 'Amount' : 'Records'));
                    if (chart === 'line') drawLine(seriesContainer, series);
                    else drawDonut(seriesContainer, series);
                    visual.append(seriesContainer);
                });
            }
            rows.forEach(row => {
                const period = node('div', 'charges-period-value');
                period.append(node('b', '', row.label));
                metrics().forEach(series => {
                    if (state.metric === 'both') period.append(node('small', 'charges-series-label', series === 'amount' ? 'Amount' : 'Records'));
                    period.append(valueNode(row, series));
                });
                values.append(period);
            });
        }

        function render() {
            const sortMetric = state.metric === 'records' ? 'records' : 'amount';
            rows = originalRows.slice();
            if (state.sort !== 'default') {
                const direction = state.sort === 'descending' ? -1 : 1;
                rows.sort((a, b) => direction * (a[sortMetric] - b[sortMetric]));
            }
            panel.dataset.dashboardSortOrder = state.sort;
            panel.dataset.chargesSortedModel = JSON.stringify(rows);
            panel.dataset.chargesMetric = state.metric;
            panel.dataset.chargesDisplay = state.display;
            panel.querySelectorAll('[data-charges-metric]').forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.chargesMetric === state.metric));
            });
            panel.querySelectorAll('[data-charges-display]').forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.chargesDisplay === state.display));
            });
            panel.querySelectorAll('[data-charges-color]').forEach(input => {
                input.value = state.colors[input.dataset.chargesColor];
            });
            if (modelElement.dataset.chargesKind === 'trend') drawTrend();
            else drawPerformance();
        }
        function update() {
            render();
            try { (window.ORDESKPrefs||localStorage).setItem(key, JSON.stringify(state)); } catch (_) { /* Optional preference storage. */ }
            panel.dispatchEvent(new CustomEvent('charges:visual-change', { bubbles: true }));
        }
        panel.addEventListener('click', event => {
            const metric = event.target.closest('[data-charges-metric]');
            const display = event.target.closest('[data-charges-display]');
            const reset = event.target.closest('[data-charges-reset-colors]');
            if (!metric && !display && !reset) return;
            if (metric) state.metric = metric.dataset.chargesMetric;
            if (display) state.display = display.dataset.chargesDisplay;
            if (reset) state.colors = { ...defaults };
            update();
        });
        panel.addEventListener('input', event => {
            const input = event.target.closest('[data-charges-color]');
            if (!input || !/^#[0-9a-f]{6}$/i.test(input.value)) return;
            state.colors[input.dataset.chargesColor] = input.value;
            update();
        });
        const colorsMenu = panel.querySelector('.charges-colors');
        colorsMenu.addEventListener('toggle', () => {
            if (!colorsMenu.open) return;
            const popover = colorsMenu.querySelector('.charges-color-popover');
            const rect = colorsMenu.getBoundingClientRect();
            const left = Math.max(12, Math.min(rect.left, window.innerWidth - popover.offsetWidth - 12));
            popover.style.left = (left - rect.left) + 'px';
            popover.style.right = 'auto';
        });
        colorsMenu.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            colorsMenu.open = false;
            colorsMenu.querySelector('summary').focus();
        });
        panel.addEventListener('charges:sort-change', event => {
            state.sort = event.detail;
            update();
        });
        render();
    });
})();
