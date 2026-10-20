/* V2.687: one signed-total contract for dashboard tables and their workbook snapshots. */
(() => {
    'use strict';
    const sum = values => {
        let total = 0, correction = 0, known = false;
        for (const value of values) {
            if (value === null || value === undefined || !Number.isFinite(Number(value))) continue;
            const next = Number(value) - correction, result = total + next;
            correction = (result - total) - next; total = result; known = true;
        }
        return known ? total : null;
    };
    const share = (value, basis) => value === null ? null : basis > 0 ? value / basis * 100 : 0;
    function complete(table, options) {
        const {rows, format, display = 'total'} = options;
        table.classList.add('ordesk-totals-table');
        const columns = options.columns.slice();
        const groups = new Map();
        columns.filter(column => !column.kind).forEach(column => {
            if (!groups.has(column.metric)) groups.set(column.metric, []);
            groups.get(column.metric).push(column);
        });
        for (const [metric, parts] of options.appendTotal === false ? [] : groups) {
            const column = {key: 'total:' + metric, label: groups.size === 1 ? 'Total' : 'Total ' + metric.toUpperCase(), metric, kind: 'total',
                get: row => sum(parts.map(part => part.get(row)))};
            const th = document.createElement('th'); th.textContent = column.label; th.className = 'ordesk-table-total'; th.scope = 'col';
            table.tHead.rows[table.tHead.rows.length - 1].append(th);
            column.basis = sum(rows.map(row => { const value = column.get(row); return value === null ? null : Math.abs(value); }));
            [...table.tBodies[0].rows].forEach((tr, index) => tr.append(cell(column, column.get(rows[index]))));
            columns.push(column);
        }
        columns.forEach(column => {
            if (column.basis === undefined) column.basis = sum(rows.map(row => { const value = column.get(row); return value === null ? null : Math.abs(value); }));
        });
        function cell(column, value) {
            const td = document.createElement('td');
            if (column.kind === 'total') td.className = 'ordesk-table-total';
            if (value !== null && value < 0) td.classList.add('ordesk-table-negative');
            if (value !== null) td.dataset.total = String(value);
            const percent = column.kind === 'pct' ? value : share(value, column.basis);
            td.textContent = value === null ? '\u2014' : column.kind === 'pct' || display === 'percent' ? percent.toFixed(2) + '%'
                : format(value, column.metric) + (display === 'both' ? ' \u00b7 ' + percent.toFixed(2) + '%' : '');
            return td;
        }
        // Existing year totals use the same share formula as the final Total, never a sum of percentages.
        columns.forEach((column, index) => {
            if (column.kind !== 'total') return;
            [...table.tBodies[0].rows].forEach((tr, rowIndex) => tr.cells[index + 1].replaceWith(cell(column, column.get(rows[rowIndex]))));
        });
        if (!table.tFoot) {
            const tr = table.createTFoot().insertRow(), label = document.createElement('th');
            label.scope = 'row'; label.textContent = 'Total'; tr.append(label);
            columns.forEach(column => tr.append(cell(column, column.aggregate ? column.aggregate(rows) : sum(rows.map(row => column.get(row))))));
        }
        const snapshotRows = rows.map(row => ({label: row.full_label || row.label, source: row}));
        snapshotRows.push({label: 'Total', footer: true});
        const snapshot = {
            columns: [{key: 'label', label: table.tHead.rows[0].cells[0].textContent}, ...columns.map((column, index) => ({key: 'v' + index, label: column.label, numeric: true, ...(column.kind === 'pct' ? {percentage: true} : {percentKey: 'p' + index})}))],
            rows: snapshotRows.map(row => {
                const out = {label: row.label};
                columns.forEach((column, index) => {
                    const value = row.footer ? (column.aggregate ? column.aggregate(rows) : sum(rows.map(item => column.get(item)))) : column.get(row.source);
                    // workbookSheets converts percentage columns to Excel fractions exactly once.
                    out['v' + index] = value;
                    if (column.kind !== 'pct') out['p' + index] = share(value, column.basis);
                });
                return out;
            }), display
        };
        table.dataset.ordeskTableSnapshot = JSON.stringify(snapshot);
        return snapshot;
    }
    window.ORDESKTableTotals = {sum, share, complete};
})();
