(function () {
    'use strict';

    const scriptUrl = new URL(document.currentScript.src, window.location.href);
    const workspaceNames = {
        overview: 'Overview',
        trends: 'Trends',
        location_company: 'Location & Company',
        analysis: 'Analysis',
        management: 'Management'
    };
    const palette = { positive: '#4d82dd', negative: '#c55353', sku: '#8056cd' };
    const dependencies = new Map();
    const numberFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 });

    function text(element) {
        return element ? element.textContent.replace(/\s+/g, ' ').trim() : '';
    }

    function ownText(element) {
        if (!element) return '';
        const copy = element.cloneNode(true);
        copy.querySelectorAll('small, svg, button').forEach(child => child.remove());
        return text(copy);
    }

    function numeric(value) {
        if (value === undefined || value === null || value === '' || value === '—') return null;
        const cleaned = String(value).replace(/[,₱\s]/g, '').replace(/^\((.*)\)$/, '-$1');
        return /^-?\d+(?:\.\d+)?$/.test(cleaned) ? Number(cleaned) : null;
    }

    function sourceValue(element) {
        const value = element?.matches('[data-total]') ? element : element?.querySelector('[data-total]');
        return numeric(value ? value.dataset.total : ownText(element));
    }

    function percentage(element) {
        const value = element?.matches('[data-percent]') ? element : element?.querySelector('[data-percent]');
        return value ? numeric(value.dataset.percent.replace('%', '')) : null;
    }

    function selectedText(panel, attribute) {
        return text(panel.querySelector('[' + attribute + '][aria-pressed="true"]'));
    }

    function colors(panel) {
        const color = (selector, fallback) => {
            const element = panel.querySelector(selector);
            return element ? getComputedStyle(element).backgroundColor : fallback;
        };
        return {
            positive: panel.querySelector('[data-chart-color-series="positive"]')?.value || color('.summary-period-plot:not(.negative) .summary-primary-series .summary-period-bar, [data-location-qty]:not([data-location-qty^="-"]) [data-location-bar="qty"], [data-graph-sign="positive"]', palette.positive),
            negative: panel.querySelector('[data-chart-color-series="negative"]')?.value || color('.summary-period-plot.negative .summary-primary-series .summary-period-bar, [data-location-qty^="-"] [data-location-bar="qty"], [data-graph-sign="negative"]', palette.negative),
            sku: panel.querySelector('[data-chart-color-series="sku"]')?.value || color('.summary-secondary-series .summary-period-bar, [data-location-bar="sku"], [data-company-summary-bar="sku"]', palette.sku)
        };
    }

    function metricColumns(includeRecords) {
        const columns = [
            { key: 'label', label: 'Period / Group' },
            { key: 'qty', label: 'Qty', numeric: true, percentKey: 'qtyPct' },
            { key: 'sku', label: 'SKU', numeric: true, percentKey: 'skuPct' }
        ];
        if (includeRecords) columns.push({ key: 'records', label: 'Records', numeric: true });
        return columns;
    }

    function extractPanel(panel, root, context) {
        const heading = panel.querySelector('h2');
        const block = {
            title: text(heading) || 'KPI Summary',
            subtitle: text(panel.querySelector('.panel-head .sub')),
            columns: [],
            rows: [],
            chart: null,
            display: panel.dataset.recordDisplay || root.dataset.recordDisplay || 'total'
        };
        const choice = {
            metric: panel.dataset.summaryMetric || 'qty',
            display: panel.dataset.recordDisplay || root.dataset.recordDisplay || 'total',
            colors: colors(panel)
        };
        const caption = panel.querySelector('[data-company-period-caption]');
        if (caption) {
            block.subtitle += ' · ' + text(caption).split(' · ')[0];
        }

        if (panel.classList.contains('adjustment-kpi-panel')) {
            block.title = 'KPI Summary';
            block.columns = [{ key: 'label', label: 'Indicator' }, { key: 'value', label: 'Value', numeric: true, percentKey: 'valuePct' }, { key: 'basis', label: 'Basis' }];
            panel.querySelectorAll('.adjustment-kpi-grid').forEach((grid, index) => {
                grid.querySelectorAll('.adjustment-kpi').forEach(card => {
                    const body = card.querySelector('div');
                    const label = text(body?.querySelector('span'));
                    block.rows.push({
                        label: /^(Total )?Records$/.test(label) ? label : (grid.classList.contains('adjustment-sku-grid') ? 'SKU · ' : 'Quantity · ') + label,
                        value: sourceValue(body?.querySelector('strong')),
                        valuePct: percentage(body?.querySelector('strong')),
                        basis: text(body?.querySelector('small'))
                    });
                });
            });
        } else if (panel.querySelector('[data-summary-graph-period]')) {
            block.columns = metricColumns(false);
            [...panel.querySelectorAll('[data-summary-graph-period]')].filter(plot => panel.dataset.summaryDomain || !(plot.closest('.summary-period-card') || {}).hidden).forEach(plot => {
                block.rows.push({
                    label: plot.dataset.periodTitle || text(plot.nextElementSibling),
                    qty: plot.dataset.qtyAvailable === '0' ? null : numeric(plot.dataset.qty),
                    sku: plot.dataset.skuAvailable === '0' ? null : numeric(plot.dataset.sku),
                    qtyPct: numeric((plot.dataset.qtyPercent || '').replace('%', '')),
                    skuPct: numeric((plot.dataset.skuPercent || '').replace('%', ''))
                });
            });
            block.chart = choice;
        } else if (panel.querySelector('[data-location-row]')) {
            block.columns = metricColumns(true);
            const elements = [...panel.querySelectorAll('[data-location-row]')];
            const qtyBase = elements.reduce((sum, row) => sum + (row.dataset.locationQtyAvailable === '0' ? 0 : Math.abs(numeric(row.dataset.locationQty) || 0)), 0);
            const skuBase = elements.reduce((sum, row) => sum + (row.dataset.locationSkuAvailable === '0' ? 0 : numeric(row.dataset.locationSku) || 0), 0);
            elements.forEach(row => {
                const qty = row.dataset.locationQtyAvailable === '0' ? null : numeric(row.dataset.locationQty);
                const sku = row.dataset.locationSkuAvailable === '0' ? null : numeric(row.dataset.locationSku);
                block.rows.push({
                    label: ownText(row.querySelector('.hbar-name')),
                    qty, sku,
                    qtyPct: qty === null ? null : qtyBase ? 100 * qty / qtyBase : 0,
                    skuPct: sku === null ? null : skuBase ? 100 * sku / skuBase : 0,
                    records: sourceValue(row.querySelector('.location-records'))
                });
            });
            block.chart = choice;
        } else if (panel.querySelector('[data-company-summary-name]')) {
            block.columns = metricColumns(true);
            const company = root.querySelector('[data-summary-domain="company"]');
            const plots = new Map([...company?.querySelectorAll('[data-summary-graph-period]') || []].map(plot => [plot.dataset.periodTitle, plot]));
            panel.querySelectorAll('[data-company-summary-name]').forEach(row => {
                const plot = plots.get(row.dataset.companySummaryName);
                block.rows.push({
                    label: row.dataset.companySummaryName,
                    qty: plot?.dataset.qtyAvailable === '0' ? null : numeric(plot?.dataset.qty),
                    sku: plot?.dataset.skuAvailable === '0' ? null : numeric(plot?.dataset.sku),
                    qtyPct: numeric((plot?.dataset.qtyPercent || '').replace('%', '')),
                    skuPct: numeric((plot?.dataset.skuPercent || '').replace('%', '')),
                    records: sourceValue(row.querySelector('[data-company-summary-records]'))
                });
            });
            block.chart = { metric: company?.dataset.summaryMetric || 'qty', display: company?.dataset.recordDisplay || 'total', colors: colors(panel) };
        } else if (panel.querySelector('table')) {
            const table = panel.querySelector('table');
            block.columns = [...table.querySelectorAll('thead th')].map((cell, index) => ({ key: 'c' + index, label: text(cell) }));
            table.querySelectorAll('tbody tr').forEach(row => {
                const cells = [...row.querySelectorAll('td')];
                if (cells.length !== block.columns.length) return;
                const result = {};
                cells.forEach((cell, index) => {
                    const value = sourceValue(cell);
                    result['c' + index] = index > 0 && value !== null ? value : text(cell);
                    if (index > 0 && value !== null) block.columns[index].numeric = true;
                    const share = percentage(cell);
                    if (share !== null) {
                        block.columns[index].percentKey = 'p' + index;
                        result['p' + index] = share;
                    }
                });
                block.rows.push(result);
            });
        } else if (panel.querySelector('.summary-box')) {
            block.columns = [{ key: 'label', label: 'Indicator' }, { key: 'value', label: 'Value', numeric: true }, { key: 'basis', label: 'Context' }];
            panel.querySelectorAll('.summary-box').forEach(box => {
                block.rows.push({ label: text(box.querySelector('span')), value: sourceValue(box.querySelector('b')), basis: text(box.querySelector('small')) });
            });
        } else {
            block.columns = metricColumns(true);
            panel.querySelectorAll('.hbar-row, .rank-row:not(.rank-head), .breakdown-row:not(.breakdown-head)').forEach(row => {
                const name = row.querySelector('.hbar-name, .breakdown-name') || row.querySelector('b');
                const value = row.querySelector('.hbar-value, strong');
                const skuText = text(row.querySelector('.hbar-name small')).match(/SKU:\s*([\d,.-]+)/i);
                const cells = [...row.children];
                const sku = skuText ? numeric(skuText[1]) : row.matches('.rank-row, .breakdown-row') ? sourceValue(cells[row.matches('.rank-row') ? 2 : 1]) : null;
                block.rows.push({
                    label: ownText(name),
                    qty: sourceValue(value),
                    qtyPct: percentage(value),
                    sku,
                    skuPct: sku === null ? null : context.skuTotal ? 100 * sku / context.skuTotal : 0,
                    records: numeric((text(name?.querySelector('small')).match(/([\d,]+) records/) || [])[1])
                });
            });
            if (block.rows.length) block.chart = choice;
        }
        if (block.chart) {
            block.subtitle += ' · Graph Data: ' + (selectedText(panel, 'data-adjustment-graph-metric') || block.chart.metric.toUpperCase());
            block.subtitle += ' · Display: ' + ({ total: 'Total', percent: '%', both: 'Total + %' }[block.chart.display] || 'Total');
        }
        if (!block.rows.length) block.empty = text(panel.querySelector('.empty')) || 'No data match the current filters.';
        return block;
    }

    function collectSnapshot(root) {
        if (!root || root.getAttribute('aria-busy') === 'true') throw new Error('Wait for the dashboard to finish loading.');
        const context = JSON.parse(root.dataset.reportContext || '{}');
        if (context.version !== 1 || !workspaceNames[context.workspace] || context.workspace !== root.dataset.workspace) {
            throw new Error('Reload the dashboard before downloading this report.');
        }
        const generated = new Date();
        context.generated = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', dateStyle: 'long', timeStyle: 'short' }).format(generated);
        context.filenameStamp = generated.toISOString().replace(/[:.]/g, '-');
        context.chartView = root.dataset.dashChart === 'table' ? 'Table' : 'Bar';
        const panels = selectedPanels(root);
        if (!panels.length) throw new Error('Select at least one report section.');
        const blocks = panels.map(panel => extractPanel(panel, root, context));
        if (!blocks.length) blocks.push({ title: 'No visible widgets', columns: [], rows: [], empty: 'All widgets are hidden. Enable widgets in Management to include them in this report.' });
        const rowCount = blocks.reduce((sum, block) => sum + block.rows.length, 0);
        if (rowCount > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        return { context, blocks, visualCards: visualCards(panels, blocks) };
    }

    function loadDependency(name) {
        if (name === 'zip' && window.JSZip) return Promise.resolve();
        if (name === 'canvas' && window.html2canvas) return Promise.resolve();
        if (name === 'pdf' && window.PDFLib) return Promise.resolve();
        if (!dependencies.has(name)) {
            const files = { canvas: 'vendor/report/html2canvas-1.4.1.min.js', zip: 'vendor/report/jszip-3.10.1.min.js', pdf: 'vendor/report/pdf-lib-1.17.1.min.js' };
            dependencies.set(name, new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = new URL(files[name], scriptUrl).href;
                const failure = () => {
                    clearTimeout(timeout);
                    dependencies.delete(name);
                    script.remove();
                    reject(new Error('Report assets could not load. Please reload and retry.'));
                };
                const timeout = setTimeout(failure, 20000);
                script.onload = () => { clearTimeout(timeout); resolve(); };
                script.onerror = failure;
                document.head.append(script);
            }));
        }
        return dependencies.get(name);
    }

    function xml(value) {
        return String(value ?? '').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\uFFFE\uFFFF]/g, '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' }[character]));
    }

    function columnName(index) {
        let result = '';
        for (index += 1; index > 0; index = Math.floor((index - 1) / 26)) result = String.fromCharCode(65 + (index - 1) % 26) + result;
        return result;
    }

    function cell(value, reference, style) {
        if (typeof value === 'number' && Number.isFinite(value)) return '<c r="' + reference + '" s="' + style + '"><v>' + value + '</v></c>';
        return '<c r="' + reference + '" s="' + style + '" t="inlineStr"><is><t xml:space="preserve">' + xml(value) + '</t></is></c>';
    }

    async function createExcel(snapshot) {
        await loadDependency('zip');
        const zip = new window.JSZip();
        const metadataRows = [
            ['Report', 'ORDESK Adjustment Report'],
            ['Workspace', snapshot.context.workspaceName],
            ['Generated (Asia/Manila)', snapshot.context.generated],
            ['Generated By', snapshot.context.generatedBy],
            ['Scope', snapshot.context.dataScope],
            ['Chart View', snapshot.context.chartView],
            ...snapshot.context.filters.map(filter => [filter.label, filter.value]),
            ...snapshot.blocks.map(block => [block.title + ' settings', block.subtitle + ' · Display: ' + (block.chart?.display || block.display)])
        ];
        const sheets = [{ name: 'Summary', columns: [{ label: 'Field' }, { label: 'Value' }], rows: metadataRows }];
        const usedNames = new Set(['Summary']);
        snapshot.blocks.forEach(block => {
            const columns = [];
            block.columns.forEach(column => {
                columns.push(column);
                if (column.percentKey) columns.push({ key: column.percentKey, label: column.label + ' %', percentage: true });
            });
            let name = block.title.replace(/[\\/*?:[\]]/g, ' ').slice(0, 31) || 'Data';
            const original = name;
            let suffix = 2;
            while (usedNames.has(name)) name = original.slice(0, 27) + ' ' + suffix++;
            usedNames.add(name);
            sheets.push({
                name,
                columns: columns.length ? columns : [{ key: 'message', label: 'Message' }],
                rows: block.rows.length ? block.rows.map(row => columns.map(column => column.percentage && row[column.key] !== null && row[column.key] !== undefined ? row[column.key] / 100 : row[column.key])) : [[block.empty]]
            });
        });
        let types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        let workbook = '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        let relationships = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        sheets.forEach((sheet, index) => {
            const id = index + 1;
            types += '<Override PartName="/xl/worksheets/sheet' + id + '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            workbook += '<sheet name="' + xml(sheet.name) + '" sheetId="' + id + '" r:id="rId' + id + '"/>';
            relationships += '<Relationship Id="rId' + id + '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' + id + '.xml"/>';
            let content = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
            sheet.columns.forEach((column, columnIndex) => {
                const width = index === 0 ? columnIndex === 0 ? 30 : 100 : column.numeric || column.percentage ? 20 : columnIndex === 0 ? 46 : 65;
                content += '<col min="' + (columnIndex + 1) + '" max="' + (columnIndex + 1) + '" width="' + width + '" customWidth="1"/>';
            });
            content += '</cols><sheetData><row r="1" ht="28" customHeight="1">' + sheet.columns.map((column, i) => cell(column.label, columnName(i) + '1', 1)).join('') + '</row>';
            sheet.rows.forEach((row, rowIndex) => {
                const number = rowIndex + 2;
                content += '<row r="' + number + '">' + row.map((value, i) => cell(value, columnName(i) + number, sheet.columns[i]?.percentage ? 3 : typeof value === 'number' ? 2 : 0)).join('') + '</row>';
            });
            content += '</sheetData><autoFilter ref="A1:' + columnName(sheet.columns.length - 1) + Math.max(1, sheet.rows.length + 1) + '"/></worksheet>';
            zip.file('xl/worksheets/sheet' + id + '.xml', content);
        });
        relationships += '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        zip.file('[Content_Types].xml', types + '</Types>');
        zip.file('xl/workbook.xml', workbook + '</sheets></workbook>');
        zip.file('xl/_rels/workbook.xml.rels', relationships);
        zip.file('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        zip.file('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF244A95"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="10" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        return zip.generateAsync({ type: 'blob', compression: 'DEFLATE', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    }

    function wrappedLines(ctx, value, width) {
        const lines = [];
        let current = '';
        for (const word of String(value ?? '—').split(/\s+/)) {
            if (ctx.measureText(word).width > width) {
                if (current) lines.push(current);
                current = '';
                for (const character of word) {
                    if (ctx.measureText(current + character).width > width && current) { lines.push(current); current = ''; }
                    current += character;
                }
            } else if (ctx.measureText(current ? current + ' ' + word : word).width > width && current) {
                lines.push(current);
                current = word;
            } else current = current ? current + ' ' + word : word;
        }
        if (current) lines.push(current);
        return lines.length ? lines : [''];
    }

    function visiblePanels(root) {
        return [...root.querySelectorAll('section.panel')].filter(panel => !panel.classList.contains('dashboard-layout-customizer') && !panel.classList.contains('dash-widget-hidden') && !panel.hidden);
    }

    const selections = new Map();

    function selectedPanels(root) {
        const panels = visiblePanels(root);
        const chosen = selections.get(root.dataset.workspace);
        return chosen ? panels.filter((panel, index) => chosen.has(index)) : panels;
    }

    function visualCards(panels, blocks) {
        return panels.flatMap((panel, index) => {
            const clone = panel.cloneNode(true);
            clone.querySelectorAll('.trend-toolbar, .trend-control, .chart-color-menu, .view-all, button, form, input, select, textarea, [data-company-period-list], [data-company-period-caption], .company-period-buttons, details').forEach(element => element.remove());
            clone.querySelectorAll('[id]').forEach(element => element.removeAttribute('id'));
            clone.removeAttribute('id');
            const computed = getComputedStyle(panel);
            for (const property of computed) {
                if (property.startsWith('--')) clone.style.setProperty(property, computed.getPropertyValue(property));
            }
            clone.classList.add('report-visual-card');
            clone.style.width = '100%';
            clone.style.maxWidth = 'none';
            const settings = document.createElement('p');
            settings.className = 'report-card-settings';
            const block = blocks[index];
            const displayName = { total: 'Total', percent: '%', both: 'Total + %' };
            settings.textContent = block.chart ? 'Graph Data: ' + ({qty:'Qty',sku:'SKU',both:'Both'}[block.chart.metric]) + ' · Display: ' + displayName[block.chart.display] : 'Display: ' + (displayName[block.display] || 'Total');
            const localPeriod = panel.querySelector('[data-company-period-caption]');
            if (localPeriod) settings.textContent = 'Period: ' + text(localPeriod).split(' · ')[0] + ' · ' + settings.textContent;
            const period = panel.querySelector('.trend-switch .active');
            if (period) settings.textContent = 'Period: ' + text(period) + ' · ' + settings.textContent;
            (clone.querySelector('.panel-head') || clone).append(settings);
            const rows = [...clone.querySelectorAll('.full-breakdown-list .hbar-row, .company-summary-row, table tbody tr')];
            // Long rankings keep their original row design and continue on another card.
            if (rows.length > 12 && !clone.querySelector('[data-summary-graph-period]')) {
                const cards = [];
                for (let start = 0; start < rows.length; start += 12) {
                    const part = clone.cloneNode(true);
                    const partRows = [...part.querySelectorAll('.full-breakdown-list .hbar-row, .company-summary-row, table tbody tr')];
                    partRows.forEach((row, number) => { if (number < start || number >= start + 12) row.remove(); });
                    const caption = part.querySelector('.report-card-settings');
                    if (caption) caption.textContent += ' · Rows ' + (start + 1) + '–' + Math.min(start + 12, rows.length) + ' of ' + rows.length;
                    cards.push(part.outerHTML);
                }
                return cards;
            }
            return [clone.outerHTML];
        });
    }

    function reportHeader(ctx, snapshot) {
        ctx.fillStyle = '#244a95';
        ctx.font = '700 30px "Segoe UI", Arial, sans-serif';
        ctx.fillText('ORDESK', 54, 48);
        ctx.font = '16px "Segoe UI", Arial, sans-serif';
        ctx.fillStyle = '#60718b';
        ctx.fillText('Office Request & Dispatch System', 54, 74);
        ctx.font = '700 24px "Segoe UI", Arial, sans-serif';
        ctx.fillStyle = '#183b75';
        ctx.fillText('ADJUSTMENT REPORT · ' + snapshot.context.workspaceName, 54, 113);
        ctx.font = '16px "Segoe UI", Arial, sans-serif';
        ctx.fillStyle = '#60718b';
        ctx.fillText('Generated ' + snapshot.context.generated + ' (Asia/Manila)', 54, 140);
        wrappedLines(ctx, 'Generated By: ' + snapshot.context.generatedBy, 520).forEach((line, index) => ctx.fillText(line, 1000, 47 + 23 * index));
        const filters = snapshot.context.filters.filter(filter => filter.value !== 'All').map(filter => filter.label + ': ' + filter.value);
        const lines = wrappedLines(ctx, 'Filters: ' + (filters.join(' · ') || 'All applied filters') + ' · Other filters: All', 1492);
        let y = 172;
        for (const line of lines) { ctx.fillText(line, 54, y); y += 23; }
        return y + 18;
    }

    async function* renderReportPages(snapshot, maxHeight = 1700) {
        await loadDependency('canvas');
        const staging = document.createElement('div');
        staging.className = 'adjustment-dashboard report-export-mode';
        staging.dataset.dashChart = snapshot.context.chartView.toLowerCase();
        staging.style.cssText = 'position:absolute;left:-20000px;top:0;width:1280px;padding:0;background:#fff;pointer-events:none;';
        staging.setAttribute('aria-hidden', 'true');
        document.body.append(staging);
        const probe = document.createElement('canvas').getContext('2d');
        const headerHeight = reportHeader(probe, snapshot);
        let pieces = [];
        let used = headerHeight;
        let number = 0;
        function completePage() {
            number += 1;
            const canvas = document.createElement('canvas');
            canvas.width = 3200;
            canvas.height = Math.ceil((used + 60) * 2);
            const ctx = canvas.getContext('2d');
            ctx.scale(2, 2);
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, 1600, canvas.height / 2);
            let y = reportHeader(ctx, snapshot);
            for (const piece of pieces) {
                ctx.drawImage(piece.canvas, 54, y, 1492, piece.height);
                y += piece.height + 20;
                piece.canvas.width = 0;
                piece.canvas.height = 0;
            }
            ctx.font = '14px "Segoe UI", Arial, sans-serif';
            ctx.fillStyle = '#60718b';
            ctx.fillText('ORDESK Adjustment Report · ' + snapshot.context.workspaceName, 54, used + 34);
            ctx.textAlign = 'right';
            ctx.fillText('Page ' + number, 1546, used + 34);
            pieces = [];
            used = headerHeight;
            return canvas;
        }
        try {
            if (document.fonts?.ready) await document.fonts.ready;
            for (const html of snapshot.visualCards) {
                staging.innerHTML = html;
                const card = staging.firstElementChild;
                card.querySelectorAll('.full-breakdown-list, .location-performance-list, .table-wrap, .approved-bars').forEach(element => {
                    element.style.maxHeight = 'none';
                    element.style.height = 'auto';
                    element.style.overflow = 'visible';
                });
                const canvas = await window.html2canvas(card, {
                    scale: 2,
                    backgroundColor: '#ffffff',
                    logging: false,
                    windowWidth: 1600,
                    windowHeight: 1000,
                    scrollX: 0,
                    scrollY: 0,
                    useCORS: false,
                    allowTaint: false,
                    removeContainer: true
                });
                const height = canvas.height / canvas.width * 1492;
                if (height > 3000) { canvas.width = 0; throw new Error('Narrow the selected sections before exporting this visual report.'); }
                if (pieces.length && used + height + 80 > maxHeight) yield completePage();
                pieces.push({ canvas, height });
                used += height + 20;
                await new Promise(resolve => setTimeout(resolve, 0));
            }
            if (!pieces.length && number === 0) throw new Error('Select at least one report section.');
            if (pieces.length) yield completePage();
        } finally {
            staging.remove();
            pieces.forEach(piece => { piece.canvas.width = 0; piece.canvas.height = 0; });
        }
    }

    function canvasBlob(canvas, type = 'image/png') {
        return new Promise((resolve, reject) => canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('The report image could not be generated.')), type, .96));
    }

    async function createPdf(snapshot, progress) {
        await loadDependency('pdf');
        const pdf = await window.PDFLib.PDFDocument.create();
        pdf.setTitle('ORDESK Adjustment Report — ' + snapshot.context.workspaceName);
        pdf.setAuthor(snapshot.context.generatedBy);
        const font = await pdf.embedFont(window.PDFLib.StandardFonts.Helvetica);
        let count = 0;
        for await (const canvas of renderReportPages(snapshot, 1050)) {
            const image = await pdf.embedPng(await (await canvasBlob(canvas)).arrayBuffer());
            const landscape = canvas.width >= canvas.height;
            const dimensions = landscape ? [841.89, 595.28] : [595.28, 841.89];
            const page = pdf.addPage(dimensions);
            const scale = Math.min((dimensions[0] - 32) / image.width, (dimensions[1] - 42) / image.height);
            page.drawImage(image, { x: (dimensions[0] - image.width * scale) / 2, y: dimensions[1] - 16 - image.height * scale, width: image.width * scale, height: image.height * scale });
            canvas.width = 0;
            canvas.height = 0;
            count += 1;
            if (progress) progress(count);
        }
        pdf.getPages().forEach((page, index) => {
            page.drawText('Page ' + (index + 1) + ' of ' + count, { x: page.getWidth() - 100, y: 10, size: 9, font });
        });
        return new Blob([await pdf.save()], { type: 'application/pdf' });
    }

    function saveBlob(blob, name) {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = name;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
    }

    const trigger = document.getElementById('adjustmentDownloadReport');
    const menu = document.getElementById('adjustmentReportMenu');
    const status = document.getElementById('adjustmentReportStatus');
    let busy = false;

    function closeMenu(focus) {
        if (!menu || !trigger) return;
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (focus) trigger.focus();
    }

    function updateWorkspace() {
        const root = document.getElementById('adjustmentDashboardContent');
        if (!root || !trigger) return;
        trigger.setAttribute('aria-label', 'Download ' + (workspaceNames[root.dataset.workspace] || 'Adjustment') + ' Report');
        const label = menu?.querySelector('[data-report-workspace-label]');
        if (label) label.textContent = workspaceNames[root.dataset.workspace] || 'Adjustment Report';
    }

    function updateSelectionCount() {
        const count = menu.querySelector('[data-report-selection-count]');
        const root = document.getElementById('adjustmentDashboardContent');
        if (count && root) count.textContent = '(' + selectedPanels(root).length + ')';
    }

    function refreshSectionPicker() {
        const root = document.getElementById('adjustmentDashboardContent');
        const list = menu.querySelector('[data-report-section-list]');
        if (!root || !list) return;
        const panels = visiblePanels(root);
        if (!selections.has(root.dataset.workspace)) selections.set(root.dataset.workspace, new Set(panels.map((panel, index) => index)));
        list.replaceChildren();
        panels.forEach((panel, index) => {
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.dataset.reportSectionIndex = index;
            input.checked = selections.get(root.dataset.workspace).has(index);
            const name = document.createElement('span');
            name.textContent = text(panel.querySelector('h2')) || 'KPI Summary';
            label.append(input, name);
            list.append(label);
        });
        updateSelectionCount();
    }

    function feedback(message, error = false) {
        if (!status) return;
        status.textContent = message;
        status.dataset.error = String(error);
    }

    async function download(format) {
        if (busy || !['png', 'pdf', 'xlsx'].includes(format)) return;
        busy = true;
        trigger.disabled = true;
        closeMenu(false);
        try {
            const snapshot = collectSnapshot(document.getElementById('adjustmentDashboardContent'));
            const baseName = 'ORDESK-Adjustment-' + snapshot.context.workspace + '-' + snapshot.context.filenameStamp;
            feedback('Preparing ' + snapshot.context.workspaceName + ' Report…');
            await new Promise(resolve => setTimeout(resolve, 0));
            if (format === 'xlsx') {
                saveBlob(await createExcel(snapshot), baseName + '.xlsx');
            } else if (format === 'pdf') {
                saveBlob(await createPdf(snapshot, count => feedback('Preparing ' + snapshot.context.workspaceName + ' Report · page ' + count + '…')), baseName + '.pdf');
            } else {
                await loadDependency('zip');
                const zip = new window.JSZip();
                let first = null;
                let count = 0;
                for await (const canvas of renderReportPages(snapshot)) {
                    count += 1;
                    const blob = await canvasBlob(canvas);
                    if (!first) first = blob;
                    zip.file(baseName + '-page-' + count + '.png', await blob.arrayBuffer());
                    canvas.width = 0;
                    canvas.height = 0;
                    feedback('Preparing ' + snapshot.context.workspaceName + ' Report · page ' + count + '…');
                }
                if (count === 1) saveBlob(first, baseName + '.png');
                else saveBlob(await zip.generateAsync({ type: 'blob', compression: 'STORE' }), baseName + '-PNG-pages.zip');
            }
            feedback('Report generated successfully. Download started.');
        } catch (error) {
            feedback('Unable to generate the report. ' + (error.message && /^(Select|Wait|Reload|Narrow|A report value|Report assets)/.test(error.message) ? error.message : 'Please try again.'), true);
        } finally {
            busy = false;
            trigger.disabled = false;
        }
    }

    if (trigger && menu) {
        trigger.addEventListener('click', () => {
            menu.hidden = !menu.hidden;
            trigger.setAttribute('aria-expanded', String(!menu.hidden));
            if (!menu.hidden) { refreshSectionPicker(); menu.querySelector('[data-report-format]').focus(); }
        });
        menu.addEventListener('click', event => {
            const action = event.target.closest('[data-report-select]');
            if (action) {
                const root = document.getElementById('adjustmentDashboardContent');
                selections.set(root.dataset.workspace, new Set(action.dataset.reportSelect === 'all' ? visiblePanels(root).map((panel, index) => index) : []));
                refreshSectionPicker();
            }
            const option = event.target.closest('[data-report-format]');
            if (option) download(option.dataset.reportFormat);
        });
        menu.addEventListener('change', event => {
            const input = event.target.closest('[data-report-section-index]');
            if (!input) return;
            const root = document.getElementById('adjustmentDashboardContent');
            const chosen = selections.get(root.dataset.workspace);
            if (input.checked) chosen.add(Number(input.dataset.reportSectionIndex));
            else chosen.delete(Number(input.dataset.reportSectionIndex));
            updateSelectionCount();
        });
        menu.addEventListener('keydown', event => {
            const options = [...menu.querySelectorAll('button')];
            const index = options.indexOf(document.activeElement);
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                options[(index + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length].focus();
            }
        });
        document.addEventListener('click', event => {
            if (!event.target.closest('.adjustment-report-download')) closeMenu(false);
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !menu.hidden) closeMenu(true);
        });
        const main = document.getElementById('adjustmentDashboardContent')?.parentElement;
        if (main) new MutationObserver(() => { updateWorkspace(); closeMenu(false); }).observe(main, { childList: true });
        updateWorkspace();
    }

    window.ORDESKAdjustmentReports = Object.freeze({ collectSnapshot, createExcel, createPdf, renderReportPages });
}());
