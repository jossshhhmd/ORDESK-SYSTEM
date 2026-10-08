(function () {
    'use strict';
    const money = new Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'});
    const count = new Intl.NumberFormat('en-PH', {maximumFractionDigits:0});
    const colors = ['#4c80df', '#a6c2f1', '#168a86', '#8056cd', '#d9a22b'];
    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    const value = (row, year) => row.years?.[year.id] || {amount:0, records:0};
    const sources = root => [...root.querySelectorAll('[data-audit-part]')];
    const eligible = root => root.dataset.workspace === 'overview' && sources(root).length === 8;

    function snapshot(root, context) {
        const parts = sources(root).map(panel => ({id:panel.dataset.reportSectionId, ...JSON.parse(panel.dataset.auditModel)}));
        const series = parts[0].series;
        const blocks = parts.map(part => {
            const columns = [{key:'label', label:part.key === 'summary' ? 'Period' : 'Indicator / Group'}];
            series.forEach(year => columns.push({key:'amount_' + year.id, label:year.label + ' Amount (PHP)', numeric:true},
                {key:'records_' + year.id, label:year.label + ' Records', numeric:true}));
            return {title:part.title, subtitle:'Audit Report · selected years and applied filters', display:'total', columns,
                rows:part.rows.map(row => {
                    const result = {label:row.label};
                    series.forEach(year => {result['amount_' + year.id] = value(row, year).amount; result['records_' + year.id] = value(row, year).records;});
                    return result;
                }), empty:'No activity matches the selected filters.'};
        });
        if (blocks.reduce((sum, block) => sum + block.rows.length, 0) > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        return {context:{...context, reportLayout:'audit', chartView:'Audit Report', dataScope:'Selected Charges years and applied filters; canonical totals, complete detailed group rows.'},
            blocks, auditParts:parts, series, visualCards:[]};
    }

    function legend(series) {
        return '<div class="ar-legend">' + series.map((year, index) => '<span><i style="background:' + colors[index % colors.length] + '"></i>' + escape(year.label) + '</span>').join('') + '</div>';
    }
    function kpis(part, series) {
        return '<div class="ar-kpis">' + part.rows.map((row, index) => '<div><span class="ar-kpi-mark ar-mark-' + index + '">●</span><h3>' + escape(row.label) + '</h3>' +
            series.map((year, i) => '<div class="ar-kpi-value' + (i ? ' ar-secondary' : '') + '"><small>' + escape(year.label) + '</small><strong>' + money.format(value(row, year).amount) + '</strong><span>' + count.format(value(row, year).records) + ' records</span></div>').join('') + '</div>').join('') + '</div>';
    }
    function trend(part, series) {
        const rows = part.rows;
        const max = Math.max(1, ...rows.flatMap(row => series.map(year => Math.abs(value(row, year).amount))));
        const step = 510 / Math.max(1, rows.length), bar = Math.min(25, step / (series.length + 1));
        let svg = '<svg viewBox="0 0 600 230" role="img" aria-label="Charges Trend by selected year">';
        for (let i = 0; i <= 4; i++) {
            const y = 180 - i * 38;
            svg += '<line x1="75" x2="585" y1="' + y + '" y2="' + y + '" stroke="#e4ecf7"/><text x="67" y="' + (y + 4) + '" text-anchor="end" font-size="10" fill="#63758e">' + escape(new Intl.NumberFormat('en-PH',{notation:'compact',maximumFractionDigits:1}).format(max * i / 4)) + '</text>';
        }
        rows.forEach((row, index) => {
            const center = 75 + (index + .5) * step;
            svg += '<text x="' + center + '" y="202" text-anchor="middle" font-size="10" fill="#244a95">' + escape(row.label) + '</text>';
            series.forEach((year, i) => {
                const amount = value(row, year).amount, height = Math.abs(amount) / max * 152;
                svg += '<rect x="' + (center + (i - series.length / 2) * bar) + '" y="' + (180 - height) + '" width="' + Math.max(1, bar - 2) + '" height="' + height + '" rx="2" fill="' + colors[i % colors.length] + '"><title>' + escape(row.label + ' · ' + year.label + ' · ' + money.format(amount)) + '</title></rect>';
            });
        });
        return legend(series) + '<p class="ar-note">Amount (PHP) · bar height shows magnitude; signed values in Charges Summary.</p>' + svg + '</svg>';
    }
    function category(part, series) {
        const shades = ['#df5968','#8056cd','#8299b4','#e8b22e'];
        return '<div class="ar-gauges">' + part.rows.map((row, index) => {
            const base = part.rows.reduce((sum, item) => sum + Math.abs(value(item, series[0]).amount), 0);
            const share = base ? value(row, series[0]).amount / base * 100 : 0;
            const magnitude = Math.min(100, Math.abs(share));
            return '<div><h3>' + escape(row.label) + '</h3><svg viewBox="0 0 200 110" role="img" aria-label="' + escape(row.label + ' ' + series[0].label + ' share ' + share.toFixed(1) + '%') + '"><path d="M20 90 A70 70 0 0 1 160 90" fill="none" stroke="#e5edf6" stroke-width="20"/><path d="M20 90 A70 70 0 0 1 160 90" fill="none" stroke="' + shades[index % shades.length] + '" stroke-width="20" stroke-dasharray="' + (magnitude / 100 * Math.PI * 70) + ' ' + (Math.PI * 70) + '"/><text x="90" y="76" text-anchor="middle" font-size="22" font-weight="700" fill="#244a95">' + share.toFixed(1) + '%</text></svg>' +
                series.map((year, i) => '<p class="ar-gauge-value' + (i ? ' ar-secondary' : '') + '">' + escape(year.label) + ': ' + money.format(value(row, year).amount) + '</p>').join('') + '</div>';
        }).join('') + '</div><p class="ar-note">Share of ' + escape(series[0].label) + ' Charges · signed amount / sum of absolute category amounts.</p>';
    }
    function bars(part, series, limit) {
        const rows = part.rows.slice(0, limit);
        const max = Math.max(1, ...rows.flatMap(row => series.map(year => Math.abs(value(row, year).amount))));
        return legend(series) + (rows.length ? rows.map((row, index) => '<div class="ar-bar-row"><h3>' + (part.key === 'company' ? (index + 1) + '. ' : '') + escape(row.label) + '</h3>' + series.map((year, i) => '<div class="ar-bar-series"><small>' + escape(year.label) + '</small><div class="ar-track"><span style="width:' + (Math.abs(value(row, year).amount) / max * 100) + '%;background:' + colors[i % colors.length] + '"></span></div><b>' + money.format(value(row, year).amount) + '</b></div>').join('') + '</div>').join('') : '<p class="ar-note">No activity matches the selected filters.</p>');
    }
    function table(part, rows, series, continuation) {
        // Long names wrap; amounts and records always keep their own aligned columns.
        return '<section class="ar-table-section"><h2>' + escape(part.title) + (continuation ? ' · continued' : '') + '</h2><table><thead><tr><th>' + (part.key === 'summary' ? 'Period' : part.title.replace(' Performance', '')) + '</th>' + series.map(year => '<th>' + escape(year.label) + ' Amount</th><th>' + escape(year.label) + ' Records</th>').join('') + '</tr></thead><tbody>' + (rows.length ? rows.map(row => '<tr><th scope="row">' + escape(row.label) + '</th>' + series.map(year => '<td>' + money.format(value(row, year).amount) + '</td><td>' + count.format(value(row, year).records) + '</td>').join('') + '</tr>').join('') : '<tr><td colspan="' + (1 + series.length * 2) + '">No activity matches the selected filters.</td></tr>') + '</tbody></table></section>';
    }
    async function* render(snapshot) {
        const parts = Object.fromEntries(snapshot.auditParts.map(part => [part.key, part]));
        const staging = document.createElement('div');
        staging.className = 'ar-staging';
        staging.style.cssText = 'position:absolute;left:-20000px;top:0;width:1280px;background:#fff;pointer-events:none;';
        staging.setAttribute('aria-hidden','true');
        document.body.append(staging);
        const header = title => '<header class="ar-header"><strong>ORDESK</strong><h1>CHARGES REPORT</h1><h2>' + title + '</h2><p>' + snapshot.context.filters.filter(filter => !['Trend Series','Trend Period','Focused Branch'].includes(filter.label)).map(filter => escape(filter.label + ': ' + filter.value)).join(' · ') + '</p></header>';
        let page, number = 0;
        function begin(title) {page = document.createElement('article'); page.className = 'ar-page'; page.innerHTML = header(title); staging.replaceChildren(page);}
        async function capture() {
            number++;
            const footer = document.createElement('footer'); footer.className = 'ar-footer';
            footer.innerHTML = '<span>Audit Department · Generated by ' + escape(snapshot.context.generatedBy) + '<br>' + escape(snapshot.context.generated) + ' (Asia/Manila)</span><span>Page ' + number + '</span>';
            page.append(footer);
            page.style.minHeight = '904px';
            return window.html2canvas(page, {scale:2,backgroundColor:'#ffffff',logging:false,windowWidth:1600,windowHeight:1100,scrollX:0,scrollY:0,useCORS:false,allowTaint:false,removeContainer:true});
        }
        async function* addBlock(node, title) {
            page.append(node);
            if (page.scrollHeight > 852 && page.children.length > 2) {
                node.remove(); yield await capture(); begin(title); page.append(node);
            }
            // Split table rows after measuring, repeating headers without cutting values.
            const tbody = node.querySelector('tbody');
            if (!tbody) {
                if (page.scrollHeight > 852) throw new Error('Narrow the selected years to keep the Audit Report readable.');
                return;
            }
            while (page.scrollHeight > 852 && tbody.children.length > 1) {
                const rest = [];
                while (page.scrollHeight > 852 && tbody.children.length > 1) {
                    rest.unshift(tbody.lastElementChild.cloneNode(true));
                    tbody.lastElementChild.remove();
                }
                yield await capture(); begin(title);
                const next = node.cloneNode(true); next.querySelector('tbody').replaceChildren(...rest);
                next.querySelector('h2').textContent = node.querySelector('h2').textContent.replace(' · continued','') + ' · continued';
                page.append(next); node = next;
                // Continue with the new tbody, preserving the remaining rows in order.
                yield* splitContinuation(node, title);
                return;
            }
            if (page.scrollHeight > 852) throw new Error('Narrow the selected years to keep the Audit Report readable.');
        }
        async function* splitContinuation(node, title) {
            const body = node.querySelector('tbody');
            if (page.scrollHeight <= 852) return;
            const rest = [];
            while (page.scrollHeight > 852 && body.children.length > 1) {rest.unshift(body.lastElementChild.cloneNode(true));body.lastElementChild.remove();}
            if (page.scrollHeight > 852) throw new Error('Narrow the selected years to keep the Audit Report readable.');
            yield await capture(); begin(title);
            const next = node.cloneNode(true); next.querySelector('tbody').replaceChildren(...rest);page.append(next);
            yield* splitContinuation(next, title);
        }
        try {
            if (document.fonts?.ready) await document.fonts.ready;
            begin('Executive Overview');
            const summary = document.createElement('div'); summary.innerHTML = kpis(parts.kpi,snapshot.series);
            yield* addBlock(summary, 'Executive Overview · continued');
            const cards = [
                ['Charges Trend', trend(parts.trend,snapshot.series)],
                ['Category Breakdown', category(parts.category,snapshot.series)],
                ['Company Performance', bars(parts.company,snapshot.series,5)],
                ['SW / Ocampos Breakdown', bars(parts.business,snapshot.series,parts.business.rows.length)]
            ];
            for (let i = 0; i < cards.length; i += 2) {
                const grid = document.createElement('div'); grid.className = 'ar-grid';
                grid.innerHTML = cards.slice(i,i+2).map(([title,content]) => '<section class="ar-card"><h2>' + title + '</h2>' + content + '</section>').join('');
                yield* addBlock(grid, 'Executive Overview · continued');
            }
            yield await capture(); begin('Detailed Performance');
            for (const key of ['summary','branch','area']) {
                const part = parts[key];
                const total = {label:'Total', years:{}};
                snapshot.series.forEach(year => {
                    total.years[year.id] = part.rows.reduce((sum, row) => ({amount:sum.amount + value(row,year).amount,
                        records:sum.records + value(row,year).records}), {amount:0,records:0});
                });
                let rows = part.rows.length ? [...part.rows,total] : [];
                let tableSeries = snapshot.series;
                // Large year selections use a vertical Year column instead of tiny columns.
                if (snapshot.series.length > 3) {
                    rows = rows.flatMap(row => snapshot.series.map(year => ({label:row.label + ' · ' + year.label, years:{selected:value(row,year)}})));
                    tableSeries = [{id:'selected',label:'Selected Year'}];
                }
                // Bound measuring work per chunk; do not lay out a 20,000-row DOM table.
                for (let offset = 0; offset < Math.max(1,rows.length); offset += 24) {
                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = table(part,rows.slice(offset,offset+24),tableSeries,offset > 0);
                    yield* addBlock(wrapper, 'Detailed Performance · continued');
                }
            }
            yield await capture();
        } finally {staging.remove();}
    }
    window.ORDESKChargesAuditReports = {eligible,sources,snapshot,render};
})();
