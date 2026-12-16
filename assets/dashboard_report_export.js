// V2.548: Audit template bundled with the primary exporter to avoid silent dependency fallback.
/* V2.668: measured inner-space budgets and readable gauge continuations. */
// V2.680: build id so the live server can be checked from the browser console (F12).
console.info('ORDESK report build 2.681 · dashboard_report_export.js');
// Audit Directory and Admin Office Directory share one report layout.
function isDirectoryModule(m) { return m === 'audit_directory' || m === 'admin_office_directory' || m === 'mis_directory'; }
function isAcalModule(m) { return m === 'audit_calendar' || m === 'mis_calendar' || m === 'admin_calendar'; } // MIS Calendar shares the Audit Calendar report
window.ORDESKReportStage = (() => {
    'use strict';
    const WIDTH = 1840, HEIGHT = 1000, MARGIN = 40;
    const dense = message => { const error = new Error(message); error.dense = true; return error; };
    const rect = node => node.getBoundingClientRect();
    const visible = node => {
        const box = rect(node), style = getComputedStyle(node);
        return box.width > 0 && box.height > 0 && style.display !== 'none' && style.visibility !== 'hidden';
    };
    const textNodes = root => {
        const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        const result = [];
        while (walk.nextNode()) if (walk.currentNode.textContent.trim() && visible(walk.currentNode.parentElement)) result.push(walk.currentNode);
        return result;
    };
    // The card is deliberately full size. Only the visible drawings, data rows and
    // KPI tiles count toward fill; wrappers, padding and backgrounds never do.
    function inkRect(image) {
        const box = rect(image), ink = (image.dataset.arInk || '').split(',').map(Number);
        if (ink.length !== 4 || ink.some(value => !Number.isFinite(value))) return box;
        return {left:box.left + box.width * ink[0], top:box.top + box.height * ink[1],
            right:box.left + box.width * (ink[0] + ink[2]), bottom:box.top + box.height * (ink[1] + ink[3])};
    }
    function painted(card) {
        const selector = '.cov-plot-section > img,.cov-plot-section > svg,.aov-plot,.ar-plot-image,.ar-gauge-image,.aov-gauge-legend,.cov-category-gauges img,.cov-category-gauges .cov-name,.cov-category-gauges .cov-gauge-value,.cov-category-gauges .cov-gauge-caption,.cov-category-gauges .cov-cat-years,.ar-gauges img,.ar-gauges h3,.ar-gauges .ar-gauge-value,table,.ar-co-grid,.approved-kpi-grid,.ar-kpi-cards,.adjustment-kpi-grid,.management-grid,.cov-row,.aov-row,.aov-values-row,.company-summary-row,[data-location-row],.hbar-row,canvas';
        const nodes = [...card.querySelectorAll(selector + ',[data-directory-status] [data-status-chart] svg,[data-directory-tenure] .adir-tenure-bars')].filter(node => visible(node) && !node.closest('[hidden]'));
        // A table is the meaningful region; its cells must not double count it.
        const leaves = nodes.filter(node => !nodes.some(other => other !== node && other.contains(node)));
        if (leaves.length) return leaves.map(node => node instanceof HTMLImageElement ? inkRect(node) : rect(node));
        return textNodes(card).filter(node => !node.parentElement.closest('h1,h2,.ar-slide-title,.sub,.panel-subtitle,.report-card-settings')).flatMap(node => {
            const range = document.createRange(); range.selectNodeContents(node);
            return [...range.getClientRects()];
        }).filter(box => box.width > 0 && box.height > 0);
    }
    function contentBounds(card) {
        const boxes = painted(card);
        if (!boxes.length) return null;
        return {left:Math.min(...boxes.map(box => box.left)), right:Math.max(...boxes.map(box => box.right)),
            top:Math.min(...boxes.map(box => box.top)), bottom:Math.max(...boxes.map(box => box.bottom))};
    }
    const stretchMemo = new WeakMap();
    const fontFloor = node => {
        const element = node.parentElement;
        if (element.closest('h1,h2,.ar-slide-title')) return 44;
        if (element.closest('.sub,.panel-subtitle,.ar-metric-title')) return 24;
        if (element.closest('h3,h4,label,table,th,td,.cov-legend,.aov-legend,.ar-legend,.cov-category-gauges,.aov-row,.cov-row,.company-summary-row')) return 22;
        return 20;
    };
    // Live cards retain dashboard ancestors and their high-specificity 11-18px
    // rules. Raise only undersized text on the report copy, preserving larger
    // KPI numbers and the dashboard itself. Keep the audit as the final gate.
    function reflowText(card) {
        for (const node of textNodes(card)) {
            const element = node.parentElement;
            const floor = fontFloor(node);
            const size = parseFloat(getComputedStyle(element).fontSize);
            if (!Number.isFinite(size) || size + 0.1 >= floor) continue;
            element.style.setProperty('font-size', floor + 'px', 'important');
            const line = parseFloat(getComputedStyle(element).lineHeight);
            if (Number.isFinite(line) && line < floor * 1.2) element.style.setProperty('line-height', '1.25', 'important');
        }
    }
    function layoutFrame(card, content) {
        // Every live card retains dashboard ancestors for selector context.
        // Remove their layout boxes for ALL panels, not just the first KPI slide.
        for (let ancestor = card.parentElement; ancestor && ancestor !== content; ancestor = ancestor.parentElement) {
            ancestor.style.setProperty('display', 'contents', 'important');
        }
        const geometry = {'box-sizing':'border-box', width:WIDTH + 'px', 'min-width':'0', 'max-width':WIDTH + 'px',
            height:HEIGHT + 'px', 'min-height':'0', 'max-height':HEIGHT + 'px', margin:'0',
            position:'absolute', top:'0', right:'auto', bottom:'auto', left:'0', transform:'none',
            display:'flex', 'flex-direction':'column', 'align-items':'stretch', 'flex-shrink':'0'};
        Object.entries(geometry).forEach(([property, value]) => card.style.setProperty(property, value, 'important'));
    }
    async function ready(page) {
        await Promise.all([...page.querySelectorAll('img')].map(async image => {
            let timer;
            try {
                await Promise.race([image.decode ? image.decode() : Promise.resolve(), new Promise((_,reject) => {timer=setTimeout(()=>reject(new Error('The report image did not finish loading. Update the preview and retry.')),15000);})]);
                if (!image.complete || !image.naturalWidth) throw new Error('The report image could not be loaded. Update the preview and retry.');
            } finally { clearTimeout(timer); }
        }));
        if (document.fonts?.ready) await document.fonts.ready;
    }
    const px = value => parseFloat(value) || 0;
    const styles = (node, values) => Object.entries(values).forEach(([name, value]) => node.style.setProperty(name, String(value), 'important'));
    function availableHeight(node, card) {
        const frame = getComputedStyle(card);
        let bottom = rect(card).bottom - px(frame.paddingBottom) - px(frame.borderBottomWidth);
        // Reserve every trailing caption/footer and each intervening wrapper's
        // real padding, border, margin and gap. No guessed "minus 90px" budget.
        for (let child = node; child && child !== card; child = child.parentElement) {
            const parent = child.parentElement, css = getComputedStyle(parent);
            if (css.display === 'contents') continue;
            const siblings = [...parent.children].filter(visible), index = siblings.indexOf(child);
            const vertical = !css.display.includes('grid') && !(css.display.includes('flex') && css.flexDirection.startsWith('row'));
            if (vertical && index >= 0) {
                const after = siblings.slice(index + 1);
                bottom -= after.reduce((sum, sibling) => {
                    const spacing = getComputedStyle(sibling);
                    return sum + rect(sibling).height + px(spacing.marginTop) + px(spacing.marginBottom);
                }, 0) + after.length * px(css.rowGap);
            }
            bottom -= px(getComputedStyle(child).marginBottom);
            if (parent !== card) bottom -= px(css.paddingBottom) + px(css.borderBottomWidth);
        }
        return Math.max(1, Math.floor(bottom - rect(node).top - 2));
    }
    function sideGauge(group) {
        const years = group.querySelector('.cov-cat-years');
        const left = [...group.children].filter(child => child !== years && visible(child));
        const rows = left.map(child => child.matches('img,svg,.ar-gauge-drawing') ? 'minmax(0,1fr)' : 'auto');
        styles(group, {'min-height':'0', display:'grid', 'grid-template-columns':'300px minmax(0,1fr)', 'grid-template-rows':rows.join(' '),
            'column-gap':'18px', 'row-gap':'4px', padding:'4px 0', 'align-items':'center', 'justify-items':'stretch'});
        left.forEach((child, index) => styles(child, {'grid-column':'1', 'grid-row':String(index + 1), margin:'0', 'text-align':'center'}));
        styles(years, {'grid-column':'2', 'grid-row':'1 / span ' + Math.max(1, left.length), 'align-self':'center', width:'100%', margin:'0'});
        const drawing = left.find(child => child.matches('img,svg,.ar-gauge-drawing'));
        if (!drawing) return;
        const image = drawing.matches('.ar-gauge-drawing') ? drawing.querySelector('img') : drawing;
        const view = image instanceof SVGElement ? image.viewBox?.baseVal : null;
        const ratio = view?.width && view.height ? view.width / view.height
            : image?.naturalWidth && image.naturalHeight ? image.naturalWidth / image.naturalHeight : 200 / 110;
        const css = getComputedStyle(group);
        const others = left.filter(child => child !== drawing).reduce((sum, child) => sum + rect(child).height, 0);
        const room = Math.max(1, group.clientHeight - px(css.paddingTop) - px(css.paddingBottom) - others - (left.length - 1) * 4);
        const width = Math.floor(Math.min(300, room * ratio));
        styles(drawing, {width:width + 'px', height:width / ratio + 'px', 'min-height':'0', 'max-width':'100%', margin:'0 auto', 'justify-self':'center', flex:'0 0 auto'});
        if (image !== drawing) styles(image, {width:'100%', height:'100%', 'max-width':'none'});
    }
    // One text size and one column count for EVERY card on the slide: the largest size (then the fewest rows) at which every period cell stays
    // on one line inside its column and every card keeps its content inside its own box.
    function sideCells(groups) {
        const bands = groups.flatMap(group => [...group.querySelectorAll('.cov-cat-cells')]);
        const texts = groups.flatMap(group => [...group.querySelectorAll('.cov-cat-period,.cov-cat-value,.cov-cat-pct')]);
        const count = Math.max(0, ...bands.map(band => band.children.length));
        const most = Math.max(Number(bands[0]?.dataset.arCols) || 6, 1);
        // A text is as wide as its own line, so it is compared with the width of its cell (the grid track), not with itself.
        const wide = node => { const range = document.createRange(); range.selectNodeContents(node); return range.getBoundingClientRect().width; };
        const fits = size => texts.every(node => wide(node) <= (node.closest('.cov-cat-cell') || node).clientWidth - 2 && rect(node).height < size * 1.25 * 1.4)
            && groups.every(group => group.scrollHeight <= group.clientHeight + 1 && group.querySelector('.cov-cat-years').scrollHeight <= group.clientHeight + 1);
        // Even rows only: 12 periods = 6 x 2, 4 x 3 or 3 x 4, never 5 + 5 + 2.
        const choices = [6, 5, 4, 3].filter(cols => cols <= most && Math.ceil(count / cols) * cols - count < cols / 2);
        search: for (const size of [28, 26, 24, 22]) {
            texts.forEach(node => styles(node, {'font-size':size + 'px', 'line-height':'1.25'}));
            for (const cols of choices) {
                bands.forEach(band => { if (band.children.length > cols) styles(band, {display:'grid', 'grid-template-columns':'repeat(' + cols + ',minmax(0,1fr))', 'row-gap':'6px', 'column-gap':'8px'}); });
                if (fits(size)) break search;
            }
        }
    }
    function fitGauges(card) {
        for (const grid of card.querySelectorAll('.cov-gauges,.ar-gauges')) {
            if (!visible(grid)) continue;
            const groups = [...grid.children].filter(visible);
            if (!groups.length) continue;
            // Dashboard min-content/flex:none rules must not add another height
            // budget around the report grid. Keep row/column layouts intact.
            for (let parent = grid.parentElement; parent && parent !== card; parent = parent.parentElement) {
                styles(parent, {'min-height':'0', 'max-height':'none'});
                const css = getComputedStyle(parent);
                if (css.display === 'block' || (css.display.includes('flex') && css.flexDirection === 'column')) {
                    styles(parent, {display:'flex', 'flex-direction':'column', flex:'1 1 0'});
                }
            }
            // V2.672: period cells that do not fit one row wrap into rows of data-ar-cols (12 months = 2 rows of 6), instead of a second slide.
            grid.querySelectorAll('.cov-cat-cells').forEach(band => {
                const cols = Number(band.dataset.arCols) || 0;
                band.classList.remove('is-dense');
                if (cols && band.children.length > cols) styles(band, {display:'grid', 'grid-template-columns':'repeat(' + cols + ',minmax(0,1fr))', 'row-gap':'6px', 'column-gap':'8px'});
            });
            const columns = Math.min(groups.length, groups.length <= 4 ? 2 : 3);
            styles(grid, {display:'grid', width:'100%', height:'auto', 'min-height':'0', 'max-height':'none',
                flex:'0 0 auto', gap:'16px', 'grid-template-columns':'repeat(' + columns + ',minmax(0,1fr))',
                'grid-template-rows':'repeat(' + Math.ceil(groups.length / columns) + ',minmax(0,1fr))',
                'align-content':'stretch'});
            styles(grid, {height:availableHeight(grid, card) + 'px'});
            // V2.672: a card whose period cells wrap (12 months) puts the gauge in a left column and the cells on the right, so the gauge keeps
            // a readable size: the stacked layout has no height left for it once the cells take two rows.
            const side = columns === 2 && groups.every(group => group.querySelector('.cov-cat-years'))
                && groups.some(group => [...group.querySelectorAll('.cov-cat-cells')].some(band => Number(band.dataset.arCols) && band.children.length > Number(band.dataset.arCols)));
            if (side) { groups.forEach(sideGauge); sideCells(groups); continue; }
            for (const group of groups) {
                styles(group, {'min-height':'0', display:'flex', 'flex-direction':'column', 'justify-content':'space-between',
                    'align-items':'stretch', padding:'4px 0', gap:'4px'});
                const drawings = [...group.children].filter(child => child.matches('img,svg,.ar-gauge-drawing'));
                if (!drawings.length) continue;
                const css = getComputedStyle(group);
                const fixed = [...group.children].filter(child => !drawings.includes(child) && visible(child)).reduce((sum, child) => {
                    const spacing = getComputedStyle(child);
                    return sum + rect(child).height + px(spacing.marginTop) + px(spacing.marginBottom);
                }, 0);
                const room = Math.max(1, (group.clientHeight - px(css.paddingTop) - px(css.paddingBottom)
                    - fixed - (group.children.length - 1) * px(css.rowGap)) / drawings.length);
                for (const drawing of drawings) {
                    const image = drawing.matches('.ar-gauge-drawing') ? drawing.querySelector('img') : drawing;
                    if (!image) continue;
                    const view = image instanceof SVGElement ? image.viewBox?.baseVal : null;
                    const box = rect(image);
                    const ratio = view?.width && view.height ? view.width / view.height
                        : image.naturalWidth && image.naturalHeight ? image.naturalWidth / image.naturalHeight : box.width / box.height;
                    if (!Number.isFinite(ratio) || ratio <= 0) continue;
                    const width = Math.floor(Math.min(groups.length > 2 ? 420 : 680, group.clientWidth * .82, room * ratio));
                    styles(drawing, {width:Math.max(1, width) + 'px', height:Math.max(1, width) / ratio + 'px',
                        'min-height':'0', 'max-width':'100%', margin:'0 auto', flex:'0 0 auto'});
                    if (image !== drawing) styles(image, {width:'100%', height:'100%', 'max-width':'none'});
                }
            }
        }
    }
    // Partition only the report copy. Preserve every selected year/period and
    // category across pages instead of inheriting the dashboard's dense hiding.
    function collapseLegend(card, onlyLabel) {
        const legend = card.querySelector('.cov-legend');
        if (!legend) return;
        const seen = new Set();
        [...legend.querySelectorAll('.cov-year-chip')].forEach(chip => {
            const year = chip.textContent.split(' · ')[0].trim();
            if ((onlyLabel && year !== onlyLabel) || seen.has(year)) { chip.remove(); return; }
            seen.add(year);
            const text = [...chip.childNodes].reverse().find(node => node.nodeType === 3);
            if (text) text.nodeValue = year;
        });
    }
    function splitYears(item) {
        if (item.kind === 'kpi') return [item];
        const box = document.createElement('div');
        box.innerHTML = item.html;
        const card = box.firstElementChild;
        const table = card && card.querySelector('.cov-pivot-table');
        const first = table && table.querySelector('thead tr:first-child');
        if (!table || !first) return [item];
        const years = [...first.querySelectorAll('th.cov-pv-year')];
        if (years.length < 2) { collapseLegend(card, ''); return [{...item, html: card.outerHTML}]; }
        const blocks = years.map(th => ({label: th.textContent.trim(), len: Number(th.getAttribute('colspan')) || 1, gap: Boolean(th.nextElementSibling && th.nextElementSibling.classList.contains('cov-pv-gap'))}));
        const width = blocks.reduce((sum, block) => sum + block.len + (block.gap ? 1 : 0), 0);
        const rows = [...table.querySelectorAll('tbody tr, tfoot tr')];
        // Anything unexpected in the table: leave it whole (the overflow guard then widens / scales it).
        if (!rows.length || rows.some(row => row.children.length !== 2 + width)) return [item];
        return blocks.map((block, index) => {
            const part = card.cloneNode(true);
            const copy = part.querySelector('.cov-pivot-table');
            const head = [...copy.querySelectorAll('thead tr')];
            [...head[0].children].forEach(cell => { if (cell.classList.contains('cov-pv-gap') || (cell.classList.contains('cov-pv-year') && cell.textContent.trim() !== block.label)) cell.remove(); });
            const before = blocks.slice(0, index).reduce((sum, other) => sum + other.len, 0);
            if (head[1]) [...head[1].children].forEach((cell, position) => { if (position < before || position >= before + block.len) cell.remove(); });
            const start = blocks.slice(0, index).reduce((sum, other) => sum + other.len + (other.gap ? 1 : 0), 0);
            [...copy.querySelectorAll('tbody tr, tfoot tr')].forEach(row => {
                [...row.children].slice(2).forEach((cell, position) => { if (position < start || position >= start + block.len) cell.remove(); });
            });
            const title = part.querySelector('h2');
            if (title) title.textContent += ' · ' + block.label;
            collapseLegend(part, block.label);
            return {...item, html: part.outerHTML};
        });
    }
    function splitPeriodColumns(item) {
        const probe = document.createElement('div'); probe.innerHTML = item.html;
        const table = probe.querySelector('.cov-pivot-table');
        if (!table || !table.tHead) return [item];
        const rows = [...table.tHead.rows];
        const last = rows[rows.length - 1];
        const lead = rows.length > 1 ? 0 : 2;
        const columns = [...last.cells].slice(lead);
        const periods = columns.map((cell, index) => ({cell, index})).filter(entry => !entry.cell.classList.contains('cov-pv-total') && !/^Share$/i.test(entry.cell.textContent.trim()));
        if (periods.length <= 6) return [item];
        const count = Math.ceil(periods.length / 6);
        return Array.from({length: count}, (_, page) => {
            const copy = probe.firstElementChild.cloneNode(true);
            const table = copy.querySelector('.cov-pivot-table');
            const selected = new Set(periods.slice(page * 6, (page + 1) * 6).map(entry => entry.index));
            const keep = index => selected.has(index) || columns[index].classList.contains('cov-pv-total') || /^Share$/i.test(columns[index].textContent.trim());
            const headRows = [...table.tHead.rows];
            [...headRows[headRows.length - 1].cells].slice(lead).forEach((cell, index) => { if (!keep(index)) cell.remove(); });
            if (headRows.length > 1) headRows[0].querySelectorAll('.cov-pv-year').forEach(year => { year.colSpan = columns.filter((_, index) => keep(index)).length; });
            table.querySelectorAll('tbody tr,tfoot tr').forEach(row => {
                [...row.cells].slice(2).forEach((cell, index) => { if (!keep(index)) cell.remove(); });
            });
            const title = copy.querySelector('h2');
            if (title) title.textContent += ' · periods ' + (page * 6 + 1) + '–' + Math.min((page + 1) * 6, periods.length) + ' · ' + (page + 1) + ' of ' + count;
            return {...item, html: copy.outerHTML};
        });
    }
    // V2.672: the single place that writes "x of y". It is its own span, so every slide shows it at the title's size, on the title's line.
    function setCount(card, index, total) {
        const title = card.querySelector('h1,h2,.ar-slide-title');
        if (!title) return;
        title.querySelectorAll('.ar-title-count').forEach(node => node.remove());
        title.textContent = title.textContent.replace(/\s*·\s*\d+ of \d+/g, '');
        if (total < 2) return;
        const count = document.createElement('span');
        count.className = 'ar-title-count';
        count.textContent = ' · ' + (index + 1) + ' of ' + total;
        title.append(count);
    }
    function numberParts(parts) {
        return parts.map((html, index) => {
            if (parts.length < 2) return html;
            const holder = document.createElement('div'); holder.innerHTML = html;
            setCount(holder.firstElementChild, index, parts.length);
            return holder.firstElementChild.outerHTML;
        });
    }
    function partitionVisual(html) {
        const tables = splitYears({html}).flatMap(splitPeriodColumns);
        if (tables.length > 1) return numberParts(tables.flatMap(part => partitionVisual(part.html)));
        const holder = document.createElement('div'); holder.innerHTML = tables[0].html;
        const root = holder.firstElementChild;
        if (!root) return [html];
        const bands = [...root.querySelectorAll('.cov-cat-cells')];
        const periods = Math.max(0, ...bands.map(band => band.children.length));
        const longest = Math.max(0, ...bands.flatMap(band => [...band.querySelectorAll('.cov-cat-value,.cov-cat-pct')])
            .map(label => label.textContent.trim().length));
        // Two gauge columns leave about 790px per period band after the year
        // label. Full numbers (Peso OFF) need wider cells than compact amounts.
        const columnLimit = Math.max(1, Math.min(6, Math.floor(790 / Math.max(110, longest * 14))));
        // V2.672: one year per card -> all periods (up to 12) stay on ONE slide; the cells wrap into rows of columnLimit inside the card.
        // Several year bands in one card (no per-year redraw available) keep the old page-by-page split.
        const multiYear = [...root.querySelectorAll('.cov-category-card,.cov-gauge-group')].some(group => group.querySelectorAll('.cov-cat-year').length > 1);
        const periodLimit = multiYear ? columnLimit : Math.max(columnLimit, 12);
        if (!multiYear) bands.forEach(band => { band.dataset.arCols = String(columnLimit); });
        let pieces = [root];
        if (periods > periodLimit) pieces = Array.from({length:Math.ceil(periods / periodLimit)}, (_, page) => {
            const copy = root.cloneNode(true);
            copy.querySelectorAll('.cov-cat-cells').forEach(band => {
                const cells = [...band.children];
                cells.forEach((cell, index) => { if (index < page * periodLimit || index >= (page + 1) * periodLimit) cell.remove(); });
                band.classList.remove('is-dense');
                if (!band.children.length) band.closest('.cov-cat-year')?.remove();
            });
            const title = copy.querySelector('h2');
            if (title) title.textContent += ' · Periods ' + (page * periodLimit + 1) + '–' + Math.min((page + 1) * periodLimit, periods);
            return copy;
        });
        pieces = pieces.flatMap(piece => {
            const blocks = piece.querySelectorAll('.aov-years-stack > .aov-year-block');
            if (blocks.length < 2) return [piece];
            return [...blocks].map((_, selected) => {
                const copy = piece.cloneNode(true);
                copy.querySelectorAll('.aov-years-stack > .aov-year-block').forEach((block, index) => { if (index !== selected) block.remove(); });
                return copy;
            });
        });
        const result = pieces.flatMap(piece => {
            const grid = piece.querySelector('.cov-gauges,.ar-gauges');
            if (!grid) return [piece.outerHTML];
            const groups = [...grid.children];
            const multi = groups.some(group => group.querySelectorAll('.cov-cat-year,.cov-gauge-year').length > 1
                || [...group.children].filter(child => child.matches('img,svg,.ar-gauge-drawing')).length > 1);
            const wrapped = bands.some(band => Number(band.dataset.arCols) && band.children.length > Number(band.dataset.arCols));
            const limit = multi ? 2 : wrapped ? 4 : Math.max(4, groups.length <= 6 ? groups.length : 4);
            const total = Math.ceil(groups.length / limit);
            if (total <= 1) return [piece.outerHTML];
            return Array.from({length:total}, (_, page) => {
                const copy = piece.cloneNode(true);
                [...copy.querySelector('.cov-gauges,.ar-gauges').children].forEach((group, index) => {
                    if (index < page * limit || index >= (page + 1) * limit) group.remove();
                });
                return copy.outerHTML;
            });
        });
        return numberParts(result);
    }
    // V2.695: shared fit-driven row planner; caller supplies the unchanged stage measurement.
    async function partitionMeasuredRows(html, fits, selector = 'table tbody tr') {
        const holder = document.createElement('div'); holder.innerHTML = html;
        const original = holder.firstElementChild, count = original?.querySelectorAll(selector).length || 0;
        if (!count) return [html];
        const parts = pages => Array.from({length: pages}, (_, index) => {
            const card = original.cloneNode(true), from = Math.floor(index * count / pages), to = Math.floor((index + 1) * count / pages);
            [...card.querySelectorAll(selector)].forEach((row, position) => { if (position < from || position >= to) row.remove(); });
            setCount(card, index, pages);
            const caption = card.querySelector('.report-card-settings');
            if (pages > 1 && caption) caption.textContent += ' · Rows ' + (from + 1) + '–' + to + ' of ' + count;
            return card.outerHTML;
        });
        const passes = async pieces => { for (const piece of pieces) if (!await fits(piece)) return false; return true; };
        if (await passes([html])) return [html];
        let low = 1, high = Math.min(2, count), accepted = null;
        while (high <= count) {
            const pieces = parts(high);
            if (await passes(pieces)) { accepted = pieces; break; }
            if (high === count) throw new Error('Employee details cannot fit at the report text size. Review the selected detail view before downloading.');
            low = high; high = Math.min(count, high * 2);
        }
        while (high - low > 1) {
            const middle = Math.floor((low + high) / 2), pieces = parts(middle);
            if (await passes(pieces)) { high = middle; accepted = pieces; } else low = middle;
        }
        return accepted;
    }
    function keepTableLabels(root) {
        root.querySelectorAll('button.cov-pv-sort').forEach(button => {
            const label = document.createElement('span');
            label.textContent = button.textContent.replace(/[▲▼]/g, '').trim();
            button.replaceWith(label);
        });
        root.querySelectorAll('.cov-pv-menu,.cov-pv-fun,.cov-pv-clear-all').forEach(control => control.remove());
    }
    // V2.674: an Adjustment chart plot (an image drawn small by the chart engine) is enlarged to the card width; the value rows under it are real text, so
    // their label column and right margin are enlarged by the same factor and every number sits under its own bar. Safe to repeat (originals are kept).
    function alignAovRows(card) {
        card.querySelectorAll('img[data-ar-vbw]').forEach(image => {
            const width = rect(image).width, drawn = Number(image.dataset.arVbw), mount = image.parentElement;
            if (!(width > 0) || !(drawn > 0) || !mount) return;
            const scale = width / drawn;
            mount.querySelectorAll('.aov-values-row').forEach(row => {
                if (!row.dataset.arLeft) row.dataset.arLeft = String(parseFloat(row.style.gridTemplateColumns) || 0);
                const left = Number(row.dataset.arLeft);
                if (left > 0) row.style.setProperty('grid-template-columns', row.style.gridTemplateColumns.replace(/^[\d.]+px/, (left * scale).toFixed(1) + 'px'), 'important');
            });
            mount.querySelectorAll('.aov-values').forEach(wrap => {
                if (!wrap.dataset.arRight) wrap.dataset.arRight = String(parseFloat(wrap.style.paddingRight) || 0);
                wrap.style.setProperty('padding-right', (Number(wrap.dataset.arRight) * scale).toFixed(1) + 'px', 'important');
                wrap.style.setProperty('width', '100%', 'important');
            });
        });
    }
    // V2.674: the Adjustment Management Summary is four small boxes (label, value, note) that would sit in a strip at the top of the slide. They are
    // given the whole card (2 x 2) and their text grows with the measured cell, the same way as the KPI tiles.
    function fitSummaryBoxes(card) {
        const grid = card.querySelector('.management-grid');
        if (!grid) return;
        const boxes = [...grid.querySelectorAll('.summary-box')].filter(visible);
        if (!boxes.length) return;
        const columns = boxes.length > 2 ? 2 : boxes.length;
        styles(grid, {display:'grid', 'box-sizing':'border-box', flex:'1 1 0', 'min-height':'0', 'grid-template-columns':'repeat(' + columns + ',minmax(0,1fr))',
            'grid-template-rows':'repeat(' + Math.ceil(boxes.length / columns) + ',minmax(0,1fr))', 'grid-auto-rows':'minmax(0,1fr)', gap:'20px', 'align-content':'stretch'});
        styles(card, {display:'flex', 'flex-direction':'column'});
        boxes.forEach(box => styles(box, {display:'flex', 'flex-direction':'column', 'justify-content':'center', 'box-sizing':'border-box', 'min-height':'0', height:'auto', padding:'24px 32px', overflow:'visible'}));
        const cell = boxes.reduce((least, box) => Math.min(least, rect(box).height), Infinity);
        let size = Math.max(32, Math.min(96, Math.floor(cell * .22)));
        const apply = value => boxes.forEach(box => {
            box.querySelectorAll(':scope > b').forEach(node => {
                styles(node, {'font-size':value + 'px', 'line-height':'1.15', margin:Math.round(value * .12) + 'px 0'});
                node.querySelectorAll('*').forEach(inner => styles(inner, {'font-size':'inherit', 'line-height':'inherit'}));
            });
            box.querySelectorAll(':scope > span').forEach(node => styles(node, {'font-size':Math.max(24, Math.round(value * .42)) + 'px', 'line-height':'1.2'}));
            box.querySelectorAll(':scope > small').forEach(node => styles(node, {'font-size':Math.max(22, Math.round(value * .34)) + 'px', 'line-height':'1.25'}));
        });
        apply(size);
        while (size > 32 && boxes.some(box => box.scrollWidth > box.clientWidth + 1 || box.scrollHeight > box.clientHeight + 1 || [...box.querySelectorAll('b')].some(node => node.scrollWidth > node.clientWidth + 1))) apply(size -= 2);
    }
    // V2.674: Adjustment rows (Company Summary, Horizontal Bar list) share the spare height of the slide a little each, so a short page is not a strip
    // at the top; continuation pages ("2 of 3") keep the row height of the first, as the table rows do.
    function stretchAdjRows(page, card, probe) {
        const rows = [...card.querySelectorAll('.company-summary-row,.aov-row')].filter(visible);
        if (!rows.length) return;
        rows.forEach(row => { row.style.removeProperty('min-height'); });
        const last = rows[rows.length - 1];
        const spare = Math.max(0, availableHeight(last, card) - rect(last).height);
        const memoKey = 'rows:' + (card.querySelector('h2')?.textContent || '').replace(/s*·s*(d+ of d+|periods .*|d{4})s*$/, '').trim();
        const deck = page.parentElement || page;
        if (!stretchMemo.has(deck)) stretchMemo.set(deck, new Map());
        const memo = stretchMemo.get(deck);
        const own = Math.min(110, spare / rows.length);
        const addition = memo.has(memoKey) ? Math.min(own, memo.get(memoKey)) : own;
        if (!memo.has(memoKey) && !probe) memo.set(memoKey, own);
        if (addition < 1) return;
        const heights = rows.map(row => rect(row).height);
        rows.forEach((row, index) => styles(row, {'min-height':(heights[index] + addition) + 'px', 'align-items':'center'}));
    }
    // V2.676: a slide that holds only the value rows of a chart ("rows apart"): the rows share the height of the slide a little each (at most +34px a row), so
    // the slide is a readable table and not a block at the top; every such slide of a card has the same row count, so they get the same row height.
    function stretchValueRows(card) {
        const rows = [...card.querySelectorAll('.aov-values-row')].filter(visible);
        if (!rows.length) return;
        rows.forEach(row => row.style.removeProperty('min-height'));
        // The label column holds the longest row name on one line ("Q1 RECORDS 2025"): it is measured here, because the 20px text is wider than the column the small drawing had.
        // V2.681: the width pattern was /^[d.]+px/ (no backslash), so it never matched and the column stayed narrow; now /^[\d.]+px/ here and on the rows-apart copy.
        const labels = [...card.querySelectorAll('.aov-values-label')];
        labels.forEach(node => styles(node, {'white-space':'nowrap', overflow:'visible'}));
        const need = Math.ceil(Math.max(0, ...labels.map(node => node.scrollWidth)) + 28);
        rows.forEach(row => { const first = parseFloat(row.style.gridTemplateColumns) || 0; if (need > first) row.style.setProperty('grid-template-columns', row.style.gridTemplateColumns.replace(/^[\d.]+px/, need + 'px'), 'important'); });
        const last = rows[rows.length - 1];
        // The loosest row style that fits the slide (levels 0 to 2, the same styles the chart slides use, never under the 20px floor).
        let level = 0;
        for (; level < AOV_ROWS.length; level++) {
            card.setAttribute('data-ar-rows', String(level));
            compactAovRows(card);
            if (availableHeight(last, card) - rect(last).height >= 0) break;
        }
        level = Math.min(level, AOV_ROWS.length - 1);
        card.setAttribute('data-ar-rows', String(level));
        compactAovRows(card);
        const spare = Math.max(0, availableHeight(last, card) - rect(last).height);
        const addition = Math.min(34, Math.floor((spare - 12) / rows.length));
        if (addition < 1) return;
        const heights = rows.map(row => rect(row).height);
        rows.forEach((row, index) => styles(row, {'min-height':(heights[index] + addition) + 'px', 'align-items':'center'}));
        console.info('[ORDESK report] value rows slide: ' + rows.length + ' rows, style ' + level + ', +' + addition + 'px each, spare ' + Math.round(spare) + 'px');
    }
    // V2.676: a slide with an Adjustment chart gives the chart every pixel the page frame can spare: the card padding is 22px (not 34) top and bottom and the legend sits 12px
    // under the subtitle (it sat 39px under it). The chart planner counts on the same numbers (ADJ_TOP, ADJ_BOTTOM).
    function tightenChartHead(card) {
        if (!card.hasAttribute('data-ar-adj') || !card.querySelector('img.ar-plot-image')) return;
        styles(card, {'padding-top':'22px', 'padding-bottom':'22px'});
        const sub = card.querySelector('.panel-head .sub'), legend = card.querySelector('[data-aov-legend]');
        if (!sub || !legend || !visible(sub) || !visible(legend)) return;
        const gap = rect(legend).top - rect(sub).bottom;
        if (gap > 12) styles(legend, {'margin-top':(px(getComputedStyle(legend).marginTop) - (gap - 12)) + 'px'});
    }
    function fitKpi(card) {
        const panel = card.matches('.approved-kpi-panel,.ar-section-kpi,.adjustment-kpi-panel') ? card
            : card.querySelector('.approved-kpi-panel,.adjustment-kpi-panel');
        if (!panel) return;
        const grids = [...panel.children].filter(child => child.matches('.approved-kpi-grid,.ar-kpi-cards,.adjustment-kpi-grid'));
        if (!grids.length) return;
        styles(panel, {display:'grid', 'min-height':'0', 'align-content':'stretch', gap:'12px', flex:'1 1 0',
            'grid-template-rows':[...panel.children].map(child => grids.includes(child) && !child.classList.contains('adjustment-records-grid') ? 'minmax(0,1fr)' : 'auto').join(' ')});
        // Audit Calendar KPI-only slide: tiles keep a sensible height and the row sits in the middle, instead of five full-height columns.
        const acalKpi = panel.matches('.adjustment-kpi-panel') && card.closest('[data-report-module="audit_calendar"],[data-report-module="mis_calendar"],[data-report-module="admin_calendar"]');
        grids.forEach(grid => {
            const count = grid.children.length;
            // V2.707: Audit Directory KPI cards are the Charges cards, so they use the Charges 3 x 2 grid.
            // Balanced columns for the 5-wide KPI grid: 6 cards = 3 x 2, never 5 + 1.
            const wanted = grid.matches('.adjustment-records-grid') ? 1
                : panel.matches('.adjustment-kpi-panel') ? Math.ceil(count / Math.max(1, Math.ceil(count / 5)))
                : 3;
            const columns = Math.max(1, Math.min(count, wanted));
            styles(grid, {display:'grid', 'box-sizing':'border-box', 'min-height':'0', 'align-self':'stretch',
                'grid-template-columns':'repeat(' + columns + ',minmax(0,1fr))',
                'grid-template-rows':'repeat(' + Math.max(1, Math.ceil(count / columns)) + ',minmax(0,1fr))',
                'grid-auto-rows':'minmax(0,1fr)', gap:'16px', overflow:'visible'});
            if (acalKpi) styles(grid, {'align-self':'center', 'grid-template-rows':'none', 'grid-auto-rows':'minmax(340px,auto)'});
        });
        panel.querySelectorAll('.ordesk-kpi-card,.ar-kpi-card').forEach(tile => {
            tile.style.setProperty('box-sizing', 'border-box', 'important');
            tile.style.setProperty('min-height', '0', 'important');
            tile.style.setProperty('height', 'auto', 'important');
            tile.style.setProperty('align-self', 'stretch', 'important');
            tile.style.setProperty('justify-content', 'center', 'important');
            tile.style.setProperty('padding', '24px 28px', 'important');
            tile.style.setProperty('overflow', 'visible', 'important');
        });
        panel.querySelectorAll('.ar-kpi-year').forEach(year=>{
            // Year captions and large amount glyphs need separate line boxes.
            styles(year,{display:'flex','flex-direction':'column',gap:'6px'});
            [...year.children].forEach(child=>styles(child,{'line-height':'1.3',margin:'0'}));
        });
        // Charges KPI panels, and the Adjustment REPORT's KPI panel (data-ar-adj; the Audit Calendar's look-alike panel keeps its own layout).
        if (panel.matches('.approved-kpi-panel') || panel.hasAttribute('data-ar-adj')) scaleKpiTiles(panel);
    }
    // V2.672: the tiles already fill the stage, but their text kept the dashboard's 18px value / 9px label size. The size now follows the measured
    // cell: the value takes the largest size that still stays on one line in every tile, and the icon, label and records line follow it.
    function scaleKpiTiles(panel) {
        const tiles = [...panel.querySelectorAll('.ordesk-kpi-card')].filter(visible);
        if (!tiles.length) return;
        // V2.674: the Adjustment panel has a one-tile Total Records bar above its two rows of five; the bar is sized on its own (a slim row, text
        // never above the tiles' size) so it cannot pull the big tiles down. Charges has one grid, so its path is the same single call as before.
        const bar = tiles.filter(tile => tile.parentElement.matches('.adjustment-records-grid'));
        const main = tiles.filter(tile => !bar.includes(tile));
        const size = scaleTileSet(panel, main, 84);
        if (bar.length) scaleTileSet(panel, bar, Math.min(size, 44), true);
        panel.querySelectorAll('.cov-kpi-heading').forEach(node => styles(node, {'font-size':'30px', 'line-height':'1.25', 'font-weight':'700', color:'#173a75'}));
    }
    function scaleTileSet(panel, tiles, ceiling, slim) {
        if (!tiles.length) return 0;
        const cell = tiles.reduce((least, tile) => Math.min(least, rect(tile).height), Infinity);
        const values = tiles.map(tile => tile.querySelector('strong')).filter(Boolean);
        if (!values.length || !Number.isFinite(cell)) return 0;
        let size = slim ? ceiling : Math.max(32, Math.min(ceiling, Math.floor(cell * .17)));
        const apply = value => {
            values.forEach(node => {
                styles(node, {'font-size':value + 'px', 'line-height':'1.15', 'margin-top':Math.round(value * .12) + 'px'});
                // V2.674: the Adjustment value sits in an inner <span> that has its own dashboard size; it follows the value's size here.
                node.querySelectorAll('*').forEach(inner => styles(inner, {'font-size':'inherit', 'line-height':'inherit'}));
            });
            tiles.forEach(tile => {
                const icon = tile.querySelector('.kpi-icon');
                if (icon) {
                    styles(icon, {width:Math.round(value * .95) + 'px', height:Math.round(value * .95) + 'px', padding:Math.round(value * .2) + 'px', 'border-radius':Math.round(value * .26) + 'px'});
                    // The glyph was turned into a fixed-size image of the dashboard's 20px icon; it follows the box now.
                    icon.querySelectorAll('img,svg').forEach(glyph => styles(glyph, {width:'100%', height:'100%', 'max-width':'none'}));
                }
                tile.querySelectorAll(':scope > div > span').forEach(node => styles(node, {'font-size':Math.max(24, Math.round(value * .42)) + 'px', 'line-height':'1.2'}));
                tile.querySelectorAll(':scope small, :scope > div > small').forEach(node => styles(node, {'font-size':Math.max(22, Math.round(value * .36)) + 'px', 'line-height':'1.2', 'margin-top':Math.round(value * .1) + 'px'}));
                styles(tile, {gap:Math.round(value * .3) + 'px'});
            });
        };
        apply(size);
        while (size > 32 && values.some(node => node.scrollWidth > node.clientWidth + 1)) apply(size -= 2);
        // The content must also stay inside its cell: shrink until no tile is taller than its cell.
        while (size > 32 && !slim && tiles.some(tile => tile.scrollHeight > tile.clientHeight + 1)) apply(size -= 2);
        return size;
    }
    function audit(page, content, card, number, probe) {
        const stage = rect(page), bounds = contentBounds(card);
        const title = card.querySelector('h1,h2,.ar-slide-title');
        const titleBox = title && visible(title) ? rect(title) : null;
        const width = bounds ? Math.round((bounds.right - bounds.left) / WIDTH * 100) : 0;
        const visualHeight = bounds ? Math.round((bounds.bottom - bounds.top) / HEIGHT * 100) : 0;
        const height = bounds ? Math.round((bounds.bottom - Math.min(bounds.top, titleBox?.top ?? bounds.top)) / HEIGHT * 100) : 0;
        const nodes = textNodes(card);
        let minimum = Infinity, overlaps = 0, overflow = 0;
        const offenders = [], culprits = [];
        const boxes = [];
        for (const node of nodes) {
            const element = node.parentElement, size = parseFloat(getComputedStyle(element).fontSize);
            const floor = fontFloor(node);
            minimum = Math.min(minimum, size);
            if (size + 0.1 < floor) throw dense('Text below ' + floor + 'px: ' + node.textContent.trim().slice(0, 50));
            const range = document.createRange(); range.selectNodeContents(node);
            for (const box of range.getClientRects()) if (box.width && box.height) boxes.push({box, element});
            if (element.scrollWidth > element.clientWidth + 2 && getComputedStyle(element).overflowX !== 'visible') { overflow++; culprits.push(element); if (offenders.length < 4) offenders.push(element.className || element.tagName); }
        }
        for (const image of card.querySelectorAll('img[data-ar-svg-font]')) {
            const effective = Number(image.dataset.arSvgFont) * rect(image).width / Number(image.dataset.arSvgWidth);
            if (Number.isFinite(effective)) minimum = Math.min(minimum, effective);
            if (Number.isFinite(effective) && effective < 20) throw dense('Chart labels below 20px');
        }
        for (let index = 0; index < boxes.length; index++) for (let other = index + 1; other < boxes.length; other++) {
            const a = boxes[index], b = boxes[other];
            if (a.element === b.element || a.element.contains(b.element) || b.element.contains(a.element)) continue;
            // V2.676: the number and its percent in one Adjustment value cell are two stacked lines; their text BOXES may overlap by a few pixels (line height 25 vs a 28px box) while the ink does not.
            const cellOfA = a.element.closest('.aov-values-cell');
            if (cellOfA && cellOfA === b.element.closest('.aov-values-cell') && Math.min(a.box.bottom, b.box.bottom) - Math.max(a.box.top, b.box.top) <= 9) continue;
            if (Math.min(a.box.right, b.box.right) - Math.max(a.box.left, b.box.left) > 2 && Math.min(a.box.bottom, b.box.bottom) - Math.max(a.box.top, b.box.top) > 2) { overlaps++; culprits.push(a.element, b.element); if (offenders.length < 4) offenders.push(a.element.textContent.trim().slice(0, 20) + ' <> ' + b.element.textContent.trim().slice(0, 20)); }
        }
        // V2.672: a chart is an image, so its text is not in the DOM and the text-vs-text check above cannot see it. The visible part of every
        // chart image (its ink box) must not run into any real text of the slide (notes, captions, titles, legends).
        for (const image of card.querySelectorAll('img[data-ar-ink]')) {
            if (!visible(image) || image.closest('[hidden]')) continue;
            const ink = inkRect(image);
            for (const entry of boxes) {
                if (image.contains(entry.element) || entry.element.contains(image)) continue;
                if (Math.min(ink.right, entry.box.right) - Math.max(ink.left, entry.box.left) > 2 && Math.min(ink.bottom, entry.box.bottom) - Math.max(ink.top, entry.box.top) > 2) {
                    overlaps++; culprits.push(entry.element);
                    if (offenders.length < 4) offenders.push('chart image <> ' + entry.element.textContent.trim().slice(0, 24) + ' (' + Math.round(Math.min(ink.bottom, entry.box.bottom) - Math.max(ink.top, entry.box.top)) + 'px)');
                }
            }
        }
        const edges = [card, ...card.querySelectorAll('*')].filter(node => visible(node) && !node.closest('[hidden]'));
        for (const node of edges) {
            const box = rect(node);
            if (box.left < stage.left + MARGIN - 2 || box.right > stage.left + MARGIN + WIDTH + 2 || box.top < stage.top + MARGIN - 2 || box.bottom > stage.top + MARGIN + HEIGHT + 2) { overflow++; culprits.push(node); if (offenders.length < 4) offenders.push((node.className || node.tagName) + ' ' + Math.round(box.right - stage.left) + ',' + Math.round(box.bottom - stage.top)); }
            if (node.scrollWidth > node.clientWidth + 2 && getComputedStyle(node).overflowX !== 'visible') { overflow++; culprits.push(node); if (offenders.length < 4) offenders.push(node.className || node.tagName); }
            if (node.scrollHeight > node.clientHeight + 2 && getComputedStyle(node).overflowY !== 'visible') { overflow++; culprits.push(node); if (offenders.length < 4) offenders.push(node.className || node.tagName); }
        }
        if (overflow || overlaps) { const error = dense('Gate failed: content fill ' + width + '% ' + height + '%, overlap ' + overlaps + ', overflow ' + overflow + ' [' + offenders.join('; ') + ']'); error.culprits = culprits; error.offenders = offenders; throw error; }
        const underfill = width < 90 || height < 85 || visualHeight < 55;
        page.dataset.arWidth = width + '%'; page.dataset.arHeight = height + '%'; page.dataset.arFill = Math.round(width * height / 100) + '%';
        page.dataset.arOverflow = 'none'; page.dataset.arUnderfill = underfill ? 'true' : 'false';
        page.dataset.arMinFont = Number.isFinite(minimum) ? Math.floor(minimum) : 20;
        if (!probe) console[underfill ? 'warn' : 'info']('[ORDESK report] slide ' + number + ': content fill ' + width + '% ' + height + '%, visual height ' + visualHeight + '%, minFont ' + page.dataset.arMinFont + 'px, overflow none' + (underfill ? ' (underfill)' : ''));
        return {width, height, visualHeight, minFont: Number(page.dataset.arMinFont), overflow: 'none', underfill};
    }
    function fit(page, content, card, number, probe) {
        page.classList.add('ar-stage-reflow');
        content.style.cssText = 'position:absolute;left:40px;top:40px;width:1840px;height:1000px;box-sizing:border-box;transform:none;overflow:visible;';
        layoutFrame(card, content);
        card.style.overflow = 'visible';
        // Directory's native SVG uses the same live model/choices, reflowed to this fixed stage.
        if (card.querySelector('[data-directory-status], [data-directory-tenure], [data-directory-position]')) window.ORDESKAuditDirectory?.fitReport(card);
        reflowText(card);
        tightenChartHead(card);
        card.querySelectorAll('.cov-chart,.aov-chart,.cov-plot-section,.ar-metric-columns,.ar-metric-column,.ar-company-columns,.ar-co-grid,.approved-kpi-grid,.ar-kpi-cards,.adjustment-kpi-grid,.report-visual-card').forEach(node => {
            node.style.maxWidth = 'none'; node.style.minWidth = '0'; node.style.width = '100%';
        });
        card.querySelectorAll('.report-visual-card').forEach(node => {
            node.style.minHeight = '0'; node.style.flex = '1 1 0'; node.style.display = 'flex'; node.style.flexDirection = 'column';
        });
        card.querySelectorAll('.approved-kpi-grid,.ar-kpi-cards,.adjustment-kpi-grid,.ar-co-grid').forEach(grid => {
            grid.style.flex = '1 1 auto'; grid.style.gridAutoRows = grid.classList.contains('is-compact') ? 'minmax(auto,1fr)' : 'minmax(0,1fr)';
            grid.style.alignContent = 'stretch';
        });
        card.querySelectorAll('.cov-values-scroll,.cov-company-list,[data-cov-rows],.cov-list-scroll,.full-breakdown-list,.table-wrap,.responsive-table,.aov-chart,.cov-plot-scroll').forEach(node => {
            node.style.maxHeight = 'none'; node.style.height = 'auto'; node.style.overflow = 'visible'; node.style.maxWidth = '100%';
        });
        // Stretch only a single table; expanding the first of several tables to
        // the full remaining page would push the later tables off the stage.
        const table = card.querySelectorAll('table').length === 1 ? card.querySelector('table') : null;
        if (table) {
            table.style.width = '100%'; table.style.maxWidth = '100%'; table.style.tableLayout = 'fixed';
            if (card.hasAttribute('data-ar-adj') && table.classList.contains('aov-table')) styleAovTable(table, card);
            const rows = [...table.querySelectorAll('tr')];
            if (rows.length) {
                // Natural row sizes include wrapped labels, rowSpan headers and
                // captions. Distribute spare space only; never force every row
                // to a guessed equal height that ignores those constraints.
                rows.forEach(row => { row.style.height = 'auto'; });
                const natural = rect(table).height;
                const spare = Math.max(0, availableHeight(table, card) - natural);
                // V2.670: continuations ("2 of 10" ...) keep the row height of the first, full page, so the last page is not stretched taller.
                const directoryTableOnly = !!card.querySelector('[data-directory-status]') && !card.querySelector('[data-status-chart] svg');
                const memoKey = (card.querySelector('h2')?.textContent || '').replace(/s*·s*(d+ of d+|periods .*|d{4})s*$/, '').trim() + (directoryTableOnly ? '|table-only' : '');
                const deck = page.parentElement || page;
                if (!stretchMemo.has(deck)) stretchMemo.set(deck, new Map());
                const memo = stretchMemo.get(deck);
                const own = Math.min(directoryTableOnly ? 240 : 80, spare / rows.length);
                const addition = memo.has(memoKey) ? Math.min(own, memo.get(memoKey)) : own;
                if (!memo.has(memoKey) && !probe) memo.set(memoKey, own);
                const heights = rows.map(row => rect(row).height);
                rows.forEach((row, index) => { row.style.height = (heights[index] + addition) + 'px'; });
            }
        }
        const images = [...card.querySelectorAll('.cov-plot-section > img,.cov-plot-section > svg,.aov-plot,.ar-plot-image')];
        if (images.length) {
            images.forEach(image => {
                image.style.setProperty('width', '100%', 'important');
                image.style.setProperty('max-width', 'none', 'important');
                image.style.setProperty('height', 'auto', 'important');
                // A chart image already has the exact shape of its box (width 100%, height from its own ratio): 'fill' draws it 1:1 and keeps the
                // exported page equal to the layout (html2canvas lays out 'contain' a little differently for these SVG images).
                if (image instanceof HTMLImageElement) image.style.objectFit = image.dataset.arInk ? 'fill' : 'contain';
            });
            // V2.679: native Charges charts keep their proportions within the actual
            // remaining space after the heading, legend and trailing captions reflow.
            for (const image of images.filter(node=>node.matches('.cov-plot-section > img'))) {
                const box=rect(image), room=availableHeight(image,card);
                if (box.height>room && box.height>0) {
                    styles(image,{width:Math.floor(box.width*room/box.height)+'px',height:'auto','margin-left':'auto','margin-right':'auto'});
                }
            }
            // Audit Calendar charts are inline SVG: shrink them together by the card's total overflow (position independent, so a 2nd plot is never squeezed to 0).
            const svgs = images.filter(node=>node.matches('.cov-plot-section > svg'));
            for (let pass = 0; svgs.length && pass < 2; pass++) {
                const over = Math.max(card.scrollHeight - card.clientHeight, content.scrollHeight - content.clientHeight, page.scrollHeight - page.clientHeight), total = svgs.reduce((sum, svg) => sum + rect(svg).height, 0);
                if (over <= 1 || total <= over + 120) break;
                const k = Math.max(.5, (total - over - 48) / total); // below 50% the chart is unreadable: the card stays dense and the measurer splits it
                // The narrower box goes on the parent: html2canvas ignores a resized inline SVG but follows the SVG's own 100% of its parent.
                svgs.forEach(svg => styles(svg.parentElement, {width:Math.floor(rect(svg.parentElement).width * k) + 'px', flex:'0 0 auto', 'align-self':'center', 'margin-left':'auto', 'margin-right':'auto'}));
            }
        }
        alignAovRows(card);
        // V2.674: the semi-donut takes the height the legend chips leave (its drawing is 200 x 118), between 480 and 1100px wide.
        card.querySelectorAll('img.ar-gauge-image').forEach(image => {
            styles(image, {width:'480px', 'max-width':'100%', height:'auto', margin:'0 auto', 'object-fit':'contain'});
            const legend = image.parentElement && image.parentElement.querySelector('.aov-gauge-legend');
            const room = availableHeight(image, card) - (legend ? rect(legend).height + 14 : 0) - 8;
            styles(image, {width:Math.max(480, Math.min(1100, Math.floor(room * 200 / 118))) + 'px'});
        });
        if (card.hasAttribute('data-ar-adj')) { card.querySelectorAll('.aov-rows').forEach(node => { node.style.maxHeight = 'none'; node.style.overflow = 'visible'; }); }
        fitKpi(card);
        if (card.hasAttribute('data-ar-adj')) { compactAovRows(card); fitSummaryBoxes(card); if (card.hasAttribute('data-ar-rowsonly')) stretchValueRows(card); }
        fitGauges(card);
        card.querySelectorAll('.ar-co-grid').forEach(grid => {
            styles(grid, {'min-height':'0', height:availableHeight(grid, card) + 'px', flex:'0 0 auto',
                'grid-auto-rows':grid.classList.contains('is-compact') ? 'minmax(auto,1fr)' : 'minmax(0,1fr)', 'align-content':'stretch'});
        });
        if (card.hasAttribute('data-ar-adj')) stretchAdjRows(page, card, probe);
        // V2.673: a long company name is cut to two lines so one card can never grow into the amount row below it.
        card.querySelectorAll('.ar-co-name').forEach(node => clampLines(node, 2));
        return audit(page, content, card, number, probe);
    }
    // V2.675: Adjustment value rows (the aligned numbers under a chart) are one text line of AOV_ROW.line px plus AOV_ROW.pad px of padding, so the
    // chart builder and fit() agree on their height to the pixel (the old estimate was 42px and the real rows were taller: 8 rows ran past the card).
    // V2.676: three row styles. Level 0 is the V2.675 look; levels 1 and 2 are used only when a chart needs the height (12 months of four bars x three
    // metrics = six rows), and never go under the 20px text floor: the number is 22 / 22 / 21px, the percent 20px, the lines and padding get tighter (the text box of Inter / Segoe UI is about 1.35 x the size, so two stacked lines of 25px overlap their BOXES by 3px, never their ink: the gate below ignores that for the two lines of one value cell).
    const AOV_ROWS = [{line: 29, pad: 8, strong: 22, small: 20}, {line: 27, pad: 5, strong: 21, small: 20}, {line: 25, pad: 3, strong: 21, small: 20}];
    const AOV_ROW = AOV_ROWS[0];
    const aovLevel = value => Math.max(0, Math.min(AOV_ROWS.length - 1, Number(value) || 0));
    const aovRowsHeight = (lines, level = 0) => lines.reduce((sum, count) => sum + count * AOV_ROWS[aovLevel(level)].line + AOV_ROWS[aovLevel(level)].pad + 1, 0);
    function compactAovRows(card) {
        const spec = AOV_ROWS[aovLevel(card.getAttribute('data-ar-rows'))];
        card.querySelectorAll('.aov-values-row').forEach(row => {
            styles(row, {'min-height':'0'});
            row.querySelectorAll('.aov-values-cell').forEach(cell => styles(cell, {padding:(spec.pad / 2) + 'px 4px', gap:'0', 'line-height':spec.line + 'px'}));
            row.querySelectorAll('.aov-values-cell strong,.aov-values-cell small,.aov-values-label').forEach(node => styles(node, {'line-height':spec.line + 'px'}));
            row.querySelectorAll('.aov-values-cell strong').forEach(node => styles(node, {'font-size':spec.strong + 'px'}));
            row.querySelectorAll('.aov-values-cell small').forEach(node => styles(node, {'font-size':spec.small + 'px'}));
        });
        // Total + % cells: the percent sits beside the number (one line per row) when every cell has the room, otherwise under it - the same choice for
        // the whole card, so the rows stay aligned. aovOneLineFits() makes the same call before the chart is planned.
        const both = [...card.querySelectorAll('.aov-values-cell')].filter(cell => cell.querySelector('small'));
        if (!both.length) return;
        both.forEach(cell => styles(cell, {'flex-direction':'row', 'justify-content':'center', 'align-items':'baseline', gap:'12px', 'white-space':'nowrap'}));
        if (both.some(cell => cell.scrollWidth > cell.clientWidth + 1)) both.forEach(cell => styles(cell, {'flex-direction':'column', 'justify-content':'center', 'align-items':'center', gap:'0', 'white-space':'normal'}));
    }
    // V2.675: can the number and its percent stand on one line in a value-row cell cellWidth px wide? (bold number, 20px percent, a 12px gap, 4px padding)
    function aovOneLineFits(texts, cellWidth, family, level = 0) {
        const context = document.createElement('canvas').getContext('2d');
        const width = (text, weight, size) => { context.font = weight + ' ' + size + 'px ' + family; return context.measureText(text).width; };
        const spec = AOV_ROWS[aovLevel(level)];
        return texts.every(([value, percent]) => width(value, 700, spec.strong) + 12 + width(percent, 650, spec.small) + 8 + 2 <= cellWidth);
    }
    // V2.675: an Adjustment table (Graph Options = Table). A column needs the width of its longest number (they never wrap), so a table with more
    // columns than the slide holds is cut into column pages (the name column repeats); the columns of a page share the width equally and keep clear
    // space between them. Every figure here is measured on the report copy at the slide's own text size.
    const AOV_CELL_PAD = 16;
    function measureAovTable(card) {
        const table = card.querySelector('table.aov-table');
        if (!table || !table.tHead || !table.tHead.rows.length) return null;
        // V2.687: measure the same uppercase glyphs html2canvas will paint; a CSS-only
        // text-transform can otherwise wrap a continuation heading differently during capture.
        table.tHead.querySelectorAll('th').forEach(cell => {
            if (getComputedStyle(cell).textTransform === 'uppercase') {
                cell.textContent = cell.textContent.toUpperCase();
                cell.style.setProperty('text-transform', 'none', 'important');
            }
        });
        const head = table.tHead.rows[table.tHead.rows.length - 1];
        styles(table, {'table-layout':'auto', width:'min-content', 'max-width':'none'});
        table.querySelectorAll('th,td').forEach(cell => styles(cell, {'box-sizing':'border-box', padding:'10px ' + AOV_CELL_PAD + 'px'}));
        table.querySelectorAll('tbody td,tfoot td').forEach(cell => styles(cell, {'white-space':'nowrap'}));
        const widths = [...head.cells].map(cell => Math.ceil(rect(cell).width));
        // The name column wraps (two lines at most), so what it needs is its width on one line, capped below.
        table.querySelectorAll('tbody td:first-child').forEach(cell => styles(cell, {'white-space':'nowrap'}));
        table.style.setProperty('width', 'max-content', 'important');
        const nameOne = Math.ceil(rect(head.cells[0]).width);
        table.querySelectorAll('tbody td:first-child').forEach(cell => cell.style.removeProperty('white-space'));
        const frame = getComputedStyle(card), inner = rect(card).width - px(frame.paddingLeft) - px(frame.paddingRight) - px(frame.borderLeftWidth) - px(frame.borderRightWidth);
        const blocks = [...head.cells].map((cell, index) => ({index, start: index > 0 && (cell.classList.contains('aov-gap') || index === 1)})).filter(entry => entry.start).map(entry => entry.index);
        return {widths, nameOne, avail: Math.floor(inner), blocks};
    }
    // Column pages for a table: [[1,2,3],[4,5,6]] (cell positions after the name column); null when everything fits one page. The columns of a page
    // share the width equally, so a page holds as many columns as fit at the width of its widest column.
    function planAovColumns(measure) {
        if (!measure || measure.widths.length < 3) return null;
        const count = measure.widths.length - 1, widths = measure.widths.slice(1);
        const nameW = Math.min(measure.nameOne, Math.max(240, Math.floor(measure.avail * 0.3)));
        const budget = measure.avail - nameW;
        const fits = (from, to) => (to - from + 1) * Math.max(...widths.slice(from - 1, to)) <= budget;
        if (fits(1, count)) return null;
        // Whole blocks (one metric / one period group, as the table marks them with a gap) stay together while they can.
        const starts = measure.blocks.filter(index => index >= 1);
        const units = starts.flatMap((start, i) => {
            const end = (starts[i + 1] || count + 1) - 1;
            return fits(start, end) || end === start ? [{from: start, size: end - start + 1}] : Array.from({length: end - start + 1}, (_, k) => ({from: start + k, size: 1}));
        });
        const n = units.length;
        const last = unit => unit.from + unit.size - 1;
        for (let pages = 1; pages <= n; pages++) {
            // Smallest possible widest page (in columns) for this number of pages, every page fitting its width (linear partition).
            const best = Array.from({length: pages + 1}, () => Array(n + 1).fill(Infinity)), cut = Array.from({length: pages + 1}, () => Array(n + 1).fill(0));
            best[0][0] = 0;
            for (let p = 1; p <= pages; p++) for (let i = 1; i <= n; i++) for (let j = p - 1; j < i; j++) {
                if (best[p - 1][j] === Infinity || !fits(units[j].from, last(units[i - 1]))) continue;
                const worst = Math.max(best[p - 1][j], last(units[i - 1]) - units[j].from + 1);
                if (worst < best[p][i]) { best[p][i] = worst; cut[p][i] = j; }
            }
            if (best[pages][n] === Infinity) continue;
            const result = []; let i = n;
            for (let p = pages; p >= 1; p--) { const j = cut[p][i]; result.unshift(units.slice(j, i)); i = j; }
            return pages === 1 ? null : result.map(group => group.flatMap(unit => Array.from({length: unit.size}, (_, k) => unit.from + k)));
        }
        return null;
    }
    // Equal data columns, a name column of its measured width, numbers on one line (a page from planAovColumns always holds them).
    function styleAovTable(table, card) {
        const measure = measureAovTable(card);
        if (!measure) return;
        const head = table.tHead.rows[table.tHead.rows.length - 1], count = head.cells.length - 1;
        const nameW = Math.min(measure.nameOne, Math.max(240, Math.floor(measure.avail * 0.3)));
        const dataW = Math.floor((measure.avail - nameW) / Math.max(1, count));
        table.querySelectorAll('colgroup').forEach(node => node.remove());
        const group = document.createElement('colgroup');
        [nameW, ...Array(count).fill(dataW)].forEach(width => { const col = document.createElement('col'); col.style.width = width + 'px'; group.append(col); });
        table.prepend(group);
        styles(table, {'table-layout':'fixed', width:'100%', 'max-width':'100%'});
    }
    // V2.673: keeps the first `lines` lines of a text and ends it with an ellipsis. The full text stays in the tooltip.
    function clampLines(element, lines) {
        const holder = [...element.childNodes].filter(node => node.nodeType === 3 && node.textContent.trim()).pop();
        if (!holder) return false;
        const css = getComputedStyle(element), line = parseFloat(css.lineHeight) || parseFloat(css.fontSize) * 1.3;
        const limit = Math.round(line * lines + px(css.paddingTop) + px(css.paddingBottom)) + 2;
        if (rect(element).height <= limit) return false;
        const full = holder.textContent.trim();
        if (!element.title) element.title = full;
        let low = 1, high = full.length - 1;
        while (low < high) {
            const middle = Math.ceil((low + high) / 2);
            holder.textContent = full.slice(0, middle).trimEnd() + '…';
            if (rect(element).height <= limit) low = middle; else high = middle - 1;
        }
        holder.textContent = full.slice(0, low).trimEnd() + '…';
        return true;
    }
    // V2.673: the gate no longer stops the report. A failed slide is retried with progressively tighter text around the colliding elements
    // (1: smaller text, 2: text down to its floor + names on two lines, 3: names on one line + the empty "No activity" row hidden).
    function relieve(card, level, error) {
        const culprits = [...new Set((error.culprits || []).filter(node => node instanceof Element && card.contains(node)))];
        const tiles = new Set(culprits.map(node => node.closest('.ar-co-card,.cov-row,.aov-row,.company-summary-row,.ar-kpi-card,.ordesk-kpi-card') || node));
        tiles.forEach(tile => {
            for (const node of textNodes(tile)) {
                const element = node.parentElement, floor = fontFloor(node), size = parseFloat(getComputedStyle(element).fontSize);
                if (!Number.isFinite(size) || size <= floor) continue;
                element.style.setProperty('font-size', Math.max(floor, level === 1 ? Math.round(size * .92) : floor) + 'px', 'important');
                element.style.setProperty('line-height', '1.15', 'important');
            }
            if (level >= 3) tile.querySelectorAll('.ar-co-none').forEach(node => node.style.setProperty('display', 'none', 'important'));
        });
        if (level >= 2) culprits.forEach(node => { if (node.matches('.ar-co-name')) clampLines(node, level >= 3 ? 1 : 2); });
    }
    function fitSoft(page, content, card, number) {
        let failure = null;
        for (let level = 0; level <= 3; level++) {
            if (level) relieve(card, level, failure);
            try { return {metrics:fit(page, content, card, number), warning:null, relief:level}; }
            catch (error) {
                failure = error;
                console.warn('[ORDESK report] slide ' + number + ' layout attempt ' + (level + 1) + ': ' + error.message);
                if (!error.dense || !(error.culprits || []).length) break;
            }
        }
        console.error('[ORDESK report] slide ' + number + ' kept with a layout warning', failure);
        // Last resort for a drawing that still runs below the stage: the whole card is scaled to the stage so nothing is cut off.
        let relief = 3;
        try {
            const bounds = contentBounds(card), top = rect(page).top + MARGIN, scale = bounds ? HEIGHT / (bounds.bottom - top) : 1;
            if (bounds && scale < .995) {
                card.style.setProperty('transform-origin', '0 0', 'important');
                card.style.setProperty('transform', 'scale(' + Math.max(.4, scale).toFixed(4) + ')', 'important');
                relief = 4;
            }
        } catch (_) { /* the slide is kept as laid out */ }
        return {metrics:null, warning:String(failure.message || 'Layout could not be measured.'), relief, offenders:Array.isArray(failure.offenders) ? failure.offenders : []};
    }
    // V2.675: the same layout steps as fit(), without the audit, for measuring a table on the report copy (see measureAovTable).
    function measureAovColumns(page, content, card) {
        page.classList.add('ar-stage-reflow');
        content.style.cssText = 'position:absolute;left:40px;top:40px;width:1840px;height:1000px;box-sizing:border-box;transform:none;overflow:visible;';
        layoutFrame(card, content);
        card.style.overflow = 'visible';
        reflowText(card);
        const measure = measureAovTable(card);
        if (measure) console.info('[ORDESK report] adjustment table measure: name ' + measure.nameOne + 'px, columns ' + measure.widths.slice(1).join(',') + 'px, room ' + measure.avail + 'px');
        return planAovColumns(measure);
    }
    return {fit, fitSoft, ready, partitionVisual, partitionMeasuredRows, keepTableLabels, splitYears, splitPeriodColumns, setCount, measureAovColumns, aovRowsHeight, aovOneLineFits, AOV_ROW, AOV_ROWS};
})();

(function () {
    'use strict';
    const moneyReal = new Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'});
    // V2.619: a panel with Peso sign OFF exports without the sign (pesoOn is set around each panel render).
    let pesoOn = true;
    const money = {format: amount => pesoOn ? moneyReal.format(amount) : moneyReal.format(amount).replace('₱', '')};
    // V2.634: peso OFF writes amounts in full (no K / M).
    const compactNumber = (number, metric) => metric === 'amount' && !pesoOn ? new Intl.NumberFormat('en-PH', {maximumFractionDigits: 0}).format(Math.round(number)) : new Intl.NumberFormat('en-PH', {notation: 'compact', maximumFractionDigits: 1}).format(number);
    function withPeso(setting, render) { const previous = pesoOn; pesoOn = !setting || setting.peso !== 'off'; try { return render(); } finally { pesoOn = previous; } }
    const count = new Intl.NumberFormat('en-PH', {maximumFractionDigits:0});
    const colors = ['#4c80df', '#eb8a2f', '#169a9a', '#8054cc', '#ac7623'];
    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    const value = (row, year) => row.years?.[year.id] || {amount:0, records:0};
    const moduleOf = root => { try { return JSON.parse(root?.dataset?.reportContext || '{}').module || ''; } catch (_) { return ''; } };
    // V2.656: the Adjustment Audit Report uses the panels of the page itself as its manifest sources (the other tabs are copied from the live dashboard).
    const sources = root => moduleOf(root) === 'adjustment'
        ? [...root.querySelectorAll('[data-report-section-id]')].filter(panel => !panel.hidden && !panel.classList.contains('dash-widget-hidden') && getComputedStyle(panel).display !== 'none')
        : [...root.querySelectorAll('[data-audit-part]')];
    // Availability comes from the report context, not an optional script or node count.
    const eligible = root => {
        if (!root) return false;
        try {
            const context = JSON.parse(root.dataset.reportContext || '{}');
            return context.module === 'adjustment' || (context.module === 'charges' && context.workspace === 'overview');
        } catch (_) { return false; }
    };

    const copy = object => JSON.parse(JSON.stringify(object));
    // V2.649: the KPI Peso toggle on the dashboard (live attribute first, then its saved value). Read every time the report is built.
    let kpiPesoLive = null;
    function readKpiPeso(root) {
        const live = root?.querySelector('[data-kpi-peso]')?.getAttribute('data-kpi-peso');
        if (live === 'on' || live === 'off') return live;
        try { return (window.ORDESKPrefs||localStorage).getItem('ordesk.kpiPeso.v1') === 'off' ? 'off' : 'on'; } catch (_) { return 'on'; }
    }
    const chartKeys = ['trend','category','business','summary','branch','area'];
    const chartTitles = {trend:'Charges Trend',category:'Category Breakdown',business:'SW / Ocampos Breakdown',summary:'Charges Summary',branch:'Branch / Section Performance',area:'Area / H.O Performance'};
    function overviewSettings(root) {
        const context=JSON.parse(root.dataset.reportContext);
        const selectedPeriod=context.filters.find(item=>item.label==='Trend Period')?.value;
        const period=selectedPeriod==='quarterly'?'quarterly':'monthly';
        const selectedMode=context.filters.find(item=>item.label==='Trend Series')?.value;
        const result={};
        const kpiPeso=readKpiPeso(root);kpiPesoLive=kpiPeso;
        const ids={category:'categories',business:'business-groups',summary:'detail-summary',branch:'branches',area:'areas'};
        chartKeys.forEach(key=>{
            const match=key==='trend'?'[data-cov-id^="summary-"]':'[data-cov-id="'+ids[key]+'"]';
            const chart=root.querySelector(match),panel=chart?.closest('section');
            const id=key==='trend'?(chart?.dataset.covId||(selectedMode==='employee'?'summary-employee':'summary-total')):ids[key];
            const tab=['summary','branch'].includes(key)?'Trends':key==='area'?'Branch & Company':'Overview';
            const setting={axis:'amount',valueLabels:'on',type:key==='category'?'gauge':'bar',barStyle:'extruded',donutStyle:'tilt',topN:'default',rowMode:'total',highlight:'on',peso:kpiPeso,metric:'amount',display:'total',sort:'default',period,periodScope:'all',selectedPeriods:{monthly:null,quarterly:null},selectedGroups:null,
                trendData:selectedMode==='employee'?'employee':'total',colors:{positive:'#4c80df',negative:'#c65054',records:'#8054cc'},yearColors:{},categoryColors:{},quarterColors:{},source:'Report default'};
            const prepared=JSON.parse(root.querySelector('[data-audit-part="'+key+'"]')?.dataset.auditModel||'{}').graphChoices;
            if(prepared){setting.period=prepared.defaultPeriod;setting.trendData=prepared.defaultData;}
            // Current DOM wins. Absent charts read their saved tab controls, never report overrides.
            try {
                const saved=JSON.parse(panel?.dataset.covAppliedSettings || (window.ORDESKPrefs||localStorage).getItem('ordesk.charges.visual.v519:'+(context.accountId||0)+':overview-'+id)||'{}');
                setting.tableSort=copy(saved.tableSort || null);
                setting.colFilters=copy(saved.colFilters || {});
                const types=key==='category'?['gauge','bar','horizontal','line','table']:['bar','horizontal','line','table'];
                const allowed={rowMode:['total','every'],barStyle:['extruded','deep','floor','flat'],donutStyle:['tilt','face','deep','flat'],topN:['default','10','20','50','all'],highlight:['on','off'],peso:['on','off'],axis:['amount','percent'],valueLabels:['on','off'],type:types,metric:['amount','records','both'],display:['total','percent','both'],sort:['default','descending','ascending'],period:['monthly','quarterly'],trendData:['total','employee']};
                Object.entries(allowed).forEach(([name,choices])=>{if(choices.includes(saved[name]))setting[name]=saved[name];});
                if(typeof saved.periodScope==='string')setting.periodScope=saved.periodScope;
                for (const mode of ['monthly','quarterly']) {
                    if (Array.isArray(saved.selectedPeriods?.[mode])) setting.selectedPeriods[mode]=saved.selectedPeriods[mode].map(String);
                }
                if (Array.isArray(saved.selectedGroups)) { const kept=saved.selectedGroups.filter(item=>typeof item==='string'); if (kept.length) setting.selectedGroups=kept; } // V2.676b: a saved EMPTY selection is the default (all groups), as on the dashboard
                ['colors','yearColors','categoryColors','quarterColors'].forEach(map=>Object.entries(saved[map]||{}).forEach(([name,color])=>{if(/^#[0-9a-f]{6}$/i.test(color))setting[map][name]=color;}));
                if(Object.keys(saved).length)setting.source='Saved '+tab+' settings';
            } catch (_) { /* Valid defaults remain available if storage is unavailable. */ }
            if(panel) {
                Object.assign(setting,{highlight:panel.dataset.covHiMode||'on',axis:panel.dataset.covAxisMode||setting.axis,peso:panel.dataset.covPeso||setting.peso,valueLabels:panel.dataset.covValueLabels||setting.valueLabels,type:panel.dataset.covType||setting.type,metric:panel.dataset.chargesMetric||'amount',display:panel.dataset.chargesDisplay||'total',sort:panel.dataset.dashboardSortOrder||'default',source:context.workspace==='overview'?'Overview':'Current tab'});
                // V2.648: Bar style, Donut style and Top N follow the live dashboard card.
                const pick=(selector,list,fallback)=>{const found=panel.querySelector(selector)?.value;return list.includes(found)?found:fallback;};
                setting.barStyle=pick('[data-cov-bar-style]',['extruded','deep','floor','flat'],setting.barStyle);
                setting.donutStyle=pick('[data-cov-donut-style]',['tilt','face','deep','flat'],setting.donutStyle);
                setting.topN=pick('[data-cov-topn]',['default','10','20','50','all'],setting.topN);
                panel.querySelectorAll('[data-charges-color]').forEach(input=>setting.colors[input.dataset.chargesColor]=input.value);
                panel.querySelectorAll('[data-cov-year-color]').forEach(input=>setting.yearColors[input.dataset.covYearColor]=input.value);
                panel.querySelectorAll('[data-cov-quarter-color]').forEach(input=>setting.quarterColors[input.dataset.covQuarterColor]=input.value);
                panel.querySelectorAll('[data-cov-category-color]').forEach(input=>setting.categoryColors[input.dataset.covCategoryColor]=input.value);
                setting.period=panel.dataset.covPeriod||setting.period;setting.trendData=panel.dataset.covTrendData||setting.trendData;setting.periodScope=panel.dataset.covPeriodScope||setting.periodScope;
                try {
                    setting.selectedPeriods=JSON.parse(panel.dataset.covSelectedPeriods||'null')||setting.selectedPeriods;
                    setting.selectedGroups=JSON.parse(panel.dataset.covSelectedGroups||'null');
                } catch (_) { /* Saved selections remain available. */ }
            }
            result[key]=setting;
        });
        return result;
    }
    const metricName = metric => metric === 'records' ? 'Records' : 'Amount';
    // V2.676b: said on a slide when the dashboard itself has NO group selected (Compare groups · 0 of N), instead of the misleading "No activity".
    const NO_GROUPS_NOTE = 'No companies/groups are selected on the dashboard (Compare groups · 0 selected). Choose at least one in Graph Options, then download the report again.';
    const metricsFor = settings => settings.metric === 'both' ? ['amount','records'] : [settings.metric];
    function sortedRows(part, setting, limit = 0) {
        const metric = setting.metric === 'records' ? 'records' : 'amount';
        const rows = (part.visibleRows || part.rows).map((row,index) => ({...row,index}));
        const compared = part.series?.some(year => year.position);
        const latestYear = compared
            ? [...new Set(part.series.map(year => year.yearId))].sort((a, b) => Number(b) - Number(a))[0]
            : null;
        const amount = row => compared
            ? part.series.filter(year => latestYear === null || year.yearId === latestYear)
                .reduce((sum, year) => sum + value(row, year)[metric], 0)
            : Number(row[metric]) || 0;
        const sort = setting.sort === 'default' && latestYear !== null && ['branch','area','business'].includes(part.key) ? 'descending' : setting.sort;
        if (sort !== 'default') rows.sort((a,b) => (sort === 'descending' ? amount(b)-amount(a) : amount(a)-amount(b)) || a.index-b.index);
        const top=['bar','horizontal','table'].includes(setting.type)&&/^\d+$/.test(String(setting.topN||''))?Number(setting.topN):0;
        const cap=limit||top;
        return cap ? rows.slice(0,cap) : rows;
    }
    function shareOf(part,row,year,metric) {
        if (row.periodShares?.[year.id]?.[metric] !== undefined) return row.periodShares[year.id][metric];
        const base = (part.baseRows || part.rows).reduce((sum,item) => sum + Math.abs(value(item,year)[metric]),0);
        return base ? value(row,year)[metric] / base * 100 : 0;
    }
    function exactValue(part,row,year,metric,setting) {
        const amount = metric === 'amount' ? money.format(value(row,year).amount) : count.format(value(row,year).records);
        const percent = shareOf(part,row,year,metric).toFixed(2)+'%';
        return setting.display === 'percent' ? percent : amount + (setting.display === 'both' ? ' ('+percent+')' : '');
    }
    function quarterDefault(year) {
        const base = {1:'#356fd6',2:'#e78732',3:'#138b82',4:'#8054cc'}[Number(year.position)] || '#4c80df';
        const adjustment = [-.24, .22, 0, .38][Number(year.yearId) % 4];
        if (!Number.isFinite(adjustment) || adjustment === 0) return base;
        return '#' + [1, 3, 5].map(index => {
            const channel = parseInt(base.slice(index, index + 2), 16);
            return Math.round(adjustment > 0 ? channel + (255 - channel) * adjustment
                : channel * (1 + adjustment)).toString(16).padStart(2, '0');
        }).join('');
    }
    function seriesColor(part,row,year,index,metric,setting,series) {
        if (['branch','area'].includes(part.key)
            && (setting.type === 'bar' || (setting.type === 'horizontal' && setting.rowMode === 'every'))
            && setting.period === 'quarterly' && year.position) {
            return setting.quarterColors?.[year.id] || quarterDefault(year);
        }
        if (part.key === 'category') return metric === 'records' ? setting.colors.records : setting.categoryColors[row.label]
            || (/lost/i.test(row.label)?'#d95b66':/^sr/i.test(row.label)?'#8054cc':/account/i.test(row.label)?'#d49c22':'#8197b5');
        if (year.company && ['branch','area'].includes(part.key))
            return setting.categoryColors[year.company] || setting.colors.positive;
        const years=[...new Set(series.map(item=>String(item.yearId || item.id)))].sort((a,b)=>Number(b)-Number(a));
        return years.length > 1 ? setting.yearColors[String(year.yearId || year.id)] || setting.yearColors[year.id]
            || ['#4c80df','#eb8a2f','#169a9a','#8054cc','#ac7623','#bb557a'][years.indexOf(String(year.yearId || year.id)) % 6]
            : metric === 'records' ? setting.colors.records : value(row,year).amount < 0 ? setting.colors.negative : setting.colors.positive;
    }
    function reportLegend(part,series,setting) {
        return '<div class="ar-legend">'+series.map((year,index)=>{
            const years=[...new Set(series.map(item=>String(item.yearId || item.id)))].sort((a,b)=>Number(b)-Number(a));
            const shade=['branch','area'].includes(part.key)
                && (setting.type==='bar' || (setting.type==='horizontal' && setting.rowMode==='every'))
                && setting.period==='quarterly' && year.position
                ? seriesColor(part,{years:{}},year,index,'amount',setting,series)
                : year.company ? setting.categoryColors[year.company] || setting.colors.positive
                : years.length>1?setting.yearColors[String(year.yearId || year.id)]||setting.yearColors[year.id]
                || ['#4c80df','#eb8a2f','#169a9a','#8054cc','#ac7623','#bb557a'][years.indexOf(String(year.yearId || year.id)) % 6]
                :setting.metric==='records'?setting.colors.records:setting.colors.positive;
            const style=setting.type==='line'?'width:24px;height:0;border-radius:0;border-top:3px '+(index%3===1?'dashed':index%3===2?'dotted':'solid')+' '+escape(shade):'background:'+escape(shade);
            return '<span><i style="'+style+'"></i>'+escape(year.label)+'</span>';
        }).join('')+'</div>';
    }
    // Compact labels get a free lane; crowded values remain available in exact-value tooltips/tables.
    // V2.617: 3D bar for the audit report plots (same faces as the dashboard: front, darker right, lighter top).
    function drawBar3d(ctx,x,y,w,h,style,zero) {
        const depth=Math.min({flat:0,extruded:8,deep:16,floor:9}[style]??8,w*.5);
        if(!depth||!(h>0)){ctx.fillRect(x,y,w,h);return;}
        if(style==='deep'&&zero!==undefined&&Math.abs(y+h-zero)<2){ctx.save();ctx.globalAlpha=.12;ctx.fillStyle='#000';ctx.beginPath();ctx.ellipse(x+w/2+depth/2,y+h+depth*.3,w*.72+depth/2,Math.max(2,depth*.45),0,0,Math.PI*2);ctx.fill();ctx.restore();}
        const base=ctx.fillStyle;
        const match=/^#([0-9a-f]{6})$/i.exec(String(base));
        const shade=factor=>{if(!match)return base;const n=parseInt(match[1],16);return 'rgb('+[(n>>16)&255,(n>>8)&255,n&255].map(c=>Math.max(0,Math.min(255,Math.round(factor>=0?c+(255-c)*factor:c*(1+factor))))).join(',')+')';};
        ctx.fillRect(x,y,w,h);
        ctx.fillStyle=shade(-.28);ctx.beginPath();ctx.moveTo(x+w,y);ctx.lineTo(x+w+depth,y-depth);ctx.lineTo(x+w+depth,y+h-depth);ctx.lineTo(x+w,y+h);ctx.closePath();ctx.fill();
        ctx.fillStyle=shade(.28);ctx.beginPath();ctx.moveTo(x,y);ctx.lineTo(x+depth,y-depth);ctx.lineTo(x+w+depth,y-depth);ctx.lineTo(x+w,y);ctx.closePath();ctx.fill();
        ctx.fillStyle=base;
    }
    function placeValueLabel(x,y,width,occupied,bounds) {
        const height=14,gap=3;
        for(const dy of [-12,-29,-46,20,37,54]) {
            for(const dx of [0,-width/2,width/2]) {
                const cx=Math.max(bounds.left+width/2,Math.min(bounds.right-width/2,x+dx));
                const bottom=y+dy,box={left:cx-width/2,right:cx+width/2,top:bottom-height,bottom};
                if(width>bounds.right-bounds.left||box.top<bounds.top||box.bottom>bounds.bottom)continue;
                if(occupied.some(other=>box.left<other.right+gap&&box.right>other.left-gap&&box.top<other.bottom+gap&&box.bottom>other.top-gap))continue;
                occupied.push(box);return {x:cx,y:bottom};
            }
        }
        return null;
    }
    function reportPlot(part,series,setting) {
        if (setting.type === 'line' && ['branch','area'].includes(part.key) && series.some(year=>year.position)) {
            const groups=sortedRows(part,setting);
            const lines=window.ORDESKChargesGraphChoices.lines(groups,series,part.baseRows || part.rows);
            return reportPlot({...part,rows:lines.rows,baseRows:lines.rows,series:lines.series,visibleRows:null},
                lines.series,{...setting,sort:'default'});
        }
        const rows = sortedRows(part,setting);
        const company = ['company','branch','area','business'].includes(part.key);
        return reportLegend(part,series,setting) + metricsFor(setting).map(metric => {
            const canvas = document.createElement('canvas');
            const plotWidth=setting.plotWidth||600,plotHeight=setting.plotHeight||240;
            const ratio=setting.pixelRatio||2;canvas.width=plotWidth*ratio;canvas.height=plotHeight*ratio;
            const ctx=canvas.getContext('2d');ctx.scale(ratio,ratio);
            const vals=rows.flatMap(row => series.map(year => setting.axis === 'percent' ? shareOf(part,row,year,metric) : value(row,year)[metric]));
            const low=Math.min(0,...vals),high=Math.max(1,...vals),left=94,right=plotWidth-18,top=62,bottom=plotHeight-32;
            const y=amount => bottom-(amount-low)/(high-low)*(bottom-top);
            const step=(right-left)/Math.max(1,rows.length),x=index=>left+(index+.5)*step;
            ctx.font='14px Segoe UI, Arial';ctx.lineWidth=1;
            for(let i=0;i<=4;i++) {
                const amount=low+(high-low)*i/4,position=y(amount);
                ctx.strokeStyle='#e4ecf7';ctx.beginPath();ctx.moveTo(left,position);ctx.lineTo(right,position);ctx.stroke();
                ctx.textAlign='right';ctx.fillStyle='#63758e';
                ctx.fillText(setting.axis==='percent'?amount.toFixed(1)+'%':(metric==='amount'&&pesoOn?'₱':'')+compactNumber(amount,metric),left-8,position+3);
            }
            rows.forEach((row,index)=>{ctx.textAlign='center';ctx.fillStyle='#244a95';ctx.fillText(company?(index%Math.max(1,Math.ceil(rows.length/6))===0?row.label.slice(0,17)+(row.label.length>17?'…':''):''):row.label,x(index),plotHeight-10);});
            const occupied=[],barLabels=[];
            if(setting.type==='bar'&&setting.barStyle==='floor'){const fd=9,zero=y(0);ctx.save();ctx.globalAlpha=.13;ctx.fillStyle='#8a97ad';ctx.beginPath();ctx.moveTo(left,zero);ctx.lineTo(left+fd,zero-fd);ctx.lineTo(right,zero-fd);ctx.lineTo(right-fd,zero);ctx.closePath();ctx.fill();ctx.restore();}
            series.forEach((year,yearIndex)=>{
                const barWidth=Math.min(24,step/(series.length+1));
                if(setting.type==='line') {
                    ctx.strokeStyle=seriesColor(part,rows[0]||{years:{}},year,yearIndex,metric,setting,series);ctx.lineWidth=2;
                    ctx.setLineDash(yearIndex%3===1?[7,5]:yearIndex%3===2?[2,4]:[]);ctx.beginPath();
                    rows.forEach((row,index)=>{
                        const amount=setting.axis==='percent'?shareOf(part,row,year,metric):value(row,year)[metric];
                        index?ctx.lineTo(x(index),y(amount)):ctx.moveTo(x(index),y(amount));
                    });ctx.stroke();ctx.setLineDash([]);
                }
                rows.forEach((row,index)=>{
                    const amount=setting.axis==='percent'?shareOf(part,row,year,metric):value(row,year)[metric];
                    ctx.fillStyle=seriesColor(part,row,year,yearIndex,metric,setting,series);
                    const label = setting.display==='percent' ? shareOf(part,row,year,metric).toFixed(1)+'%' : compactNumber(value(row,year)[metric],metric);
                    ctx.font='13px Segoe UI, Arial';ctx.textAlign='center';
                    const labelX=setting.type==='line'?x(index):x(index)+(yearIndex-series.length/2+.5)*barWidth;
                    if(setting.type==='line'&&(setting.valueLabels!=='off'||setting.display!=='total')) {
                        const percentText=shareOf(part,row,year,metric).toFixed(1)+'%';
                        const text=setting.display==='percent'?label:setting.valueLabels==='off'?percentText:(metric==='amount'&&pesoOn?'₱':'')+label+(setting.display==='both'?' · '+percentText:'');
                        const position=placeValueLabel(labelX,y(amount),ctx.measureText(text).width+4,occupied,{left,right,top:8,bottom:bottom+12});
                        if(position)ctx.fillText(text,position.x,position.y);
                    }
                    if(setting.type==='line') {ctx.beginPath();ctx.arc(x(index),y(amount),3,0,Math.PI*2);ctx.fill();}
                    else {
                        drawBar3d(ctx,x(index)+(yearIndex-series.length/2)*barWidth,Math.min(y(0),y(amount)),Math.max(1,barWidth-2),Math.abs(y(amount)-y(0)),setting.barStyle||'extruded',y(0));
                        if ((setting.valueLabels!=='off'||setting.display!=='total')&&step / Math.max(1,series.length) >= 34) barLabels.push({x:labelX,amount,label:setting.valueLabels==='off'&&setting.display==='both'?'':label,share:setting.display==='both'?shareOf(part,row,year,metric).toFixed(1)+'%':'',yearIndex,index,color:seriesColor(part,row,year,yearIndex,metric,setting,series)});
                    }
                });
            });
            if(barLabels.length) {
                // Labels are drawn after every bar, with a white halo, stacked above (or below a negative) bar; neighbours that would touch are staggered.
                const slot=step/Math.max(1,series.length),lineHeight=14;
                ctx.font=(slot>=52?13:11)+'px Segoe UI, Arial';ctx.textAlign='center';ctx.lineJoin='round';ctx.lineWidth=3;ctx.strokeStyle='#ffffff';
                for(const item of barLabels) {
                    const lines=(item.share?[item.label,item.share]:[item.label]).filter(Boolean);
                    const widest=Math.max(...lines.map(text=>ctx.measureText(text).width));
                    const lift=(widest>slot-1&&item.index%2?lines.length*lineHeight:0)+item.yearIndex*lines.length*lineHeight*(widest>slot-1?1:0);
                    ctx.fillStyle=item.color;
                    lines.forEach((text,lineIndex)=>{
                        const fromBar=lines.length-1-lineIndex;
                        const baseline=item.amount>=0?y(item.amount)-8-fromBar*lineHeight-lift:y(item.amount)+lineHeight+lineIndex*lineHeight+lift;
                        const clamped=Math.min(plotHeight-4,Math.max(12,baseline));
                        ctx.strokeText(text,item.x,clamped);ctx.fillText(text,item.x,clamped);
                    });
                }
            }
            const image=canvas.toDataURL('image/png');canvas.width=0;canvas.height=0;
            return '<h3 class="ar-metric-title">'+metricName(metric)+(setting.metric==='both'?' · independent scale':'')+'</h3><img class="ar-plot-image" width="'+plotWidth+'" height="'+plotHeight+'" src="'+image+'" alt="'+escape(part.title+' '+metricName(metric)+' by selected year')+'">';
        }).join('')+(company?'<ol class="ar-company-key">'+rows.map(row=>'<li>'+escape(row.label)+'</li>').join(''):'')+
            '<p class="ar-note">'+escape(setting.period === 'quarterly' ? 'Quarterly' : 'Monthly')+' · '+escape(setting.display === 'percent' ? 'Share %' : setting.display === 'both' ? 'Total + share %' : 'Total')+'</p>';
    }
    function reportValueTable(part,rows,series,setting) { return withPeso(setting,()=>reportValueTableRaw(part,rows,series,setting)); }
    function reportValueTableRaw(part,rows,series,setting) {
        if (series.length > 3) {
            return '<table class="ar-chart-values"><thead><tr><th>Period / Group</th><th>Year</th>'+metricsFor(setting).map(metric=>'<th>'+metricName(metric)+'</th>').join('')+'</tr></thead><tbody>'+rows.flatMap(row=>series.map(year=>'<tr><th>'+escape(row.label)+'</th><th>'+escape(year.label)+'</th>'+metricsFor(setting).map(metric=>'<td>'+escape(exactValue(part,row,year,metric,setting))+'</td>').join('')+'</tr>')).join('')+'</tbody></table>';
        }
        return '<table class="ar-chart-values"><thead><tr><th>Period / Group</th>'+metricsFor(setting).flatMap(metric=>series.map(year=>'<th>'+escape(year.label+' '+metricName(metric))+'</th>')).join('')+'</tr></thead><tbody>'+rows.map(row=>'<tr><th>'+escape(row.label)+'</th>'+metricsFor(setting).flatMap(metric=>{const numbers=series.map(year=>value(row,year)[metric]),top=Math.max(...numbers);return series.map((year,index)=>'<td'+(setting.highlight!=='off'&&series.length>1&&top>0&&top>Math.min(...numbers)&&numbers[index]===top?' class="ar-hi"':'')+'>'+escape(exactValue(part,row,year,metric,setting))+'</td>');}).join('')+'</tr>').join('')+'</tbody></table>';
    }
    function reportBars(part,series,setting) {
        const rows=sortedRows(part,setting);
        return reportLegend(part,series,setting)+metricsFor(setting).map(metric=>{
            const scaleRows=part.visibleRows?part.rows:rows;
            const maximum=Math.max(1,...scaleRows.flatMap(row => series.map(year => Math.abs(setting.display==='percent'?shareOf(part,row,year,metric):value(row,year)[metric]))));
            return '<h3 class="ar-metric-title">'+metricName(metric)+(setting.metric==='both'?' · independent scale':'')+'</h3>'+rows.map((row,index)=>'<div class="ar-bar-row"><h3>'+(part.key==='company'?(row.exportRank||index+1)+'. ':'')+escape(row.label)+'</h3>'+series.map((year,i)=>{
                const amount=setting.display==='percent'?shareOf(part,row,year,metric):value(row,year)[metric];
                return '<div class="ar-bar-series"><small>'+escape(year.label)+'</small><div class="ar-track"><span style="width:'+(Math.abs(amount)/maximum*100)+'%;background:'+escape(seriesColor(part,row,year,i,metric,setting,series))+'"></span></div><b>'+escape(exactValue(part,row,year,metric,setting))+'</b></div>';
            }).join('')+'</div>').join('');
        }).join('');
    }
    function reportGauges(part,series,setting) {
        const rows=sortedRows(part,setting);
        return metricsFor(setting).map(metric=>'<h3 class="ar-metric-title">'+metricName(metric)+'</h3><div class="ar-gauges">'+rows.map(row=>{
            const share=shareOf(part,row,series[0],metric);
            return '<div><h3>'+escape(row.label)+'</h3><p class="ar-note">'+escape(series[0].label)+' share</p><div class="ar-gauge-drawing" role="img" aria-label="'+escape(row.label+' '+share.toFixed(2)+'%')+'"><img width="115" height="65" alt="" src="'+gaugeImage(Math.min(100,Math.abs(share)),seriesColor(part,row,series[0],0,metric,setting,series),setting.donutStyle)+'"><strong>'+share.toFixed(1)+'%</strong></div>'+series.map((year,i)=>'<p class="ar-gauge-value'+(i?' ar-secondary':'')+'">'+escape(year.label)+': '+escape(exactValue(part,row,year,metric,setting))+'</p>').join('')+'</div>';
        }).join('')+'</div>').join('');
    }
    function reportChart(part,series,setting) { return withPeso(setting,()=>reportChartRaw(part,series,setting)); }
    function reportChartRaw(part,series,setting) {
        if(!part.rows.length)return '<p class="ar-note">No activity matches the selected filters.</p>';
        if(setting.type==='table')return reportValueTable(part,sortedRows(part,setting),series,setting);
        if(setting.type==='gauge')return reportGauges(part,series,setting);
        if(setting.type==='bar'||setting.type==='line')return reportPlot(part,series,setting);
        return reportBars(part,series,setting);
    }

    // The dashboard fits and decorates (3D faces) a chart when the card is laid out, so each card is brought into view first, then copied.
    // V2.656 (Adjustment): options.parallel loads every needed tab at once; spec.find(doc) finds a panel without a selector; spec.override sets the
    // panel's own Graph Options inside an off-screen copy of the page (never the dashboard on screen) and options.lockStorage switches off that copy's
    // storage writes, so saved dashboard settings are not touched; options.extract(panel, doc, spec) reads the panel's rows (Excel) while the copy is alive.
    function driveAov(panel, setting) {
        const win = panel.ownerDocument.defaultView;
        const fire = (element, type) => element.dispatchEvent(new win.Event(type, {bubbles: true}));
        const choose = (selector, value) => {
            const element = panel.querySelector(selector);
            if (element && value && [...element.options].some(option => option.value === value)) { element.value = value; fire(element, 'change'); }
        };
        const press = selector => { panel.querySelector(selector)?.click(); };
        choose('[data-aov-type]', setting.type);
        choose('[data-aov-bar-style]', setting.barStyle);
        choose('[data-aov-donut-style]', setting.donutStyle);
        if (setting.period) press('[data-aov-pmode="' + setting.period + '"]');
        if (setting.metric) press('[data-aov-metric="' + setting.metric + '"]');
        if (setting.display) press('[data-aov-display="' + setting.display + '"]');
        if (setting.highlight) press('[data-aov-hi="' + setting.highlight + '"]');
        Object.entries(setting.colors || {}).forEach(([name, color]) => {
            const input = panel.querySelector('[data-aov-color="' + name + '"]');
            if (input && /^#[0-9a-f]{6}$/i.test(color)) { input.value = color; fire(input, 'input'); }
        });
    }
    async function resolveLive(root, specs, options = {}) {
        const result = {};
        const x = window.scrollX, y = window.scrollY;
        const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
        const frames = () => Promise.race([new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))), sleep(400)]);
        const frameFor = new Map();
        const here = root?.dataset?.workspace || 'overview';
        // Cards that live on another tab (Charges Summary, Branch / Section, Area / H.O) are read from that tab, loaded off-screen with the same filters and saved Graph Options.
        const openFrame = async workspace => {
            if (frameFor.has(workspace)) return frameFor.get(workspace);
            const url = new URL(options.appliedUrl || location.href);
            url.searchParams.set('workspace', workspace);
            // V2.660: the hidden copy only reads the saved colours / Graph Options (assets/dashboard_prefs.js ignores every save in it).
            url.searchParams.set('ordesk_ro', '1');
            url.hash = '';
            const frame = document.createElement('iframe');
            frame.setAttribute('aria-hidden', 'true');
            frame.tabIndex = -1;
            frame.style.cssText = 'position:fixed;left:0;top:0;width:1480px;height:900px;border:0;opacity:0;pointer-events:none;z-index:-1;';
            document.body.append(frame);
            const entry = {frame, doc: null};
            frameFor.set(workspace, entry);
            const loaded = new Promise(resolve => { frame.addEventListener('load', resolve, {once: true}); setTimeout(resolve, 25000); });
            frame.src = url.toString();
            await loaded;
            if (options.lockStorage) { try { frame.contentWindow.Storage.prototype.setItem = function () {}; } catch (_) { /* the copy may stay writable */ } }
            entry.doc = frame.contentDocument;
            if (!entry.doc?.querySelector('[data-ordesk-report-root]')) throw new Error('Your report session changed. Reload the dashboard and retry.');
            if (entry.doc.fonts?.ready) await entry.doc.fonts.ready;
            return entry;
        };
        // V2.657: a chart that may be drawn slice by slice (spec.fit) is always read from the hidden copy, so the visible dashboard is never redrawn.
        const wantsFrame = spec => Boolean(spec.covSettings) || Boolean(spec.override && Object.keys(spec.override).length) || Boolean(spec.workspace && spec.workspace !== here) || Boolean(spec.fit);
        // Waits until the dashboard has finished fitting / decorating the chart (its SVG stops changing).
        const settle = async panel => {
            let previous = -1;
            for (let attempt = 0; attempt < 14; attempt++) {
                await frames(); await sleep(150);
                const size = panel.querySelectorAll('svg *').length + ':' + panel.querySelectorAll('tbody tr, .cov-row').length + ':' + [...panel.querySelectorAll('svg')].map(svg => svg.getAttribute('viewBox') || '').join('|');
                const needs3d = panel.dataset.covType === 'bar' && panel.dataset.covBar3d && panel.dataset.covBar3d !== 'flat';
                const plots = [...panel.querySelectorAll('.cov-plot-section > svg')];
                const decorated = !needs3d || !plots.length || plots.every(svg => svg.querySelector('polygon') || !svg.querySelector('rect[data-cov-bar]'));
                if (size === previous && attempt >= 2 && (decorated || attempt >= 13)) break;
                previous = size;
            }
        };
        try {
            if (options.parallel) await Promise.all([...new Set(Object.values(specs || {}).filter(spec => spec && wantsFrame(spec)).map(spec => spec.workspace || here))].map(workspace => openFrame(workspace)));
            for (const [key, spec] of Object.entries(specs || {})) {
                if (!spec || !root?.isConnected) { result[key] = null; continue; }
                let doc = document;
                if (wantsFrame(spec)) {
                    doc = (await openFrame(spec.workspace || here)).doc;
                    if (!doc) { result[key] = null; continue; }
                }
                let found = null;
                for (let attempt = 0; attempt < 48 && !found; attempt++) { found = spec.find ? spec.find(doc) : doc.querySelector(spec.selector); if (!found) await sleep(250); }
                const panel = spec.kind === 'kpi' || spec.find ? found : found?.closest('section');
                let ranking = false, apart = false;
                if (panel && spec.covSettings) panel.dispatchEvent(new panel.ownerDocument.defaultView.CustomEvent('cov:report-settings', {detail:{...copy(spec.covSettings),reportGraph:copy(spec.covGraph || null)}}));
                if (panel && spec.override) driveAov(panel, spec.override);
                if(panel && spec.noActivity) {
                    const item=liveCard(doc,spec.selector,spec.kind,panel);
                    if(item) {
                        const holder=document.createElement('div');holder.innerHTML=item.html;
                        const output=holder.querySelector('[data-cov-rows]');
                        if(output)output.innerHTML='<p class="cov-empty">'+(spec.noSelection?NO_GROUPS_NOTE:'No activity matches the selected filters, periods and groups.')+'</p>';
                        item.html=holder.firstElementChild.outerHTML;
                    }
                    result[key]=item;continue;
                }
                if (panel) {
                    panel.scrollIntoView({block: 'center', behavior: 'instant'});
                    await settle(panel);
                    // V2.659: a single-plot Charges chart is redrawn at slide shape (wide card, plot height from what the card is short of).
                    // A ranking (rows of #1-#10 ...) is cut into balanced slides below; every other Charges plot is redrawn at slide shape here.
                    ranking = Boolean(spec.fit === 'rank' && panel.dataset.covType === 'bar' && panel.querySelector('.cov-rank-section'));
                    if ((spec.fit === 'cov' || spec.fit === 'rank') && !ranking) { try { const fitted = await fitCov(panel, settle, sleep); apart = Boolean(fitted && fitted.apart); } catch (_) { /* the card stays as the dashboard draws it */ } }
                }
                result[key] = liveCard(doc, spec.selector, spec.kind, panel);
                if (result[key] && apart) result[key].metricsApart = true;
                if (result[key] && options.extract) { try { result[key].block = options.extract(panel, doc, spec); } catch (_) { result[key].block = null; } }
                // The numbers for Excel are read above from the whole chart; only after that is it redrawn slice by slice for the slides.
                if (result[key] && panel && spec.fit === true) { try { result[key].slices = await sliceChart(panel, spec, frames, settle, sleep); } catch (error) { console.warn('[ORDESK report] adjustment chart slices failed: ' + (error && error.message) + ' ' + String(error && error.stack).split('\n').slice(0, 3).join(' | ')); result[key].slices = null; } }
                // V2.672: Category Breakdown with several years = one slide per year, each redrawn by the engine for that year only.
                if (result[key] && panel && ranking) { try { result[key].slices = await sliceRank(panel, spec, settle, sleep, frames); } catch (error) { console.warn('[ORDESK report] ranking slices failed: ' + (error && error.message)); result[key].slices = null; } }
                if (result[key] && panel && spec.fit === 'years') { try { result[key].slices = await sliceYears(panel, spec, frames); } catch (error) { console.warn('[ORDESK report] category slices failed: ' + (error && error.message)); result[key].slices = null; } }
            }
        } finally {
            frameFor.forEach(entry => entry.frame.remove());
            window.scrollTo(x, y);
        }
        return result;
    }
    // V2.657: an Adjustment Bar / Line chart is redrawn by the chart engine itself (in the hidden copy of the page), a slice of groups at a time:
    // up to SLICE_FIT groups stay on one slide, more are split into equal slides of at most SLICE_MAX groups (every group appears once, none is dropped).
    // The plot is made taller so the card reaches the bottom of the 16:9 slide, and the axis and the shares always use the whole list.
    // Returns one card per slide, or null when the chart cannot be sliced (other chart types, years drawn separately, an engine without the hook).
    const STAGE_SHAPE = 1000 / 1840, FIT_WIDTH = 1360;
    // V2.659 (universal auto-fit): in the hidden copy of the page a chart card is moved into a copy of its own ancestors at a slide-friendly width
    // (the dashboard's two-column card is only about 540px wide, which leaves the sides of a 16:9 slide empty). The chart engine redraws itself to
    // the new box exactly as it does when the browser window is resized, so axis, bars, labels and fonts all follow. Returns setWidth().
    function widenCard(panel, width = FIT_WIDTH) {
        const doc = panel.ownerDocument;
        const chain = [];
        for (let node = panel.parentElement; node && node !== doc.body && node !== doc.documentElement; node = node.parentElement) chain.unshift(node);
        const holder = doc.createElement('div');
        holder.style.cssText = 'position:absolute;left:0;top:0;margin:0;padding:0;border:0;background:#fff;width:' + width + 'px;';
        const boxes = [holder];
        let parent = holder;
        chain.forEach(source => {
            const copy = doc.createElement(source.tagName.toLowerCase());
            copy.className = source.getAttribute('class') || '';
            [...source.attributes].filter(attribute => /^data-(workspace|report-module|dash)/.test(attribute.name)).forEach(attribute => copy.setAttribute(attribute.name, attribute.value));
            copy.style.cssText = 'display:block;max-width:none;height:auto;margin:0;padding:0;border:0;background:none;box-shadow:none;position:static;overflow:visible;width:' + width + 'px;';
            parent.append(copy); boxes.push(copy); parent = copy;
        });
        doc.body.append(holder);
        panel.style.cssText += ';max-width:none;margin:0;width:' + width + 'px;';
        parent.append(panel);
        boxes.push(panel);
        return next => boxes.forEach(box => { box.style.width = next + 'px'; });
    }
    // V2.672: one card per selected year (gauge, its period cells and the title all for that year); null when only one year is shown or the chart is not a gauge.
    async function sliceYears(panel, spec, nextFrame) {
        const win = panel.ownerDocument.defaultView;
        const root = panel.querySelector('[data-cov-chart]');
        if (!root || panel.dataset.covType !== 'gauge') return null;
        let model;
        try { model = JSON.parse(root.dataset.covChart); } catch (_) { return null; }
        const ids = [...new Set((model.series || []).map(item => String(item.yearId ?? item.id)))];
        if (ids.length < 2) return null;
        const send = detail => panel.dispatchEvent(new win.CustomEvent('cov:report-view', {detail}));
        try {
            const cards = [];
            for (const id of ids) {
                send({years: [id]});
                await nextFrame(); await nextFrame();
                const card = liveCard(panel.ownerDocument, spec.selector, spec.kind, panel);
                if (!card) return null;
                const holder = document.createElement('div'); holder.innerHTML = card.html;
                const title = holder.querySelector('h2');
                if (title) title.textContent += ' · ' + id;
                cards.push({...card, html: holder.firstElementChild.outerHTML});
            }
            return cards;
        } finally {
            send(null);
        }
    }
    // V2.672: a Charges plot is redrawn by the chart engine itself (in the hidden copy) at 1/STAGE_SCALE of its size on the slide, then shown
    // STAGE_SCALE times larger. The engine lays out its axis numbers and value labels for 10-14px text, so text drawn that small and enlarged
    // lands at 20px or more WITHOUT overlapping and without being cut at the axis (the old way raised the text size at the small size, which
    // is what overlapped the labels and cut the axis numbers). Plot room is what the title, subtitle, legend and notes leave on the 1000px stage.
    // The engine leaves about 40px (80 on the slide) of empty drawing below the axis labels. The target is therefore the bottom of the VISIBLE
    // drawing (its ink box, measured on the engine's own SVG), not of the SVG: fit() crops the empty strip, so the chart itself reaches the notes.
    const STAGE_SCALE = 2.05, PLOT_ROOM = 670;
    function covPlotScale(panel) {
        const win=panel.ownerDocument.defaultView;
        const fonts=[...panel.querySelectorAll('.cov-plot-section > svg text')]
            .filter(node=>node.textContent.trim()).map(node=>parseFloat(win.getComputedStyle(node).fontSize)).filter(size=>size>0);
        // Leave room for the measured final fit without dropping below 20px.
        return Math.max(STAGE_SCALE,24/Math.min(11,...fonts));
    }
    // The drawing's box (getBBox) is larger than what is really painted (text boxes include line spacing), so the visible bottom is measured on
    // the pixels: the SVG is drawn on a canvas at its own size and the lowest painted row is taken. The result (in the SVG's own units) is
    // stored on the SVG as data-ar-ink-bottom, which travels with the copied card to the slide.
    // V2.657: the Adjustment charts style their SVG with dashboard CSS classes, which an SVG drawn as an image does not have (so the 3D floor
    // turned solid black, grid lines vanished and text fell back to 16px and overlapped). The final look of every node is written on the copy.
    // V2.674: shared by the slide builder and by the hidden-copy measuring (paintedBottom), so both see the same picture.
    const FROZEN_PAINT = ['fill', 'fill-opacity', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-dasharray', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'paint-order'];
    const FROZEN_TEXT = ['font-family', 'font-size', 'font-weight', 'font-style', 'letter-spacing', 'text-anchor', 'dominant-baseline', 'font-variant-numeric'];
    function freezeSvg(source, copy) {
        const view = source.ownerDocument.defaultView || window;
        const from = [...source.querySelectorAll('*')], to = [...copy.querySelectorAll('*')];
        if (from.length !== to.length) return;
        from.forEach((node, index) => {
            const name = node.tagName.toLowerCase();
            if (['title', 'desc', 'defs', 'style'].includes(name)) return;
            const css = view.getComputedStyle(node), style = to[index].style;
            const apply = property => { const value = css.getPropertyValue(property); if (value && !value.includes('url(')) style.setProperty(property, value); };
            FROZEN_PAINT.forEach(apply);
            if (name === 'text' || name === 'tspan') FROZEN_TEXT.forEach(apply);
        });
    }
    async function paintedBottom(svg, frozen) {
        const view = svg.viewBox && svg.viewBox.baseVal, win = svg.ownerDocument.defaultView;
        if (!view || !(view.width > 0) || !(view.height > 0)) return null;
        const copy = svg.cloneNode(true);
        if (frozen) { try { freezeSvg(svg, copy); } catch (_) { /* measured unstyled */ } }
        copy.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        copy.setAttribute('width', String(view.width)); copy.setAttribute('height', String(view.height));
        const image = new win.Image();
        image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new win.XMLSerializer().serializeToString(copy));
        try { await image.decode(); } catch (_) { return null; }
        const canvas = svg.ownerDocument.createElement('canvas');
        canvas.width = Math.ceil(view.width); canvas.height = Math.ceil(view.height);
        const context = canvas.getContext('2d', {willReadFrequently: true});
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
        for (let row = canvas.height - 1; row >= 0; row--) {
            for (let column = 0; column < canvas.width; column++) if (pixels[(row * canvas.width + column) * 4 + 3] > 40) return (row + 1) * view.height / canvas.height + view.y;
        }
        return null;
    }
    const inkBox = svg => {
        const view = svg.viewBox && svg.viewBox.baseVal, box = svg.getBBox(), height = svg.getBoundingClientRect().height;
        return (box.y + box.height) * (view && view.height ? height / view.height : 1);
    };
    // What the card keeps besides the plots on a 1000px slide: the notes under the chart and a ranking caption (#1-#9) each take a line or two.
    const shown = node => Boolean(node) && node.getBoundingClientRect().height > 0;
    const roomTaken = (panel, dual) => (shown(panel.querySelector('.charges-basis')) ? (dual ? 60 : 40) : 0) + (panel.querySelector('.cov-rank-caption') ? 45 : 0);
    // Lowest painted row of all plots of the card, in CSS px; each plot also remembers its own (data-ar-ink-bottom).
    async function lowestInk(panel) {
        let lowest = 0;
        for (const svg of panel.querySelectorAll('.cov-plot-section > svg')) {
            const bottom = await paintedBottom(svg);
            if (bottom === null) { lowest = Math.max(lowest, inkBox(svg)); continue; }
            svg.setAttribute('data-ar-ink-bottom', String(bottom));
            const view = svg.viewBox.baseVal;
            lowest = Math.max(lowest, bottom * svg.getBoundingClientRect().height / view.height);
        }
        return lowest;
    }
    async function fitCov(panel, settle, sleep) {
        const doc = panel.ownerDocument;
        const plots = [...panel.querySelectorAll('.cov-plot-section > svg')];
        if (!plots.length || plots.length > 2 || panel.querySelector('.cov-plot-scroll,.cov-category-gauges,.cov-rank-section')) return false;
        const dual = plots.length === 2;
        if (dual && plots[0].parentElement.parentElement !== plots[1].parentElement.parentElement) return false;
        // One plot uses the full stage width; Amount and Records sit side by side, half each. With more than 16 names / periods along the axis a half-width
        // plot cannot keep them apart (they would run into each other), so each metric gets its own full-width slide instead (the smallest split that works).
        const ticks = plots[0].querySelectorAll('[data-cov-period-tick]').length;
        const apart = dual;
        const scale=covPlotScale(panel);
        const wantWidth = (dual && !apart ? 870 : 1760) / scale, taken = roomTaken(panel, dual && !apart);
        const setWidth = widenCard(panel, 900);
        await settle(panel);
        const pad = 900 - panel.querySelector('.cov-plot-section > svg').getBoundingClientRect().width;
        const style = doc.createElement('style');
        doc.head.append(style);
        panel.setAttribute('data-ar-fit', '1');
        // Many repeats of the attribute make this rule win over the dashboard's own min-height rules for the plot.
        const rule = height => '[data-ar-fit][data-ar-fit][data-ar-fit][data-ar-fit][data-ar-fit] .cov-plot-section > svg{height:' + Math.round(height) + 'px;min-height:0;max-height:none;}';
        let height = (PLOT_ROOM - taken) / scale + 40;
        for (let pass = 0; pass < 4; pass++) {
            style.textContent = rule(height);
            // The engine reads the plot's CSS height only when the card width changes, so the width is nudged to make it redraw.
            setWidth(Math.round(wantWidth + pad) + 6); await sleep(80);
            setWidth(Math.round(wantWidth + pad)); await sleep(120);
            await settle(panel);
            // Value labels that need extra lanes, and the empty margin under the axis labels, change how far down the visible drawing reaches.
            // Names turned 45 degrees (long group names) reach further down than the drawing's box says, so they get a little more room.
            const turned = panel.querySelector('.cov-plot-section > svg text[transform*="rotate"]') ? 30 : 0;
            const miss = (PLOT_ROOM - taken - turned) / scale - await lowestInk(panel);
            if (Math.abs(miss) <= 5) break;
            height = Math.max(120, height + miss);
        }
        return {apart};
    }
    // V2.672: a Charges ranking (Area / H.O, Branch / Section: rows of #1-#10 ...). The chart engine draws one balanced slice per slide
    // ({rank:{from,to,perRow}}): the groups are shared EVENLY over the slides (13 groups on 7 slides = 2,2,2,2,2,2,1 is the best split, never 10 + 3),
    // with the bar spacing of the dashboard row, and every slice keeps the axis of the whole list. Amount and Records (Both) sit side by side.
    async function sliceRank(panel, spec, settle, sleep, nextFrame) {
        const win = panel.ownerDocument.defaultView, doc = panel.ownerDocument;
        const root = panel.querySelector('[data-cov-chart]');
        let info = null;
        try { info = JSON.parse(root?.dataset.covRank || 'null'); } catch (_) { info = null; }
        if (!root || !info || !(info.total > 0) || !(info.perRow > 0)) return null;
        const dual = Number(info.metrics) === 2;
        const scale=covPlotScale(panel);
        const dashboardWidth = panel.querySelector('.cov-plot-section > svg')?.getBoundingClientRect().width || 1150;
        const wantWidth = 1760 / scale;
        // Same bar spacing as on the dashboard: the row holds as many groups as its width allows at the dashboard's density.
        const perRow = Math.max(1, Math.round(info.perRow * wantWidth / dashboardWidth));
        const count = Math.ceil(info.total / perRow), base = Math.floor(info.total / count), extra = info.total % count;
        const send = detail => panel.dispatchEvent(new win.CustomEvent('cov:report-view', {detail}));
        // The caption (#1-#7) and, with Both, the plot titles take room above the plots.
        const wantInk = (PLOT_ROOM - (dual ? 130 : 70)) / scale;
        try {
            const setWidth = widenCard(panel, 900);
            await settle(panel);
            const pad = 900 - panel.querySelector('.cov-plot-section > svg').getBoundingClientRect().width;
            const style = doc.createElement('style');
            doc.head.append(style);
            panel.setAttribute('data-ar-fit', '1');
            let height = wantInk + 40;
            const rule = () => { style.textContent = '[data-ar-fit][data-ar-fit][data-ar-fit][data-ar-fit][data-ar-fit] .cov-plot-section > svg{height:' + Math.round(height) + 'px;min-height:0;max-height:none;}'; };
            rule();
            setWidth(Math.round(wantWidth + pad));
            const cards = [];
            let from = 0;
            for (let index = 0; index < count; index++) {
                const to = from + base + (index < extra ? 1 : 0);
                // One row per slide: the slice is exactly one row of the ranking. A slice is drawn again when its visible drawing misses the
                // target (value labels that need extra lanes), and the next slices start from the corrected height.
                for (let pass = 0; pass < 3; pass++) {
                    send({rank: {from, to, perRow: to - from}});
                    await nextFrame(); await nextFrame(); await sleep(120);
                    await settle(panel);
                    const turned = panel.querySelector('.cov-plot-section > svg text[transform*="rotate"]') ? 30 : 0;
                    const miss = wantInk - turned / scale - await lowestInk(panel);
                    if (Math.abs(miss) <= 5) break;
                    height = Math.max(100, height + miss);
                    rule();
                }
                const card = liveCard(doc, spec.selector, spec.kind, panel);
                if (!card) return null;
                cards.push({...card, rank: true, dual, metricsApart:dual});
                from = to;
            }
            return cards;
        } finally {
            send(null);
        }
    }
    // V2.674: an Adjustment Bar / Line chart is drawn by the chart engine itself (hidden copy of the page) at 1/ADJ scale of its size on the slide and
    // shown ADJ times larger, exactly like the Charges plots (V2.672): text drawn at its own 9-12px lands at 20px or more on the slide WITHOUT being
    // pushed up to 20px first (that is what made the names run into each other). The groups are shared evenly over the slides (79 groups on 7 slides =
    // 12, 11, 11, ... never 14 + 14 + ... + 9), every slice keeps the axis and shares of the whole list, and the plot height is what the slide leaves
    // after the title, legend, aligned value rows and note (measured from the same text, at the sizes the slide uses).
    const ADJ_INNER = 1758, ADJ_SCALE_MAX = 2.6, ADJ_TEXT_MIN = 20.1, ADJ_BOTTOM = 1018, ADJ_TOP = 168;
    // How many lines `text` takes at `size` px over `width` px (bold sans-serif is about 0.56em per character).
    const adjLines = (text, size, width = ADJ_INNER) => Math.max(1, Math.ceil(String(text || '').replace(/\s+/g, ' ').trim().length * size * 0.56 / width));
    // Height the plot image may take on the slide: from under the legend to above the value rows and the note (slide px).
    function adjImageRoom(panel, apart, per, scale, level = 0) {
        const text = selector => (panel.querySelector(selector)?.textContent || '');
        const head = (adjLines(text('.panel-head h2'), 44) - 1) * 51 + (adjLines(text('.panel-head .sub'), 24) - 1) * 31;
        const legend = text('[data-aov-legend]').trim() ? 41 + (adjLines(text('[data-aov-legend]'), 22) - 1) * 34 : 0;
        // A year drawn apart sits in its own block: a heading line (22px text) and the block's padding come before the plot.
        const top = ADJ_TOP + head + legend + 12 + (apart ? 44 : 0);
        // V2.675: the value rows are laid out by fit() at a known height (one 29px line + padding per line), so this is exact, not an estimate.
        const shown = [...panel.querySelectorAll('[data-aov-rows] .aov-values-cell')].filter(cell => cell.querySelector('small')).map(cell => [cell.querySelector('strong')?.textContent || '', cell.querySelector('small').textContent]);
        const family = (panel.ownerDocument.defaultView || window).getComputedStyle(panel).fontFamily;
        // The cell of a slide holds one slice (per groups) of the chart width minus the label column and the right margin (about 126 drawing px).
        const oneLine = shown.length > 0 && window.ORDESKReportStage.aovOneLineFits(shown, (ADJ_INNER - 126 * scale) / Math.max(1, per) * 0.94, family, level);
        const rows = window.ORDESKReportStage.aovRowsHeight([...panel.querySelectorAll('[data-aov-rows] .aov-values-row')].map(row => {
            const cell = row.querySelector('.aov-values-cell');
            return cell && cell.querySelector('small') && !oneLine ? 2 : 1;
        }), level);
        const note = text('.adjustment-summary-key').trim() ? 28 * adjLines(adjNote(text('.adjustment-summary-key')), 20) : 0;
        return {top, rowsPx: rows, room: ADJ_BOTTOM - top - rows - note - 22};
    }
    // The dashboard note for long lists points at its scrolling list; a slide has no scrolling.
    const adjNote = text => text.replace(/\s*Many locations: use the scrolling Horizontal Bar list\./, '').trim();
    async function sliceChart(panel, spec, nextFrame, settle, sleep) {
        const skip = step => { console.info('[ORDESK report] adjustment chart ' + (panel.dataset.aovWidget || '') + ' not sliced (step ' + step + ')'); return null; };
        const win = panel.ownerDocument.defaultView;
        // Years compared / separate arrive from their own requests; the first drawing says 'Loading each year separately' until they are there.
        for (let wait = 0; wait < 200 && /Loading each year/.test(panel.querySelector('[data-aov-legend]')?.textContent || ''); wait++) await sleep(150);
        const mount = panel.querySelector('[data-aov-rows]');
        if (!mount || !['bar', 'line'].includes(panel.dataset.aovChartType)) return skip(1);
        // V2.674: years drawn apart (Separate) = one slide (or one set of slides) per year, each year drawn alone at full size on the shared scale.
        const years = [...panel.querySelectorAll('.aov-year-block')].map(block => block.dataset.year).filter(Boolean);
        if (panel.querySelector('.aov-years') ? years.length < 2 || mount.querySelectorAll('svg.aov-plot').length !== years.length : mount.querySelectorAll('svg.aov-plot').length !== 1) return skip(2);
        const cells = () => (mount.querySelector('.aov-year-block') || mount).querySelectorAll('.aov-values-row:first-child .aov-values-cell').length;
        const groups = cells();
        if (groups < 1) return skip(3);
        let year = years[0] || '';
        const send = detail => (panel.dispatchEvent(new win.CustomEvent('aov:report-view', {detail: detail && year ? {...detail, year} : detail})));
        const frame = async () => { await nextFrame(); await nextFrame(); };
        const plot = () => mount.querySelector('svg.aov-plot');
        const smallest = () => Math.min(...[...(plot() ? plot().querySelectorAll('text') : [])].map(node => parseFloat(win.getComputedStyle(node).fontSize)).filter(size => size > 0), 99);
        const rangeOf = (count, index) => { const base = Math.floor(groups / count), extra = groups % count, from = index * base + Math.min(index, extra); return {from, to: from + base + (index < extra ? 1 : 0)}; };
        try {
            const setWidth = widenCard(panel, 900);
            await frame();
            // Two groups first: the whole list drawn as it is (79 locations) is far wider than the card, and even 8 groups of 8 bars (quarters x years) are wider
            // than the 900px card, which made the measured card padding negative and the drawing about 25% larger on the slide than planned (V2.675).
            send({from: 0, to: Math.min(groups, 2), height: 0}); await frame();
            for (let wait = 0; wait < 200 && /Loading each year/.test(panel.querySelector('[data-aov-legend]')?.textContent || ''); wait++) { await sleep(150); send({from: 0, to: Math.min(groups, 2), height: 0}); await frame(); }
            // What a year block takes from the card width (its own padding and border) is the same on the slide, so it is not part of the drawing.
            const inner = plot().getBoundingClientRect().width, extra = years.length ? mount.getBoundingClientRect().width - inner : 0;
            const pad = 900 - inner;
            // V2.676b: the widest exact number of the whole list (bold, at the value-row size). A slide never holds more groups than its cells can show that
            // number on ONE line (before, 14 groups of 437,779.5 broke into two lines, the rows grew and ran into the footnote).
            send(null); await frame();
            const numberFont = win.getComputedStyle(panel).fontFamily, numberContext = document.createElement('canvas').getContext('2d');
            numberContext.font = '700 ' + window.ORDESKReportStage.AOV_ROWS[0].strong + 'px ' + numberFont;
            const numberPx = Math.max(0, ...[...mount.querySelectorAll('.aov-values-cell strong')].map(node => numberContext.measureText(node.textContent.trim()).width));
            send({from: 0, to: Math.min(groups, 2), height: 0}); await frame();
            let room = adjImageRoom(panel, years.length > 0, Math.ceil(groups / 2), 2.2);
            let scale = 2.2, count = 1, planned = 0, per = 1;
            // The smallest scale at which the smallest text of the WHOLE list still lands on 20px or more (a smaller scale = a wider drawing = more room
            // for names and numbers). The drawn width decides how many groups fit and whether names wrap, so each candidate is measured, not guessed.
            for (const candidate of [1.9, 2, 2.1, 2.2, 2.25, 2.3, 2.4, 2.5, ADJ_SCALE_MAX]) {
                scale = candidate;
                setWidth(Math.round((ADJ_INNER - extra) / scale + pad));
                await frame();
                // As many groups as the drawn width holds without the engine falling back to sideways scrolling.
                per = Math.min(groups, 16);
                for (; per > 1; per--) {
                    send({from: 0, to: per, height: planned, scale});
                    await frame();
                    if (!plot().style.width) break;
                }
                per = Math.max(1, Math.min(per, Math.floor((ADJ_INNER - 126 * scale) * 0.94 / (numberPx + 16))));
                count = Math.ceil(groups / per);
                let least = 99;
                for (let index = 0; index < count; index++) {
                    const {from, to} = rangeOf(count, index);
                    send({from, to, height: planned, scale});
                    await frame();
                    least = Math.min(least, smallest());
                }
                if (least * scale >= ADJ_TEXT_MIN || candidate === ADJ_SCALE_MAX) {
                    console.info('[ORDESK report] adjustment chart ' + (panel.dataset.aovWidget || '') + ': scale ' + scale + ', ' + per + ' per slide, ' + count + ' slide(s), smallest text ' + least + 'px, svg ' + Math.round(plot() ? plot().viewBox.baseVal.width : 0) + 'px (card ' + Math.round((ADJ_INNER - extra) / scale + pad) + ', pad ' + Math.round(pad) + ', extra ' + Math.round(extra) + ')');
                    break;
                }
            }
            // Plot height: the room under the legend, less what the engine adds around the plot (names, value lanes, 3D depth) in the tallest slice,
            // then corrected on the pixels: the lowest PAINTED row of the tallest slice (axis names included) must end where the room ends.
            let target = room.room / scale - 6;
            // The engine's own extras (value lanes of three or more series, 3D depth) do not move in step with the plot height, so the height is corrected a
            // few times; the last height whose lowest painted row is inside the room is the one used (a drawing is never allowed to run past the room).
            // V2.676: one slide per card is the goal (a dashboard card is one slide), so the value rows are tightened first (three row styles, never under the
            // 20px floor) and the chart gets everything the rows leave. Only when even the tightest rows leave bars shorter than MIN_BARS slide px, the groups
            // are shared EVENLY over one more slide (6 + 6 months), measured again, until the bars are tall enough. COMFORT: a looser row style is kept while the
            // bars are still at least this tall, so nothing is tightened for no reason.
            const plotPx = result => result ? (result.height - 106) * scale : 0;
            const MIN_BARS = 120, COMFORT = 300;
            // What the engine adds around a plot of height 0 (names, value lanes, 3D depth) in the tallest of the slices of this count; one send per slice.
            const extrasMemo = new Map(), cutMemo = new Map();
            // The names the dashboard itself ends with an ellipsis (4 lines, on a dashboard card about 1250px wide): a slide may cut that many, no more.
            let dashTicks = 0;
            const dashCut = Number(await (async () => { setWidth(1250); send(null); await frame(); const ticks = [...mount.querySelectorAll('svg.aov-plot text.aov-tick')]; dashTicks = ticks.length; setWidth(Math.round((ADJ_INNER - extra) / scale + pad)); await frame(); return ticks.filter(node => /…$/.test([...node.childNodes].filter(child => child.nodeType === 3).map(child => child.textContent).join(''))).length; })()) || 0;
            // The value lanes above the bars depend on how tall the bars are, so the extras are measured at the plot height they will really get (height 0 =
            // the dashboard's 320).
            const extrasFor = async (slices, at = 0) => {
                const key = slices + '|' + at;
                if (extrasMemo.has(key)) return extrasMemo.get(key);
                let extras = 0, cut = 0;
                for (let index = 0; index < slices; index++) {
                    const {from, to} = rangeOf(slices, index);
                    send({from, to, height: at, scale});
                    await frame();
                    extras = Math.max(extras, plot().viewBox.baseVal.height - (at || 320));
                    cut += Number(plot().getAttribute('data-aov-cut')) || 0;
                }
                extrasMemo.set(key, extras);
                cutMemo.set(slices, cut);
                return extras;
            };
            // V2.676: when the value rows of a card are so many (quarters x years x metrics: 16 to 36 rows of 20px text) that no chart is left beside them, the
            // rows go to their own slide under the chart's slide ("rows apart"): the chart slide gets all the room, the rows slide shows the very same rows
            // (same columns, same numbers and percents), so nothing of the dashboard card is dropped and no chart is crushed to a strip.
            let apart = false;
            const roomOf = (slices, level) => {
                const r = adjImageRoom(panel, years.length > 0, Math.ceil(groups / slices), scale, level);
                return apart ? {...r, room: r.room + r.rowsPx, rowsPx: 0} : r;
            };
            const heightFor = async level => {
                // The value rows (one line or two) depend on how many groups one slide holds and on the row style, so the room is measured for each.
                room = roomOf(count, level);
                target = room.room / scale - 6;
                const extras = await extrasFor(count);
                let height = Math.max(110, Math.round(room.room / scale - extras)), ink = 0, best = null;
                for (let pass = 0; pass < 7; pass++) {
                    ink = 0;
                    for (let index = 0; index < count; index++) {
                        const {from, to} = rangeOf(count, index);
                        send({from, to, height, scale});
                        await frame();
                        ink = Math.max(ink, await paintedBottom(plot(), true) || plot().viewBox.baseVal.height);
                    }
                    if (ink <= target + 1 && (!best || height > best.height)) best = {height, ink};
                    if (Math.abs(target - ink) <= 4 || height <= 90) break;
                    height = Math.max(90, Math.round(height + target - ink));
                }
                return best && {...best, level, rows: room.rowsPx, room: room.room};
            };
            // The loosest row style whose chart is comfortable; otherwise the style that gives the tallest bars.
            const bestRows = async () => {
                let pick = null;
                for (let level = 0; level < window.ORDESKReportStage.AOV_ROWS.length; level++) {
                    const fit = await heightFor(level);
                    if (fit && (!pick || plotPx(fit) > plotPx(pick))) pick = fit;
                    if (fit && plotPx(fit) >= COMFORT) break;
                }
                return pick;
            };
            // How many slides: the tallest bars a count can give are estimated from the engine's own extras (cheap: one send per slice) with the tightest rows;
            // the smallest count whose bars reach MIN_BARS wins. When none does (a chart with nine value rows or very long names), counts are tried while they still
            // gain height, and the smallest one within 7% of the best is kept: never a slide per group for a few pixels.
            const baseCount = count;
            const tightest = window.ORDESKReportStage.AOV_ROWS.length - 1;
            const estimate = async slices => {
                const r = roomOf(slices, tightest);
                const first = await extrasFor(slices);
                const at = Math.max(110, Math.round(r.room / scale - first));
                const extras = await extrasFor(slices, at);
                // The drawing's box is a little taller than what is painted (the margin under the names); the pixel correction in heightFor hands that slack to the
                // bars, so it is measured once on the first slice and counted here too.
                const {from, to} = rangeOf(slices, 0);
                send({from, to, height: at, scale});
                await frame();
                const box = plot().viewBox.baseVal.height, slack = Math.max(0, box - (await paintedBottom(plot(), true) || box));
                return (r.room / scale - extras + slack - 106) * scale;
            };
            // A slide whose groups are too narrow for their names (a name would end with an ellipsis, which the engine reports in data-aov-cut) is not accepted
            // either: the names of the dashboard are written in full on the slide.
            console.info('[ORDESK report] adjustment chart ' + (panel.dataset.aovWidget || '') + ': the dashboard cuts ' + dashCut + ' of ' + dashTicks + ' name line(s) with an ellipsis');
            const search = async () => {
                const tried = [];
                let ok = false;
                count = baseCount;
                for (let step = 0; ; step++) {
                    const bars = await estimate(count), cut = (cutMemo.get(count) || 0) > dashCut;
                    tried.push({count, bars, cut});
                    console.info('[ORDESK report] adjustment chart ' + (panel.dataset.aovWidget || '') + (apart ? ' (rows apart)' : '') + ' try ' + count + ' slide(s): bars about ' + Math.round(bars) + 'px' + (cut ? ', a name would be cut' : ''));
                    if (bars >= MIN_BARS && !cut) { ok = true; break; }
                    const clean = tried.filter(entry => !entry.cut), pool = clean.length ? clean : tried;
                    const top = Math.max(...pool.map(entry => entry.bars));
                    const stalled = !cut && tried.length >= 3 && top <= tried[tried.length - 3].bars * 1.04;
                    if (count >= groups || count >= baseCount * 3 || step >= 14 || stalled) { const pick = pool.find(entry => entry.bars >= top * 0.93) || pool[pool.length - 1]; count = pick.count; break; }
                    count = step < 3 ? count + 1 : Math.min(groups, count + Math.max(1, Math.ceil(count * 0.25)));
                }
                const last = tried.find(entry => entry.count === count) || tried[tried.length - 1];
                return {count, ok, bars: last.bars};
            };
            // Rows beside the chart first. Rows apart only when that cannot give a real chart, or needs at least four slides where rows apart need half as many.
            let chosen = await search();
            if (!chosen.ok || chosen.count >= 4) {
                apart = true;
                const other = await search();
                const better = !chosen.ok ? (other.ok || other.bars > chosen.bars) : (other.ok && 2 * other.count < chosen.count);
                if (better) chosen = other; else { apart = false; chosen = {...chosen}; }
                count = chosen.count;
            }
            let ink = 0, fitted = await bestRows();
            console.info('[ORDESK report] adjustment chart ' + (panel.dataset.aovWidget || '') + ': ' + count + ' slide(s) (width allows ' + baseCount + '), bars ' + Math.round(plotPx(fitted)) + 'px (minimum ' + MIN_BARS + 'px), row style ' + (fitted ? fitted.level : '-') + ', room ' + Math.round(fitted ? fitted.room : 0) + 'px, drawing ' + (fitted ? Math.round(fitted.ink * scale) : 0) + 'px, rows ' + (fitted ? fitted.rows : 0) + 'px');
            if (fitted) { planned = fitted.height; ink = fitted.ink; } else { planned = 90; ink = target; }
            const rowStyle = fitted ? fitted.level : 0;
            const cards = [];
            for (const label of years.length ? years : ['']) {
                year = label;
                for (let index = 0; index < count; index++) {
                    const {from, to} = rangeOf(count, index);
                    send({from, to, height: planned, scale});
                    await frame();
                    if (cells() !== to - from) return skip(4);
                    // Every slice is cut at the same row (the lowest painted one of all), so the pictures of one chart have the same height.
                    plot().setAttribute('data-ar-ink-bottom', String(ink));
                    if (index === 0) console.info('[ORDESK report] adjustment chart ' + (panel.dataset.aovWidget || '') + ' first slice: planned ' + planned + ', ink ' + Math.round(ink) + ', viewBox ' + Math.round(plot().viewBox.baseVal.width) + 'x' + Math.round(plot().viewBox.baseVal.height) + ', scale ' + scale + ', count ' + count + ', card width ' + Math.round(mount.getBoundingClientRect().width));
                    const card = liveCard(panel.ownerDocument, spec.selector, spec.kind, panel);
                    plot().removeAttribute('data-ar-ink-bottom');
                    if (!card) return skip(5);
                    if (apart) {
                        const parse = html => { const holder = panel.ownerDocument.createElement('div'); holder.innerHTML = html; return holder; };
                        const chart = parse(card.html);
                        chart.querySelectorAll('.aov-values').forEach(node => node.remove());
                        cards.push({...card, html: chart.firstElementChild.outerHTML, aovScale: scale, aovRows: 0});
                        const rows = parse(card.html);
                        rows.querySelectorAll('svg.aov-plot').forEach(node => node.remove());
                        // The label column and the right margin were drawn for the small plot; the slide shows them scale times larger, like alignAovRows does under a chart.
                        rows.querySelectorAll('.aov-values-row').forEach(row => { const left = parseFloat(row.style.gridTemplateColumns) || 0; if (left > 0) row.style.setProperty('grid-template-columns', row.style.gridTemplateColumns.replace(/^[\d.]+px/, (left * scale).toFixed(1) + 'px'), 'important'); });
                        rows.querySelectorAll('.aov-values').forEach(wrap => { wrap.style.setProperty('padding-right', ((parseFloat(wrap.style.paddingRight) || 0) * scale).toFixed(1) + 'px', 'important'); wrap.style.setProperty('width', '100%', 'important'); });
                        cards.push({...card, html: rows.firstElementChild.outerHTML, aovScale: scale, aovRows: 0, aovRowsOnly: true});
                    } else cards.push({...card, aovScale: scale, aovRows: rowStyle});
                }
            }
            return cards;
        } finally {
            send(null);
        }
    }
    // V2.650: the KPI strip, Charges Trend, Category Breakdown and SW / Ocampos cards are copied from the live dashboard (same SVG, 3D, labels,
    // colors, peso), so the slide is the card the user sees. A card falls back to the report renderer only when the dialog changed its settings.
    function liveCard(root, selector, kind, element) {
        const doc = root.nodeType === 9 ? root : root.ownerDocument, win = doc.defaultView || window;
        const found = element || root.querySelector(selector);
        const panel = element || (kind === 'kpi' ? found : found?.closest('section'));
        if (!panel || panel.hidden || panel.classList.contains('dash-widget-hidden') || win.getComputedStyle(panel).display === 'none') return null;
        const rect = panel.getBoundingClientRect();
        if (rect.width < 80 || rect.height < 40) return null;
        const clone = panel.cloneNode(true);
        window.ORDESKReportStage.keepTableLabels(clone);
        clone.querySelectorAll('.cov-head-actions, details, button, input, select, textarea, form, script, noscript, [data-cov-options-ui], .view-all, .kpi-peso-switch, .kpi-peso-segment, [data-kpi-peso-btn], .cov-legend-note').forEach(element => element.remove());
        clone.querySelectorAll('[id]').forEach(element => element.removeAttribute('id'));
        const chain = [];
        for (let element = panel.parentElement; element && element !== doc.body && element !== doc.documentElement; element = element.parentElement) {
            chain.unshift({width: Math.round(element.getBoundingClientRect().width), tag: element.tagName.toLowerCase(), cls: String(element.getAttribute('class') || ''), data: Object.fromEntries([...element.attributes].filter(attribute => /^data-(workspace|report-module|dash)/.test(attribute.name)).map(attribute => [attribute.name, attribute.value]))});
        }
        const vars = {};
        const computed = win.getComputedStyle(panel);
        for (const property of computed) if (property.startsWith('--')) vars[property] = computed.getPropertyValue(property);
        return {html: clone.outerHTML, width: Math.round(rect.width), chain, vars, kind};
    }
    function liveCards(root, charts, settings, parts=[]) {
        const live = {kpi: {selector: '.approved-kpi-panel, [data-cov-kpis]', kind: 'kpi'}};
        const selectors = {trend:['[data-cov-id^="summary-"]'], category:['[data-cov-id="categories"]'], business:['[data-cov-id="business-groups"]'],
            summary:['[data-cov-id="detail-summary"]', 'trends'], area:['[data-cov-id="areas"]', 'branch_company'], branch:['[data-cov-id="branches"]', 'branch_company']};
        Object.entries(selectors).forEach(([key, [selector, workspace]]) => {
            live[key] = {selector, kind: 'chart', workspace, noActivity:parts.find(part=>part.key===key)?.noActivity, noSelection:parts.find(part=>part.key===key)?.noSelection, covSettings:copy(charts[key]), covGraph:copy(parts.find(part=>part.key===key)?.graphChoices || null), fit: ['trend', 'business', 'summary'].includes(key) ? 'cov' : ['area', 'branch'].includes(key) ? 'rank' : key === 'category' ? 'years' : undefined};
        });
        return live;
    }
    function snapshot(root, context, settings) {
        kpiPesoLive = readKpiPeso(root);
        const panels = sources(root);
        const required = ['kpi','trend','category','company_kpi','business','summary','branch','area'];
        const allowed = new Set(context.sections.map(section => section.id));
        if (panels.length !== required.length || required.some(key => panels.filter(panel => panel.dataset.auditPart === key).length !== 1)
            || panels.some(panel => !allowed.has(panel.dataset.reportSectionId))) {
            throw new Error('Report data is incomplete. Upload the latest audit_dashboard.php and helpers/charges_audit_report.php, then reload the dashboard.');
        }
        const parts = panels.map(panel => ({id:panel.dataset.reportSectionId, ...JSON.parse(panel.dataset.auditModel)}));
        const series = parts[0].series;
        const charts = copy(settings || overviewSettings(root));
        // Excel number format: no peso sign only when the KPI strip and every chart have it OFF.
        const workbookPesoOff = kpiPesoLive === 'off' && Object.values(charts).every(item => item.peso === 'off');
        const trendPart = parts.find(part => part.key === 'trend');
        const summaryPart = parts.find(part => part.key === 'summary');
        parts.forEach(part=>{
            if(!part.graphChoices||!charts[part.key])return;
            const choice=window.ORDESKChargesGraphChoices.resolve(part.graphChoices,charts[part.key]);
            part.baseRows=choice.rows;
            part.series=choice.series || series;
            const ordered=sortedRows({...part,rows:choice.rows},charts[part.key]);
            // V2.676b: same rule as the dashboard. An explicit empty selection = no rows, said in words (part.noSelection); a selection matching none of the
            // groups (stale names) = the default; otherwise the chosen groups.
            const picked=charts[part.key].selectedGroups,chosen=Array.isArray(picked)&&picked.length?ordered.filter(row=>picked.includes(row.label)):[];
            part.noSelection=Array.isArray(picked)&&picked.length===0;
            part.rows=part.noSelection ? []
                : chosen.length ? chosen
                : ['branch','area'].includes(part.key) && charts[part.key].type === 'line'
                    ? ordered.slice(0,3) : ordered;
            part.title+=' · '+choice.caption;
        });
        // V2.679: workbook rows follow the same pivot filters and stable header order.
        parts.forEach(part=>{
            const setting=charts[part.key];
            if(setting?.type!=='table' || !part.series?.some(item=>item.position))return;
            const years=[...new Set(part.series.map(item=>item.yearId))];
            part.metricRows={};
            for(const metric of metricsFor(setting)) {
                const columns=years.flatMap(year=>[
                    ...part.series.filter(item=>item.yearId===year).map(item=>({key:metric+'|p:'+item.id,item})),
                    {key:metric+'|total:'+year,year}
                ]);
                part.metricRows[metric]=window.ORDESKChargesGraphChoices.tableRows(part.rows,columns,setting,(row,column)=>column.item
                    ? value(row,column.item)[metric]
                    : part.series.filter(item=>item.yearId===column.year).reduce((sum,item)=>sum+value(row,item)[metric],0));
            }
            if(setting.metric!=='both')part.rows=part.metricRows[setting.metric];
        });
        const companyPart=parts.find(part=>part.key==='company_kpi');
        parts.forEach(part=>part.noActivity=!part.rows.length || part.rows.every(row=>(part.series || series).every(year=>!Number(value(row,year).amount) && !Number(value(row,year).records))));
        const companyLayout=companyPart?companyCards(companyPart):null;
        if(companyPart?.cards && companyLayout)companyPart.rows=companyLayout.list.map(company=>companyPart.rows.find(row=>row.label===company.name)).filter(Boolean);
        const blocks = parts.flatMap(part => {
            // Both tables can have different column filters and header orders.
            const variants=part.metricRows && charts[part.key].metric==='both'?['amount','records']:[null];
            return variants.map(onlyMetric=>{
            const partSeries=part.series || series;
            const columns = [{key:'label', label:part.key === 'summary' ? 'Period' : part.key === 'company_kpi' ? 'Company' : 'Indicator / Group'}];
            partSeries.forEach(year => {
                if(onlyMetric!=='records')columns.push({key:'amount_' + year.id, label:year.label + ' Amount (PHP)', numeric:true});
                if(onlyMetric!=='amount')columns.push({key:'records_' + year.id, label:year.label + ' Records', numeric:true});
            });
            // V2.687: table workbooks use the same signed totals/share helper as the dashboard.
            if (charts[part.key]?.type === 'table') {
                const setting = charts[part.key], tableRows = onlyMetric ? part.metricRows[onlyMetric] : part.rows;
                const metrics = onlyMetric ? [onlyMetric] : metricsFor(setting), descriptors = [];
                for (const metric of metrics) {
                    for (const year of partSeries) descriptors.push({key: metric + year.id, label: year.label + ' ' + metricName(metric), metric, get: row => value(row, year)[metric]});
                    if (partSeries.some(year => year.position)) {
                        for (const yearId of [...new Set(partSeries.map(year => year.yearId))]) descriptors.push({key: metric + 'total' + yearId, label: 'Total ' + yearId + ' ' + metricName(metric), metric, kind: 'total', get: row => window.ORDESKTableTotals.sum(partSeries.filter(year => year.yearId === yearId).map(year => value(row, year)[metric]))});
                    }
                }
                const table = document.createElement('table'), header = table.createTHead().insertRow();
                [columns[0].label, ...descriptors.map(column => column.label)].forEach(label => { const th = document.createElement('th'); th.textContent = label; header.append(th); });
                const body = table.createTBody();
                tableRows.forEach(row => { const tr = body.insertRow(); for (let i = 0; i <= descriptors.length; i++) tr.insertCell(); });
                const data = window.ORDESKTableTotals.complete(table, {columns: descriptors, rows: tableRows, format: amount => String(amount), display: setting.display, appendTotal: !partSeries.some(year => year.position)});
                return {title: part.title, subtitle: 'Audit Report · applied table filters and totals', ...data};
            }
            if (charts[part.key] && charts[part.key].display !== 'total') metricsFor(charts[part.key]).forEach(metric => partSeries.forEach(year => columns.push({key:metric+'_share_'+year.id,label:year.label+' '+metricName(metric)+' share %',numeric:true,percentage:true})));
            return {title:part.title, subtitle:'Audit Report · selected years and applied filters'+(charts[part.key]?' · '+charts[part.key].type+' · '+charts[part.key].metric+' · '+charts[part.key].display+' · '+charts[part.key].sort+' · Colors: '+JSON.stringify({base:charts[part.key].colors,years:charts[part.key].yearColors,categories:charts[part.key].categoryColors,quarters:charts[part.key].quarterColors})+(['trend','summary'].includes(part.key)?' · '+charts[part.key].period+' · '+charts[part.key].trendData:''):''), display:charts[part.key]?.display || 'total', columns,
                rows:(onlyMetric?part.metricRows[onlyMetric]:part.rows).map(row => {
                    const result = {label:row.label};
                    partSeries.forEach(year => {result['amount_' + year.id] = value(row, year).amount; result['records_' + year.id] = value(row, year).records;});
                    if (charts[part.key] && charts[part.key].display !== 'total') metricsFor(charts[part.key]).forEach(metric => partSeries.forEach(year => result[metric+'_share_'+year.id]=shareOf(part,row,year,metric)));
                    return result;
                }), empty:'No activity matches the selected filters.'};
            }).map((block,index)=>variants[index]?{...block,title:block.title+' · '+metricName(variants[index])}:block);
        });
        if (blocks.reduce((sum, block) => sum + block.rows.length, 0) > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        return {context:{...context, reportLayout:'audit', chartView:'Audit Report', dataScope:'Selected Charges years and applied filters; canonical totals, complete detailed group rows.'},
            blocks, auditParts:parts, series, charts, companyLayout, workbookPesoOff, appliedUrl:location.href, live:liveCards(root, charts, settings,parts), liveRoot:root, visualCards:[]};
    }

    function legend(series) {
        return '<div class="ar-legend">' + series.map((year, index) => '<span><i style="background:' + colors[index % colors.length] + '"></i>' + escape(year.label) + '</span>').join('') + '</div>';
    }
    function kpis(part, series) {
        // V2.648: the same cards as the dashboard (icon tile, label, value, records), one value block per selected year.
        const look = [['total','<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v5c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 11v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5"/>'],
            ['employee','<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M3.5 19c.7-3.3 2.6-5 5.5-5s4.8 1.7 5.5 5M14 15c2.8-.7 5.2.7 6.5 4"/>'],
            ['lost','<path d="m4 8 8-4 8 4-8 4zM4 8v8l8 4 8-4V8M12 12v8"/>'],
            ['sr','<path d="M6 3h9l3 3v15H6zM15 3v4h4M9 11h6M9 15h6"/>'],
            ['account','<path d="M12 3 5 6v5c0 4.5 2.8 7.8 7 10 4.2-2.2 7-5.5 7-10V6zM9 12l2 2 4-4"/>'],
            ['other','<circle cx="6" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="18" cy="12" r="1.5"/>']];
        return '<div class="ar-kpi-cards">' + part.rows.map((row, index) => {
            const tone = look[Math.min(index, look.length - 1)];
            return '<article class="ar-kpi-card ar-kpi-' + tone[0] + '"><span class="ar-kpi-icon"><svg viewBox="0 0 24 24">' + tone[1] + '</svg></span><div><span class="ar-kpi-label">' + escape(row.label) + '</span>' +
                series.map((year, i) => '<div class="ar-kpi-year' + (i ? ' ar-secondary' : '') + '">' + (series.length > 1 ? '<small>' + escape(year.label) + '</small>' : '') + '<strong>' + money.format(value(row, year).amount) + '</strong><span>' + count.format(value(row, year).records) + ' records</span></div>').join('') + '</div></article>';
        }).join('') + '</div>';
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
    function gaugeImage(magnitude, shade, style) {
        // V2.648: same shapes as the dashboard semi-donut: tilted ring, darker extruded copies, light top edge, floor shadow for Deep.
        const st = {tilt:{ry:70, depth:10, floor:false, cy:108}, face:{ry:90, depth:10, floor:false, cy:108}, deep:{ry:70, depth:17, floor:true, cy:100}, flat:{ry:90, depth:0, floor:false, cy:113}}[style] || {ry:90, depth:0, floor:false, cy:113};
        const canvas = document.createElement('canvas');
        canvas.width = 920;
        canvas.height = 520;
        const ctx = canvas.getContext('2d');
        ctx.scale(4, 4);
        ctx.lineWidth = 22;
        ctx.lineCap = 'butt';
        const shadeOf = (hex, factor) => {
            const match = /^#([0-9a-f]{6})$/i.exec(String(hex));
            if (!match) return hex;
            const n = parseInt(match[1], 16);
            return 'rgb(' + [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(c => Math.max(0, Math.min(255, Math.round(factor >= 0 ? c + (255 - c) * factor : c * (1 + factor))))).join(',') + ')';
        };
        const arc = (dy, fraction, color, width) => {
            ctx.strokeStyle = color; ctx.lineWidth = width || 22;
            ctx.beginPath(); ctx.ellipse(115, st.cy + dy, 90, st.ry, 0, Math.PI, Math.PI + fraction * Math.PI); ctx.stroke();
        };
        const fraction = Math.max(0, Math.min(1, magnitude / 100));
        if (st.floor) { ctx.save(); ctx.globalAlpha = .11; ctx.fillStyle = '#000'; ctx.beginPath(); ctx.ellipse(115, st.cy + st.depth + 9, 104, 8, 0, 0, Math.PI * 2); ctx.fill(); ctx.restore(); }
        const copies = Math.ceil(st.depth / 3);
        for (let i = copies; i >= 1; i--) arc(i * 3, 1, '#cdd8e6');
        arc(0, 1, '#e6edf5');
        if (fraction > 0) {
            for (let i = copies; i >= 1; i--) arc(i * 3, fraction, shadeOf(shade, -.3));
            arc(0, fraction, shade);
            if (st.depth) { ctx.save(); ctx.globalAlpha = .9; arc(-9, fraction, shadeOf(shade, .38), 3); ctx.restore(); }
        }
        const url = canvas.toDataURL('image/png');
        canvas.width = 0;
        canvas.height = 0;
        return url;
    }
    function category(part, series) {
        const shadeFor = label => /lost/i.test(label) ? '#df5968' : /^sr/i.test(label) ? '#8056cd'
            : /accountability/i.test(label) ? '#e8b22e' : '#8299b4';
        return '<div class="ar-gauges">' + part.rows.map(row => {
            const base = part.rows.reduce((sum, item) => sum + Math.abs(value(item, series[0]).amount), 0);
            const share = base ? value(row, series[0]).amount / base * 100 : 0;
            const magnitude = Math.min(100, Math.abs(share));
            const description = row.label + ' ' + series[0].label + ' share ' + share.toFixed(1) + '%';
            return '<div><h3>' + escape(row.label) + '</h3><div class="ar-gauge-drawing" role="img" aria-label="' + escape(description) + '"><img src="' + gaugeImage(magnitude, shadeFor(row.label)) + '" width="115" height="63" alt=""><strong>' + share.toFixed(1) + '%</strong></div>' +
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
    /* V2.585: Company KPI Cards report pages. Presents the prepared, filtered company model; no recalculation of financial rules. */
    const cardSettings = {show:null, sort:null, trend:null};
    const CARD_PALETTE = ['#d95b66','#8054cc','#d49c22','#3b70d9','#168a86','#a34e94','#bd6526','#257b80','#78851a','#b4485f','#577342','#794f31','#8197b5'];
    const CARD_YEAR_COLORS = ['#3b70d9','#d49c22','#168a86','#8056cd','#bb557a','#78851a'];
    // V2.637: a year keeps its colour (newest first) whatever order the years are shown in.
    const cardYearRank = (years, year) => Math.max(0, years.map(Number).sort((a, b) => b - a).indexOf(Number(year)));
    const CARD_CATEGORY_COLORS = {EMPLOYEE:'#3b70d9',LOST_PRODUCT:'#d95b66',SR:'#8054cc',ACCOUNTABILITY:'#d49c22',SERVICES:'#168a86',OTHER_CHARGES:'#8197b5'};
    const CARDS_PER_PAGE = 4;
    const sumOf = list => list.reduce((total, item) => total + (Number(item) || 0), 0);
    function compactMoney(amount) {
        if (!pesoOn) return (amount < 0 ? '-' : '') + Math.round(Math.abs(Number(amount) || 0)).toLocaleString('en-PH');
        const abs = Math.abs(Number(amount) || 0), sign = amount < 0 ? '-' : '';
        if (abs >= 1e9) return sign + (pesoOn ? '₱' : '') + (abs / 1e9).toFixed(1) + 'B';
        if (abs >= 1e6) return sign + (pesoOn ? '₱' : '') + (abs / 1e6).toFixed(1) + 'M';
        if (abs >= 1e3) return sign + (pesoOn ? '₱' : '') + (abs / 1e3).toFixed(1) + 'K';
        return sign + (pesoOn ? '₱' : '') + Math.round(abs);
    }
    function cardChoices(model, multi) {
        let saved = {};
        try { saved = JSON.parse((window.ORDESKPrefs||localStorage).getItem('ordesk.companyKpiCards.v1') || '{}'); } catch (_) { /* defaults */ }
        const sorts = ['amount_desc','amount_asc','records_desc','name_asc'].concat(multi ? ['change_desc','change_asc'] : []);
        const show = cardSettings.show || (saved.show === 'active' ? 'active' : 'all');
        let sort = cardSettings.sort || saved.sort;
        if (!sorts.includes(sort)) sort = 'amount_desc';
        let trend = cardSettings.trend || saved.period;
        if (!['monthly','quarterly','off'].includes(trend)) trend = model.defaultPeriod === 'quarterly' ? 'quarterly' : 'monthly';
        return {show, sort, trend};
    }
    function companyCards(part) {
        const model = part.cards || {years:[], periods:{}, companies:[]};
        const years = model.years || [];
        const multi = years.length > 1;
        // V2.635: years can be shown in any order; changes compare the newest year with the one before it.
        const byNewest = years.slice().sort((a, b) => b - a), newestYear = byNewest[0], previousYear = byNewest[1];
        const choice = cardChoices(model, multi);
        const all = (model.companies || []).map(company => ({...company, active:company.records > 0 || Math.abs(company.amount) > 0.004}));
        const absTotal = sumOf(all.map(company => Math.abs(company.amount)));
        all.forEach((company, index) => {
            company.rank = index + 1;
            company.color = CARD_PALETTE[index % CARD_PALETTE.length];
            company.share = absTotal > 0 ? company.amount / absTotal * 100 : 0;
            company.change = null;
            if (multi) {
                const current = company.years[newestYear].amount, previous = company.years[previousYear].amount;
                company.change = {amount:current - previous, percent:Math.abs(previous) > 0.000001 ? (current - previous) / Math.abs(previous) * 100 : null};
            }
        });
        const byName = (a, b) => a.name.localeCompare(b.name, undefined, {numeric:true, sensitivity:'base'});
        const changeOf = company => company.change ? company.change.amount : 0;
        const sorters = {
            amount_desc:(a, b) => (b.amount - a.amount) || (b.records - a.records) || byName(a, b),
            amount_asc:(a, b) => (a.amount - b.amount) || (a.records - b.records) || byName(a, b),
            records_desc:(a, b) => (b.records - a.records) || (b.amount - a.amount) || byName(a, b),
            name_asc:byName,
            change_desc:(a, b) => (changeOf(b) - changeOf(a)) || byName(a, b),
            change_asc:(a, b) => (changeOf(a) - changeOf(b)) || byName(a, b)
        };
        const list = all.filter(company => choice.show === 'all' || company.active).sort(sorters[choice.sort]);
        // V2.673: one page holds up to 15 cards (3 rows of 5, the tallest layout whose cards keep their text apart); more companies are shared
        // evenly over as few pages as possible. The grid picks 3-5 columns by how many cards a page has.
        const perPage = list.length > 15 ? Math.ceil(list.length / Math.ceil(list.length / 15)) : Math.max(1, list.length);
        // With more than 8 cards the mini trend and peak line are left out so every card keeps its 20px text on the single page.
        if (list.length > 8) choice.trend = 'off';
        return {model, years, multi, choice, all, list, perPage, compact: list.length > 8, pageCount:Math.max(1, Math.ceil(list.length / perPage))};
    }
    function cardSpark(company, layout, height) {
        const kind = layout.choice.trend;
        const names = (layout.model.periods || {})[kind] || [];
        if (!names.length) return '';
        const width = 330, scale = 2, canvas = document.createElement('canvas');
        canvas.width = width * scale; canvas.height = height * scale;
        const ctx = canvas.getContext('2d');
        if (!ctx) return '';
        ctx.scale(scale, scale);
        const series = layout.years.map(year => ((company[kind] || {})[year] || []).map(Number));
        const flat = [].concat(...series), min = Math.min(0, ...flat), max = Math.max(0, ...flat), range = (max - min) || 1;
        const y = amount => height - 3 - ((amount - min) / range) * (height - 6);
        const step = width / names.length;
        ctx.strokeStyle = '#dfe7f2'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(0, y(0)); ctx.lineTo(width, y(0)); ctx.stroke();
        if (!layout.multi) {
            const bar = Math.max(3, step * 0.62);
            series[0].forEach((amount, index) => {
                ctx.fillStyle = amount < 0 ? '#c65054' : company.color;
                ctx.fillRect(index * step + (step - bar) / 2, Math.min(y(amount), y(0)), bar, Math.max(1.5, Math.abs(y(amount) - y(0))));
            });
        } else {
            series.forEach((values, index) => {
                ctx.strokeStyle = CARD_YEAR_COLORS[cardYearRank(layout.years, layout.years[index]) % CARD_YEAR_COLORS.length]; ctx.lineWidth = 2.6; ctx.lineJoin = 'round';
                ctx.setLineDash(index ? [7, 5] : []); ctx.beginPath();
                values.forEach((amount, position) => { const x = position * step + step / 2; if (position) ctx.lineTo(x, y(amount)); else ctx.moveTo(x, y(amount)); });
                ctx.stroke();
            });
            ctx.setLineDash([]);
        }
        return '<img class="ar-co-spark" alt="" src="' + canvas.toDataURL('image/png') + '" style="height:' + height + 'px">';
    }
    function cardChange(change) {
        if (!change) return '';
        const direction = change.amount > 0.004 ? 'up' : change.amount < -0.004 ? 'down' : 'flat';
        const text = change.percent == null ? 'New' : (change.percent > 0 ? '+' : '') + change.percent.toFixed(1) + '%';
        return '<span class="ar-co-chip ar-co-' + direction + '">' + (direction === 'up' ? '▲ ' : direction === 'down' ? '▼ ' : '■ ') + escape(text) + '</span>';
    }
    function companyCardHtml(company, layout) {
        const accent = company.active ? company.color : '#cfd8e5';
        let html = '<div class="ar-co-card' + (company.active ? '' : ' is-zero') + '" style="border-top-color:' + accent + '">' +
            '<div class="ar-co-top"><span>#' + company.rank + ' Company</span><span class="ar-co-share">' + company.share.toFixed(1) + '%</span></div>' +
            '<div class="ar-co-name"><i class="ar-co-dot" style="background:' + company.color + '"></i>' + escape(company.name) + '</div>' +
            '<div class="ar-co-amount">' + money.format(company.amount) + (layout.compact && layout.multi ? cardChange(company.change) : '') + '</div>' +
            '<div class="ar-co-meta">' + count.format(company.records) + ' records · ' + count.format(company.branches) + ' branches' + (layout.multi && !layout.compact ? ' ' + cardChange(company.change) : '') + '</div>';
        if (!company.active) return html + '<div class="ar-co-none">No activity in the selected filters</div></div>';
        if (layout.multi) {
            html += layout.years.map((year, index) => '<div class="ar-co-year"><span><i class="ar-co-dot" style="background:' + CARD_YEAR_COLORS[cardYearRank(layout.years, year) % CARD_YEAR_COLORS.length] + ';width:9px;height:9px;margin-right:6px"></i>' + escape(year) + '</span><b>' + money.format(company.years[year].amount) + '</b></div>').join('');
        } else {
            html += '<div class="ar-co-bar"><span style="width:' + Math.min(100, Math.abs(company.share)).toFixed(2) + '%;background:' + company.color + '"></span></div>';
        }
        if (layout.choice.trend !== 'off') {
            const kind = layout.choice.trend, names = (layout.model.periods || {})[kind] || [];
            const totals = names.map((name, index) => sumOf(layout.years.map(year => ((company[kind] || {})[year] || [])[index])));
            let best = -1;
            totals.forEach((amount, index) => { if (Math.abs(amount) > 0.004 && (best < 0 || amount > totals[best])) best = index; });
            html += cardSpark(company, layout, layout.multi ? 30 : 46) + '<div class="ar-co-peak">' + (best < 0 ? 'No positive period' : 'Peak <b>' + escape(names[best]) + '</b> · ' + escape(compactMoney(totals[best]))) + '</div>';
        }
        const base = sumOf(company.categories.map(item => Math.abs(item.amount)));
        html += '<div class="ar-co-mix">' + (base > 0 ? company.categories.map(item => '<span style="width:' + (Math.abs(item.amount) / base * 100).toFixed(2) + '%;background:' + (CARD_CATEGORY_COLORS[item.key] || '#63758e') + '"></span>').join('') : '') + '</div>';
        return html + '</div>';
    }
    function companyStrip(layout) { return withPeso(kpiPesoSetting(), () => companyStripRaw(layout)); }
    // V2.670: with more than 8 companies on one page the four tiles become one summary line so every card keeps its 20px text.
    function companySummary(layout) { return withPeso(kpiPesoSetting(), () => {
        const active = layout.all.filter(company => company.active), top = active[0];
        const total = sumOf(layout.all.map(company => company.amount)), records = sumOf(layout.all.map(company => company.records));
        const part = (label, text) => '<span><b>' + escape(label) + '</b> ' + escape(text) + '</span>';
        let change = '';
        if (layout.multi) {
            const newest = layout.years.slice().sort((a, b) => b - a), current = sumOf(layout.all.map(company => company.years[newest[0]].amount));
            const previous = sumOf(layout.all.map(company => company.years[newest[1]].amount));
            const percent = Math.abs(previous) > 0.000001 ? (current - previous) / Math.abs(previous) * 100 : null;
            change = part('Year change ' + newest[0] + ' vs ' + newest[1], (current - previous > 0 ? '+' : '') + money.format(current - previous) + (percent == null ? '' : ' (' + (percent > 0 ? '+' : '') + percent.toFixed(1) + '%)'));
        }
        return '<p class="ar-co-sum">' + part('Combined', money.format(total) + ' · ' + count.format(records) + ' records') + part('With activity', active.length + ' of ' + layout.all.length) +
            part('Top', top ? top.name + ' ' + money.format(top.amount) + ' · ' + top.share.toFixed(1) + '%' : '—') + change + '</p>';
    }); }
    function companyStripRaw(layout) {
        const active = layout.all.filter(company => company.active);
        const total = sumOf(layout.all.map(company => company.amount)), records = sumOf(layout.all.map(company => company.records));
        const top = active[0];
        const tile = (label, value, note) => '<div class="ar-co-tile"><span>' + escape(label) + '</span><b>' + escape(value) + '</b><small>' + escape(note) + '</small></div>';
        let fourth;
        if (layout.multi) {
            const newest = layout.years.slice().sort((a, b) => b - a), current = sumOf(layout.all.map(company => company.years[newest[0]].amount));
            const previous = sumOf(layout.all.map(company => company.years[newest[1]].amount));
            const percent = Math.abs(previous) > 0.000001 ? (current - previous) / Math.abs(previous) * 100 : null;
            fourth = tile('Year change · ' + newest[0] + ' vs ' + newest[1], (current - previous > 0 ? '+' : '') + money.format(current - previous), percent == null ? '% unavailable (zero base)' : (percent > 0 ? '+' : '') + percent.toFixed(1) + '%');
        } else {
            fourth = tile('Average per active company', money.format(active.length ? total / active.length : 0), active.length + ' active companies');
        }
        return '<div class="ar-co-strip">' + tile('Combined amount', money.format(total), count.format(records) + ' records') +
            tile('Companies with activity', active.length + ' of ' + layout.all.length, 'in the selected filters') +
            tile('Top company', top ? top.name : '—', top ? money.format(top.amount) + ' · ' + top.share.toFixed(1) + '% share' : 'No activity') + fourth + '</div>';
    }
    function kpiPesoSetting() { if (kpiPesoLive) return {peso: kpiPesoLive}; try { return {peso: (window.ORDESKPrefs||localStorage).getItem('ordesk.kpiPeso.v1') === 'off' ? 'off' : 'on'}; } catch (error) { return {peso: 'on'}; } }
    function companyGrid(layout, pageIndex, items) { return withPeso(kpiPesoSetting(), () => companyGridRaw(layout, pageIndex, items)); }
    function companyGridRaw(layout, pageIndex, items) {
        const grid = document.createElement('div');
        grid.className = 'ar-co-grid' + (layout.compact ? ' is-compact' : '');
        const slice = items || layout.list.slice(pageIndex * layout.perPage, (pageIndex + 1) * layout.perPage);
        const shown = slice.length;
        const columns = shown <= 3 ? Math.max(1, shown) : shown <= 6 ? 3 : shown <= 8 ? 4 : 5;
        grid.style.gridTemplateColumns = 'repeat(' + columns + ',minmax(0,1fr))';
        grid.innerHTML = slice.length ? slice.map(company => companyCardHtml(company, layout)).join('') : '<div class="ar-co-empty">No company matches the selected report options.</div>';
        return grid;
    }
    function companyNote(layout) {
        const seen = new Map();
        layout.all.forEach(company => company.categories.forEach(item => { if (!seen.has(item.key)) seen.set(item.key, item.label); }));
        const keys = [...seen.entries()].map(([key, label]) => '<span><i style="background:' + (CARD_CATEGORY_COLORS[key] || '#63758e') + '"></i>' + escape(label) + '</span>').join('');
        const trend = layout.choice.trend === 'off' ? 'off' : layout.choice.trend + (layout.multi ? ' · solid = ' + layout.years[0] + ', dashed = ' + layout.years[1] : '');
        return '<div class="ar-co-note"><div class="ar-co-keys"><strong>Category mix:</strong>' + keys + '</div>' +
            'Share = company amount ÷ combined amount of all companies. Mini trend: ' + escape(trend) + '. Companies with no activity show as No activity.</div>';
    }

    /* V2.621: one panel per full 16:9 slide. No header, filter line, footer or page number on the slide;
       the filters and generation details travel in the PowerPoint notes / file properties instead. */
    async function* render(snapshot) {
        const parts = Object.fromEntries((snapshot.auditParts || []).map(part => [part.key,part]));
        const staging=document.createElement('div');staging.className='ar-staging';
        staging.style.cssText='position:absolute;left:-20000px;top:0;width:1920px;background:#fff;pointer-events:none;';
        staging.setAttribute('aria-hidden','true');document.body.append(staging);
        const AREA_W=1840,AREA_H=1000,MARGIN=40;
        const cardLayout=snapshot.companyLayout || (parts.company_kpi?companyCards(parts.company_kpi):null);
        let number=0;
        // V2.673: slides that could not be fitted perfectly are kept and listed here (preview line + PowerPoint notes); they never stop the report.
        const layoutErrors=snapshot.layoutWarnings=[];
        // V2.675: the note names the slide and the elements that still collide (the warning is never hidden, only made specific).
        const recordLayoutError = (error, detail = {}) => { layoutErrors.push({slide:number, message:error.message, title:detail.title || '', offenders:detail.offenders || []}); console.warn('[ORDESK report] layout warning', {slide:number, title:detail.title, offenders:detail.offenders, error}); };
        function finishLayoutReview() {
            if (layoutErrors.length) console.warn('[ORDESK report] slides kept with a layout warning', layoutErrors);
        }
        function makeSlide(cls) {
            number+=1;
            const page=document.createElement('article');page.className='ar-page ar-slide ar-slide-full '+cls;
            const content=document.createElement('div');content.className='ar-slide-content';page.append(content);
            staging.replaceChildren(page);return {page,content};
        }
        function totalFor(part) {
            const total={label:'Total',years:{}};
            (part.series || snapshot.series).forEach(year=>total.years[year.id]=part.rows.reduce((sum,row)=>({amount:sum.amount+value(row,year).amount,records:sum.records+value(row,year).records}),{amount:0,records:0}));
            return total;
        }
        function metricColumns(card,key) {
            if(snapshot.charts[key].metric!=='both'||snapshot.charts[key].type==='table')return;
            const columns=document.createElement('div');columns.className='ar-metric-columns';let column;
            for(const child of [...card.children]) {
                if(child.matches('.ar-metric-title')) {column=document.createElement('div');column.className='ar-metric-column';columns.append(column);}
                if(column)column.append(child);
            }
            if(columns.children.length)card.append(columns);
        }
        function cardFor(key,width,plotHeight,options={}) {
            const part=options.rows?{...parts[key],visibleRows:options.rows}:parts[key];
            const card=document.createElement('section');card.className='ar-card ar-slide-card ar-section-'+key;
            const setting={...snapshot.charts[key],plotWidth:snapshot.charts[key].metric==='both'?Math.floor((width-64)/2):width-40,plotHeight,pixelRatio:2.5};
            if(options.rows)setting.sort='default';
            card.innerHTML='<h2>'+escape(parts[key].title)+(options.suffix?'<span class="ar-title-count">'+escape(options.suffix)+'</span>':'')+'</h2>';
            if(part.noActivity){card.insertAdjacentHTML('beforeend','<p class="ar-note">'+(part.noSelection?NO_GROUPS_NOTE:'No activity matches the selected filters, periods and groups.')+'</p>');return card;}
            const listRows=options.rows||sortedRows(parts[key],setting);
            if(['horizontal','table'].includes(setting.type)&&listRows.length>12) {
                // Long lists run in up to three columns so a slide stays readable.
                const columns=Math.min(3,Math.ceil(listRows.length/12)),per=Math.ceil(listRows.length/columns);
                const grid=document.createElement('div');grid.className='ar-company-columns';grid.style.gridTemplateColumns='repeat('+columns+',minmax(0,1fr))';
                for(let offset=0;offset<listRows.length;offset+=per) {
                    const column=document.createElement('div'),subset=listRows.slice(offset,offset+per);
                    const partSeries=parts[key].series || snapshot.series;
                    column.innerHTML=setting.type==='table'?reportValueTable(parts[key],subset,partSeries,setting):reportChart({...parts[key],visibleRows:subset},partSeries,{...setting,sort:'default'});
                    grid.append(column);
                }
                card.append(grid);
            } else card.insertAdjacentHTML('beforeend',reportChart(part,part.series || snapshot.series,setting));
            metricColumns(card,key);
            card.querySelectorAll('.ar-gauges').forEach(grid=>{grid.style.gridTemplateColumns='repeat('+(grid.children.length>4?3:2)+',minmax(0,1fr))';});
            if(options.totals)card.insertAdjacentHTML('beforeend',reportValueTable(parts[key],[totalFor(parts[key])],parts[key].series || snapshot.series,setting));
            return card;
        }
        // Long group lists continue on the next slide (header and title repeat) instead of shrinking below readable size.
        function chunksFor(key) {
            const setting=snapshot.charts[key];
            const rows=sortedRows(parts[key],setting);
            const limit=setting.type==='gauge'?4:['bar','line'].includes(setting.type)?20:36;
            if(rows.length<=limit)return [{rows:null,suffix:'',last:true}];
            const total=Math.ceil(rows.length/limit);
            return Array.from({length:total},(_,index)=>({rows:rows.slice(index*limit,(index+1)*limit),suffix:' · '+(index+1)+' of '+total,last:index===total-1}));
        }
        // Fallback cards and live copies use the same inner-content stage fit.
        function fitSlide(slide,natural,strict) {
            let card = slide.content.firstElementChild;
            if (!card) throw new Error('Report card is empty.');
            if (slide.content.children.length > 1) {
                const wrapper = document.createElement('section');
                wrapper.className = 'ar-card ar-slide-card ar-stage-group';
                wrapper.append(...slide.content.children);
                slide.content.append(wrapper);
                card = wrapper;
            }
            return strict === true ? window.ORDESKReportStage.fit(slide.page, slide.content, card, number) : window.ORDESKReportStage.fitSoft(slide.page, slide.content, card, number);
        }
        // A copy of a live dashboard card: same ancestors (so the dashboard CSS applies), card width = its width on the dashboard.
        // Long lists continue on the next slide (title "1 of N") with the same card, never smaller text.
        // V2.661: a Charges period table (Area / H.O, Branch / Section, Charges Summary with Monthly / Quarterly columns per year) is far wider than a card
        // when two years are selected, and its 12 to 24 legend chips crowd the card. One slide per year (the # and name columns repeat on each), and
        // one legend chip per year, so nothing runs past the edge of the slide. Rows still continue as "x of N" (splitRows).
        // A card whose Amount and Records plots cannot share a slide (see fitCov) becomes one slide per metric.
        function splitMetrics(item) {
            if (item.kind === 'kpi' || !item.metricsApart) return [item];
            const holder = document.createElement('div'); holder.innerHTML = item.html;
            const own = root => [...root.querySelectorAll('.cov-plot-section')].filter(plot => item.rank || !plot.classList.contains('cov-rank-section'));
            const plots = own(holder);
            if (plots.length !== 2 || plots[0].parentElement !== plots[1].parentElement) return [item];
            return plots.map((_, index) => {
                const copy = holder.firstElementChild.cloneNode(true);
                own(copy)[1 - index].remove();
                return {...item, html: copy.outerHTML, metricsApart: false};
            });
        }
        function splitMetricTables(item) {
            if(item.freeze)return [item];
            const holder=document.createElement('div');holder.innerHTML=item.html;
            const wrappers=[...holder.querySelectorAll('[data-cov-rows] > .cov-values-scroll')].filter(node=>node.querySelector('table'));
            if(wrappers.length<2)return [item];
            return wrappers.map((_,index)=>{
                const card=holder.firstElementChild.cloneNode(true),output=card.querySelector('[data-cov-rows]');
                const wrapper=[...output.querySelectorAll(':scope > .cov-values-scroll')][index];
                const title=wrapper.previousElementSibling?.matches('.cov-values-metric')?wrapper.previousElementSibling:null;
                output.replaceChildren(...(title?[title,wrapper]:[wrapper]));
                if(title && card.querySelector('h2'))card.querySelector('h2').append(' · '+title.textContent);
                return {...item,html:card.outerHTML};
            });
        }
        function splitLive(item, adj) {
            const pieces = splitMetricTables(item).flatMap(window.ORDESKReportStage.splitYears).flatMap(window.ORDESKReportStage.splitPeriodColumns).flatMap(splitMetrics)
                .flatMap(part => window.ORDESKReportStage.partitionVisual(part.html).map(html => ({...part, html}))).flatMap(part => splitRows(part, adj));
            if (pieces.length < 2) return pieces;
            return pieces.map((part, index) => {
                const holder = document.createElement('div'); holder.innerHTML = part.html;
                window.ORDESKReportStage.setCount(holder.firstElementChild, index, pieces.length);
                return {...part, html:holder.firstElementChild.outerHTML};
            });
        }
        // One running "x of y" over every piece of a card (years, period pages, gauge pages), so the pieces are numbered the same way everywhere.
        function numberLive(pieces) {
            if (pieces.length < 2) return pieces;
            return pieces.map((part, index) => {
                const holder = document.createElement('div'); holder.innerHTML = part.html;
                window.ORDESKReportStage.setCount(holder.firstElementChild, index, pieces.length);
                return {...part, html:holder.firstElementChild.outerHTML};
            });
        }
        // V2.674: adj = an Adjustment slide. V2.675: it has no fixed row limit any more: fitPieces measures how many rows a slide really holds and shares the rows EVENLY.
        function splitRows(item, adj) {
            if (item.kind === 'kpi') return [item];
            const box = document.createElement('div');
            box.innerHTML = item.html;
            const card = box.firstElementChild;
            card.querySelectorAll('.cov-values-scroll, .cov-company-list, [data-cov-rows], .cov-list-scroll').forEach(element => { element.style.maxHeight = 'none'; element.style.height = 'auto'; element.style.overflow = 'visible'; });
            card.querySelectorAll('thead th').forEach(cell => { cell.style.position = 'static'; });
            const groups = [{selector: 'table tbody tr', limit: adj ? Infinity : 9}, {selector: '.cov-row', limit: 6}, {selector: '.cov-rank-section', limit: 1}, {selector: '.cov-category-card', limit: 6}, {selector: '.cov-gauge-group', limit: 6}, {selector: '.aov-row', limit: adj ? Infinity : 10}, {selector: '.company-summary-row', limit: adj ? Infinity : 10}];
            const group = groups.find(entry => card.querySelectorAll(entry.selector).length > entry.limit);
            if (!group) return [{...item, html: card.outerHTML}];
            const count = card.querySelectorAll(group.selector).length, total = Math.ceil(count / group.limit);
            const per = adj ? Math.ceil(count / total) : group.limit;
            return Array.from({length: total}, (_, index) => {
                const part = card.cloneNode(true);
                [...part.querySelectorAll(group.selector)].forEach((row, number) => {
                    if (number >= index * per && number < (index + 1) * per) return;
                    if (row.previousElementSibling?.classList.contains('cov-rank-caption')) row.previousElementSibling.remove();
                    row.remove();
                });
                const title = part.querySelector('h2');
                if (title) title.textContent += ' · ' + (index + 1) + ' of ' + total;
                return {...item, html: part.outerHTML};
            });
        }
        // V2.657: Adjustment copies only; a chart cut into several slides gets "x of N" in its title.
        // V2.676: the subtitle is the dashboard's own text, word for word (V2.657 rewrote it to name the metric drawn; the dashboard does not, so the report must not).
        function adjustCopy(item, suffix) {
            if (item.kind === 'kpi') return item;
            const box = document.createElement('div');
            box.innerHTML = item.html;
            const card = box.firstElementChild;
            if (!card) return item;
            const title = card.querySelector('h2');
            if (title && suffix) title.textContent += suffix;
            card.querySelectorAll('.adjustment-summary-key').forEach(note => { note.textContent = note.textContent.replace(/\s*Many locations: use the scrolling Horizontal Bar list\./, '').trim(); });
            return {...item, html: card.outerHTML};
        }
        // V2.674: html2canvas 1.4 stops with 'unsupported color function "color"' when a computed colour comes from color-mix() / color(...) (the year
        // colours of the Adjustment "Separate" view are built that way), which used to end the whole preview. On Adjustment slides every such colour is
        // written as plain rgb() on the report copy first; nothing else changes.
        const MODERN_COLOR = /(^|[^a-z-])(color|color-mix|oklch|oklab|lab|lch|hwb)\(/i;
        let colorProbe = null;
        function plainColor(value) {
            if (!colorProbe) { const canvas = document.createElement('canvas'); canvas.width = canvas.height = 1; colorProbe = canvas.getContext('2d', {willReadFrequently: true}); }
            colorProbe.clearRect(0, 0, 1, 1); colorProbe.fillStyle = '#000'; colorProbe.fillStyle = value; colorProbe.fillRect(0, 0, 1, 1);
            const [r, g, b, a] = colorProbe.getImageData(0, 0, 1, 1).data;
            return 'rgba(' + r + ',' + g + ',' + b + ',' + (Math.round(a / 255 * 1000) / 1000) + ')';
        }
        function flattenColors(card) {
            const colored = ['color', 'background-color', 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color', 'outline-color', 'text-decoration-color', 'caret-color', 'column-rule-color'];
            [card, ...card.querySelectorAll('*')].forEach(node => {
                if (node.namespaceURI === 'http://www.w3.org/2000/svg') return;
                const css = getComputedStyle(node);
                colored.forEach(property => { const value = css.getPropertyValue(property); if (value && MODERN_COLOR.test(value)) node.style.setProperty(property, plainColor(value), 'important'); });
                ['box-shadow', 'background-image', 'text-shadow'].forEach(property => { const value = css.getPropertyValue(property); if (value && value !== 'none' && MODERN_COLOR.test(value)) node.style.setProperty(property, 'none', 'important'); });
            });
        }
        function liveSlide(item, cls) {
            const slide = makeSlide(cls);
            let parent = slide.content;
            if (item.kind === 'kpi') item = {...item, width: 980, chain: item.chain.map(entry => ({...entry, width: 980}))};
            // Amount and Records (two metric plots) sit side by side instead of one under the other; the card is made twice as wide so each plot keeps its dashboard width.
            const probe = document.createElement('div');
            probe.innerHTML = item.html;
            const plots = [...probe.querySelectorAll('.cov-plot-section')].filter(plot => item.rank || !plot.classList.contains('cov-rank-section'));
            const pair = item.kind !== 'kpi' && plots.length === 2 && plots[0].parentElement === plots[1].parentElement;
            if (pair) {
                const wide = item.width * 2 - 12, delta = wide - item.width;
                item = {...item, width: wide, chain: item.chain.map(entry => ({...entry, width: (entry.width || item.width) + delta}))};
            }
            const chainElements = [];
            item.chain.forEach(entry => {
                const element = document.createElement(entry.tag);
                chainElements.push({element, width: entry.width || item.width});
                element.className = entry.cls;
                Object.entries(entry.data).forEach(([name, text]) => element.setAttribute(name, text));
                element.style.cssText = 'display:block;width:' + (entry.width || item.width) + 'px;height:auto;margin:0;padding:0;border:0;background:none;box-shadow:none;position:static;overflow:visible;';
                parent.append(element);
                parent = element;
            });
            const holder = document.createElement('div');
            holder.innerHTML = item.html;
            const card = holder.firstElementChild;
            card.classList.add('ar-slide-card');
            // V2.674: Adjustment report slides only (Charges / Dorm / Audit Calendar never set freeze), so their layout code paths stay exactly as they were.
            if (item.freeze) card.setAttribute('data-ar-adj', '1');
            if (item.freeze && item.aovRows) card.setAttribute('data-ar-rows', String(item.aovRows));
            if (item.freeze && item.aovRowsOnly) card.setAttribute('data-ar-rowsonly', '1');
            // html2canvas misplaces an SVG whose viewBox does not start at 0 0 (the 3D semi-donut), so those are shifted into a 0 0 viewBox first.
            card.querySelectorAll('svg[viewBox]').forEach(svg => {
                const box = svg.getAttribute('viewBox').trim().split(/[\s,]+/).map(Number);
                if (box.length !== 4 || box.some(number => !isFinite(number)) || (!box[0] && !box[1])) return;
                const group = document.createElementNS('http://www.w3.org/2000/svg', 'g');
                group.setAttribute('transform', 'translate(' + (-box[0]) + ' ' + (-box[1]) + ')');
                while (svg.firstChild) group.append(svg.firstChild);
                svg.append(group);
                svg.setAttribute('viewBox', '0 0 ' + box[2] + ' ' + box[3]);
            });
            Object.entries(item.vars).forEach(([name, text]) => card.style.setProperty(name, text));
            card.style.cssText += ';width:' + item.width + 'px;max-width:none;margin:0;';
            if (pair) {
                const side = [...card.querySelectorAll('.cov-plot-section')].filter(plot => item.rank || !plot.classList.contains('cov-rank-section'));
                const host = side[0].parentElement;
                host.style.display = 'grid'; host.style.gridTemplateColumns = 'repeat(2, minmax(0, 1fr))'; host.style.gap = '28px'; host.style.alignItems = 'stretch'; host.classList.add('ar-plot-pair');
                // A caption (#1-#7) above the two plots spans both columns.
                [...host.children].filter(child => !side.includes(child)).forEach(child => { child.style.gridColumn = '1 / -1'; });
            }
            if (item.kind === 'kpi') card.querySelectorAll('.approved-kpi-grid').forEach(grid => { grid.style.gridTemplateColumns = 'repeat(3, minmax(0, 1fr))'; grid.style.gap = '14px'; });
            if (item.adj) card.querySelectorAll('.adjustment-kpi-grid').forEach(grid => { if (grid.classList.contains('adjustment-records-grid')) return; grid.style.gridTemplateColumns = 'repeat(3, minmax(0, 1fr))'; grid.style.gap = '14px'; });
            parent.append(card);
            if (item.freeze) flattenColors(card);
            // The dashboard sizes these SVGs with CSS only; html2canvas needs real width / height attributes to place them.
            card.querySelectorAll('svg').forEach(svg => {
                const box = svg.getBoundingClientRect();
                if (box.width > 0 && box.height > 0) {
                    svg.setAttribute('width', String(Math.round(box.width * 100) / 100));
                    svg.setAttribute('height', String(Math.round(box.height * 100) / 100));
                    svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                }
            });
            // html2canvas draws some dashboard SVGs (the 3D semi-donut) in the wrong place, so each chart SVG becomes a plain image of itself.
            card.querySelectorAll('svg').forEach(svg => {
                const box = svg.getBoundingClientRect();
                if (!(box.width > 0 && box.height > 0)) return;
                const computed = getComputedStyle(svg);
                const copy = svg.cloneNode(true);
                // V2.674: an Adjustment chart plot is drawn small by the chart engine and enlarged by fit(); its text must keep the size the engine laid it out for.
                const aovPlot = Boolean(item.freeze) && svg.classList.contains('aov-plot') && Boolean(svg.closest('[data-aov-rows]'));
                copy.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
                if (item.freeze) { try { freezeSvg(svg, copy); } catch (_) { /* the plain copy is still drawn */ } }
                // SVGs become images before capture. Dashboard font selectors are
                // unavailable inside those images, so freeze readable label sizes
                // on the report-only copy before serialization.
                const sourceText = [...svg.querySelectorAll('text,tspan')];
                const copyText = [...copy.querySelectorAll('text,tspan')];
                const svgFonts = sourceText.map((node, index) => {
                    const size = parseFloat(getComputedStyle(node).fontSize);
                    // Charges plots are drawn small and enlarged (fitCov), so their real size is kept and the gate measures the enlarged size.
                    const readable = item.freeze && !aovPlot ? Math.max(20, Number.isFinite(size) ? size : 20) : (Number.isFinite(size) ? size : 20);
                    if (copyText[index]) copyText[index].style.setProperty('font-size', readable + 'px', 'important');
                    return readable;
                });
                copy.setAttribute('width', String(box.width));
                copy.setAttribute('height', String(box.height));
                // The dashboard CSS is not available inside an image, so the inherited paint settings are written on the root.
                copy.setAttribute('style', ['font-family:' + computed.fontFamily, 'color:' + computed.color, 'fill:' + computed.fill, 'stroke:' + computed.stroke, 'stroke-width:' + computed.strokeWidth, 'stroke-linecap:' + computed.strokeLinecap, 'stroke-linejoin:' + computed.strokeLinejoin, 'overflow:visible'].join(';'));
                const image = document.createElement('img');
                image.alt = '';
                // V2.672: the chart engine leaves ~40px of empty drawing under the axis labels. For a Charges plot the SVG itself is cropped just below
                // its visible drawing (viewBox + height), so the image is exactly as tall as the chart and the next element sits right under it.
                let imageHeight = box.height;
                try {
                    const view = svg.viewBox.baseVal, ink = svg.getBBox();
                    if (view.width > 0 && view.height > 0 && ink.width > 0 && ink.height > 0) {
                        let top = view.y, rows = view.height;
                        const painted = Number(svg.getAttribute('data-ar-ink-bottom'));
                        const bottom = Number.isFinite(painted) && painted > 0 ? painted : ink.y + ink.height;
                        const keep = bottom + 6 - view.y;
                        if ((!item.freeze && svg.parentElement?.classList.contains('cov-plot-section')) || (aovPlot && painted > 0)) {
                            // The image takes the SHAPE OF THE VIEWBOX, not of the svg's CSS box: with another shape preserveAspectRatio would shrink the
                            // drawing inside the box and lift the axis labels away from where the engine put them.
                            if (keep > 0 && keep < view.height - 8) {
                                rows = keep;
                                copy.setAttribute('viewBox', view.x + ' ' + view.y + ' ' + view.width + ' ' + rows);
                            }
                            imageHeight = rows * box.width / view.width;
                            copy.setAttribute('height', String(imageHeight));
                        }
                        image.dataset.arInk = [(ink.x - view.x) / view.width, (ink.y - top) / rows,
                            ink.width / view.width, (bottom - ink.y) / rows].map(value => Math.max(0, Math.min(1, value))).join(',');
                    }
                } catch (_) { /* The image rectangle remains an honest fallback. */ }
                image.width = box.width; image.height = imageHeight;
                if (aovPlot) { image.className = 'ar-plot-image'; image.dataset.arVbw = String(svg.viewBox?.baseVal.width || box.width); }
                // V2.674: the semi-donut is a 200px drawing in the dashboard; on a slide it is shown large (fit() sizes it), its legend chips are real text.
                if (item.freeze && svg.classList.contains('aov-gauge')) image.className = 'ar-gauge-image';
                if (svgFonts.length) {
                    image.dataset.arSvgFont = String(Math.min(...svgFonts));
                    image.dataset.arSvgWidth = String(svg.viewBox?.baseVal.width || box.width);
                }
                image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(copy).replace(/currentColor/g, computed.color));
                image.style.cssText = 'display:' + (computed.display === 'inline' ? 'inline-block' : computed.display) + ';width:' + box.width + 'px;height:' + imageHeight + 'px;max-width:none;margin:' + computed.margin + ';';
                svg.replaceWith(image);
            });
            slide.card = card;
            slide.chainElements = chainElements;
            return slide;
        }
        function fitLive(slide,natural,strict) {
            return strict === true ? window.ORDESKReportStage.fit(slide.page, slide.content, slide.card, number) : window.ORDESKReportStage.fitSoft(slide.page, slide.content, slide.card, number);
        }
        // V2.673: the gate retries with tighter text and, as a last resort, the slide is kept and listed as a warning. strict = 'try' is for a slide
        // that can still be split: after the retries it throws a dense error so the caller splits it. strict = true skips the retries (plain fit).
        async function capture(slide,natural,fit,strict=false) {
            await window.ORDESKReportStage.ready(slide.page);
            let outcome;
            try { outcome=(fit||fitSlide)(slide,natural,strict); }
            catch(error) { const wrapped=new Error('Report slide '+number+': '+String(error.message||'Layout could not be measured.'));wrapped.dense=Boolean(error.dense);throw wrapped; }
            if(strict==='try'&&outcome&&outcome.warning){const failed=new Error('Report slide '+number+': '+outcome.warning);failed.dense=true;throw failed;}
            if(outcome&&outcome.warning)recordLayoutError(new Error(outcome.warning),{title:(slide.card||slide.content).querySelector('h1,h2,.ar-slide-title')?.textContent.replace(/\s+/g,' ').trim(),offenders:outcome.offenders});
            try { return await window.html2canvas(slide.page,{scale:1.5,width:1920,height:1080,backgroundColor:'#ffffff',logging:false,windowWidth:2000,windowHeight:1200,scrollX:0,scrollY:0,useCORS:false,allowTaint:false,removeContainer:true}); }
            catch(error) { throw new Error('Report slide '+number+' image: '+String(error.message||'Image rendering failed.').slice(0,240)); }
        }
        async function* checkedCapture(slide,natural,fit) {
            yield await capture(slide,natural,fit);
        }
        // V2.656: Adjustment deck = the same engine as Charges (live copy of each dashboard panel, same fit / fill, long lists continue on the next slide).
        // V2.674: the rows a slide holds depend on the real text sizes, so each Adjustment piece is measured on a probe slide (same fit, nothing logged,
        // no row-height memory); a piece that does not fit is cut into two EQUAL halves (rows of a table / list, legend chips of a donut) and measured
        // again. All pieces of one card are then numbered the same way ("1 of 3").
        const ROW_GROUPS = ['table tbody tr', '.aov-row', '.company-summary-row', '.aov-gauge-legend .aov-legend-chip'];
        // V2.675: `total` pieces holding the rows of `group` shared as evenly as possible (13 rows over 2 slides = 7 + 6).
        function evenParts(piece, group, total) {
            const holder = document.createElement('div'); holder.innerHTML = piece.html;
            const card = holder.firstElementChild, count = card.querySelectorAll(group).length;
            const base = Math.floor(count / total), extra = count % total;
            return Array.from({length: total}, (_, side) => {
                const from = side * base + Math.min(side, extra), to = from + base + (side < extra ? 1 : 0);
                const part = card.cloneNode(true);
                [...part.querySelectorAll(group)].forEach((row, index) => { if (index >= from && index < to) return; row.remove(); });
                return {...piece, html: part.outerHTML};
            });
        }
        async function fitsSlide(piece) {
            const slide = liveSlide(adjustCopy({...piece, freeze: true}, ''), 'ar-slide-live ar-slide-probe');
            try {
                await window.ORDESKReportStage.ready(slide.page);
                const m = window.ORDESKReportStage.fit(slide.page, slide.content, slide.card, number, true);
                console.info('[ORDESK report] adjustment piece fits: ' + JSON.stringify(m));
                return true;
            } catch (error) {
                console.info('[ORDESK report] adjustment piece measured: ' + String(error.message).slice(0, 120));
                return !error.dense;
            } finally {
                number -= 1;
            }
        }
        // V2.675: no fixed counts. A table wider than the slide is cut into column pages first (measured on the copy: the longest number of each column
        // decides how many columns a page holds), then the rows of every page are shared evenly over as FEW slides as really fit.
        async function columnPages(piece) {
            const holder = document.createElement('div'); holder.innerHTML = piece.html;
            if (!holder.querySelector('table.aov-table')) return null;
            const slide = liveSlide(adjustCopy({...piece, freeze: true}, ''), 'ar-slide-live ar-slide-probe');
            let plan = null;
            try {
                await window.ORDESKReportStage.ready(slide.page);
                plan = window.ORDESKReportStage.measureAovColumns(slide.page, slide.content, slide.card);
            } finally { number -= 1; }
            if (!plan) return null;
            console.info('[ORDESK report] adjustment table columns: ' + plan.map(columns => columns.length).join(' + ') + ' per page');
            return plan.map(columns => {
                const part = document.createElement('div'); part.innerHTML = piece.html;
                const keep = new Set([0, ...columns]);
                part.querySelectorAll('table.aov-table tr').forEach(row => [...row.children].forEach((cell, index) => { if (!keep.has(index)) cell.remove(); }));
                return {...piece, html: part.firstElementChild.outerHTML};
            });
        }
        async function rowPages(piece) {
            if (piece.kind === 'kpi' || await fitsSlide(piece)) return [piece];
            const holder = document.createElement('div'); holder.innerHTML = piece.html;
            const card = holder.firstElementChild;
            const group = card && ROW_GROUPS.find(selector => card.querySelectorAll(selector).length > 1);
            if (!group) return [piece];
            const rows = card.querySelectorAll(group).length;
            for (let total = 2; total <= rows; total++) {
                const parts = evenParts(piece, group, total);
                let fits = true;
                for (const part of parts) if (!await fitsSlide(part)) { fits = false; break; }
                if (fits) return parts;
            }
            return evenParts(piece, group, rows);
        }
        async function fitPieces(pieces) {
            const done = [];
            for (const piece of pieces) {
                const columns = piece.kind === 'kpi' ? null : await columnPages(piece);
                for (const page of columns || [piece]) done.push(...await rowPages(page));
            }
            return done.map((part, index) => {
                const holder = document.createElement('div'); holder.innerHTML = part.html;
                if (!holder.firstElementChild) return part;
                window.ORDESKReportStage.setCount(holder.firstElementChild, index, done.length);
                return {...part, html: holder.firstElementChild.outerHTML};
            });
        }
        async function* adjustmentDeck() {
            let made = 0;
            for (const spec of ADJ_PANELS) {
                const item = snapshot.adjustmentLive[spec.key];
                if (!item) continue;
                // V2.657: a chart drawn slice by slice (every group on exactly one slide) is not split again; other cards continue by rows as before.
                const sliced = Boolean(item.slices && item.slices.length);
                const pieces = sliced ? item.slices : await fitPieces(splitLive(item, true));
                for (let index = 0; index < pieces.length; index++) {
                    const part = adjustCopy({...pieces[index], freeze: true}, sliced && pieces.length > 1 ? ' · ' + (index + 1) + ' of ' + pieces.length : '');
                    made += 1;
                    const slide = liveSlide(part, 'ar-slide-' + spec.key.replace(/-/g, '_') + ' ar-slide-live');
                    yield* checkedCapture(slide, part.width, fitLive);
                }
            }
            if (!made) throw new Error('No Adjustment panels are visible. Enable widgets in Management, then update the preview.');
            finishLayoutReview();
        }
        try {
            if(document.fonts?.ready)await document.fonts.ready;
            if (snapshot.adjustmentLive) { yield* adjustmentDeck(); return; }
            // V2.679: visual files carry their applied filter summary as well as the
            // chart pages. Notes alone are unavailable when JPEGs are shared.
            const measure=document.createElement('canvas').getContext('2d');measure.font='22px "Segoe UI",Arial,sans-serif';
            const filters=(snapshot.context.filters || []).filter(item=>item.value && item.value!=='All').flatMap(item=>{
                const lines=[];let line='';
                for(const word of String(item.value).split(/\s+/)) {
                    if(line && measure.measureText(line+' '+word).width>790){lines.push(line);line='';}
                    for(const character of word) {
                        if(measure.measureText(line+character).width>790){lines.push(line);line='';}
                        line+=character;
                    }
                    line+=' ';
                }
                if(line.trim())lines.push(line.trim());
                const rows=[];for(let i=0;i<lines.length;i+=3)rows.push({label:item.label+(i?' (continued)':''),value:lines.slice(i,i+3).join(' ')});
                return rows;
            });
            for(let offset=0;offset<Math.max(1,filters.length);offset+=6) {
                const summary=makeSlide('ar-slide-filter-summary');
                const card=document.createElement('section');card.className='ar-card ar-slide-card';
                card.innerHTML='<h2>'+escape(snapshot.context.reportTitle)+(offset?' · Filters continued':' · Applied filters')+'</h2>'
                    +'<p class="ar-note">'+escape(snapshot.context.generated || '')+' · '+escape(snapshot.context.generatedBy)+'</p>'
                    +'<table><thead><tr><th>Filter</th><th>Applied selection</th></tr></thead><tbody>'
                    +(filters.length?filters.slice(offset,offset+6).map(item=>'<tr><th>'+escape(item.label)+'</th><td>'+escape(item.value)+'</td></tr>').join(''):'<tr><th>Scope</th><td>All applied report data</td></tr>')
                    +'</tbody></table>';
                summary.content.append(card);yield* checkedCapture(summary,1200);
            }
            const live = await resolveLive(snapshot.liveRoot, snapshot.live, {parallel: true, appliedUrl:snapshot.appliedUrl});
            let slide;
            if (live.kpi) { slide = liveSlide(live.kpi, 'ar-slide-kpi ar-slide-live'); yield* checkedCapture(slide, live.kpi.width, fitLive); }
            else {
            slide=makeSlide('ar-slide-kpi');
            const kpiCard=document.createElement('section');kpiCard.className='ar-card ar-slide-card ar-section-kpi';
            kpiCard.innerHTML='<h2>'+escape(parts.kpi.title||'Key Indicators')+'</h2>'+withPeso(kpiPesoSetting(),()=>kpis(parts.kpi,snapshot.series));
            slide.content.append(kpiCard);
            yield* checkedCapture(slide,1100);
            }
            for(const key of ['trend','category','business']) {
                if (live[key]) { for (const part of numberLive(live[key].slices?.length ? (live[key].slices[0].rank ? live[key].slices : live[key].slices.flatMap(splitLive)) : splitLive(live[key]))) { slide = liveSlide(part, 'ar-slide-' + key + ' ar-slide-live'); yield* checkedCapture(slide, part.width, fitLive); } continue; }
                for (const html of window.ORDESKReportStage.partitionVisual(cardFor(key,1200,460).outerHTML)) {
                    slide=makeSlide('ar-slide-'+key);
                    const holder=document.createElement('div'); holder.innerHTML=html;
                    slide.content.append(holder.firstElementChild);
                    yield* checkedCapture(slide,1200);
                }
            }
            for(const key of ['summary','area','branch']) {
                if (live[key]) { for (const part of numberLive(live[key].slices?.length ? live[key].slices.flatMap(splitMetrics) : splitLive(live[key]))) { slide = liveSlide(part, 'ar-slide-' + key + ' ar-slide-live'); yield* checkedCapture(slide, part.width, fitLive); } continue; }
                // A slide that is still too dense is split in two (more slides, never smaller text).
                const queue=chunksFor(key);
                const renumber=()=>queue.forEach((item,index)=>{item.suffix=queue.length>1?' · '+(index+1)+' of '+queue.length:'';item.last=index===queue.length-1;});
                for(let index=0;index<queue.length;) {
                    const chunk=queue[index];
                    slide=makeSlide('ar-slide-'+key);
                    slide.content.append(cardFor(key,1200,420,{rows:chunk.rows,suffix:chunk.suffix,totals:chunk.last}));
                    let shot;
                    try { shot=await capture(slide,1200,undefined,'try'); }
                    catch(error) {
                        const rows=chunk.rows||sortedRows(parts[key],snapshot.charts[key]);
                        if(!error.dense)throw error;
                        if(rows.length<2){shot=await capture(slide,1200);yield shot;index++;continue;}
                        const half=Math.ceil(rows.length/2);
                        queue.splice(index,1,{rows:rows.slice(0,half)},{rows:rows.slice(half)});
                        number--;renumber();continue;
                    }
                    if(shot)yield shot;index++;
                }
            }
            // V2.673: the cards of one page that still collide after the retries are split over two slides (never smaller text).
            const queue=Array.from({length:cardLayout.pageCount},(_,page)=>cardLayout.list.slice(page*cardLayout.perPage,(page+1)*cardLayout.perPage));
            for(let index=0;index<queue.length;) {
                slide=makeSlide('ar-slide-companies');
                const title=document.createElement('h2');title.className='ar-slide-title';
                title.textContent='Company KPI Cards'+(queue.length>1?' · '+(index+1)+' of '+queue.length:'');
                slide.content.append(title);
                slide.content.insertAdjacentHTML('beforeend',cardLayout.compact?companySummary(cardLayout):companyStrip(cardLayout));slide.content.append(companyGrid(cardLayout,0,queue[index]));
                slide.content.insertAdjacentHTML('beforeend',companyNote(cardLayout));
                let shot;
                try { shot=await capture(slide,1840,undefined,'try'); }
                catch(error) {
                    if(!error.dense)throw error;
                    if(queue[index].length>=4) {
                        const half=Math.ceil(queue[index].length/2);
                        queue.splice(index,1,queue[index].slice(0,half),queue[index].slice(half));
                        number--;continue;
                    }
                    shot=await capture(slide,1840);
                }
                yield shot;index++;
            }
            finishLayoutReview();
        } finally {staging.remove();}
    }
    // V2.656: Adjustment Audit Report. Slides follow the page order of the dashboard tabs; every slide is a live copy of the dashboard panel.
    const aovPanel = id => doc => doc.querySelector('[data-aov-id="' + id + '"]')?.closest('section.panel');
    const headed = pattern => doc => [...doc.querySelectorAll('section.panel')].find(panel => pattern.test((panel.querySelector('h2')?.textContent || '').replace(/\s+/g, ' ').trim()));
    const ADJ_PANELS = [
        {key: 'kpi', workspace: 'overview', kind: 'kpi', find: doc => doc.querySelector('.adjustment-kpi-panel')},
        {key: 'summary', workspace: 'overview', find: aovPanel('summary'), fit: true},
        {key: 'business-group', workspace: 'overview', find: aovPanel('business-group'), fit: true},
        {key: 'calculation', workspace: 'trends', find: headed(/^(Monthly|Quarterly) Calculation$/)},
        {key: 'company', workspace: 'location_company', find: aovPanel('company'), fit: true},
        {key: 'company-summary', workspace: 'location_company', find: doc => doc.querySelector('#company-summary')},
        {key: 'locations', workspace: 'location_company', find: aovPanel('locations'), fit: true},
        {key: 'business-group-breakdown', workspace: 'location_company', find: aovPanel('business-group-breakdown'), fit: true},
        {key: 'type', workspace: 'analysis', find: aovPanel('type'), fit: true},
        {key: 'reason', workspace: 'analysis', find: aovPanel('reason'), fit: true},
        {key: 'category', workspace: 'analysis', find: aovPanel('category'), fit: true},
        {key: 'management', workspace: 'management', find: headed(/^Management Summary$/)},
        {key: 'warehouse', workspace: 'management', find: aovPanel('warehouse'), fit: true},
        {key: 'source', workspace: 'management', find: aovPanel('source'), fit: true}
    ];
    const ADJ_CHARTS = ['summary', 'business-group', 'company', 'locations', 'business-group-breakdown', 'type', 'reason', 'category', 'warehouse', 'source'];
    const ADJ_CHOICES = {type: ['bar', 'horizontal', 'line', 'gauge', 'table'], metric: ['qty', 'sku', 'records', 'both'], display: ['total', 'percent', 'both'], barStyle: ['extruded', 'deep', 'floor', 'flat'], donutStyle: ['tilt', 'face', 'deep', 'flat'], highlight: ['on', 'off'], period: ['monthly', 'quarterly']};
    // Settings each Adjustment chart starts from: the dashboard card on screen first, then what the dashboard saved for it, then its default.
    // Type 'auto' = "as the dashboard draws it" (the default depends on how many rows the card has, which only its own tab knows).
    function adjustmentSettings(root) {
        const context = JSON.parse(root.dataset.reportContext);
        const result = {};
        ADJ_CHARTS.forEach(key => {
            const setting = {type: 'auto', metric: 'qty', display: ['summary', 'business-group'].includes(key) ? 'both' : 'total', barStyle: 'extruded', donutStyle: 'tilt', highlight: 'on', period: 'monthly',
                colors: {qty: '#4c80df', negative: '#c65054', sku: '#8054cc', records: '#2f8f6b'}, source: 'Report default'};
            const take = (name, value) => { if (ADJ_CHOICES[name].includes(value)) setting[name] = value; };
            try {
                const saved = JSON.parse((window.ORDESKPrefs||localStorage).getItem(['ordesk.adjustment.visual.v617', context.accountId || 0, key].join(':')) || 'null');
                if (saved && typeof saved === 'object') {
                    ['type', 'metric', 'display', 'barStyle', 'donutStyle', 'highlight'].forEach(name => take(name, saved[name]));
                    take('period', saved.pmode);
                    Object.keys(setting.colors).forEach(name => { if (/^#[0-9a-f]{6}$/i.test(saved.colors?.[name] || '')) setting.colors[name] = saved.colors[name]; });
                    setting.source = 'Saved dashboard settings';
                }
            } catch (_) { /* Valid defaults remain available if storage is unavailable. */ }
            const panel = aovPanel(key)(root);
            if (panel) {
                take('type', panel.dataset.aovChartType);
                take('metric', panel.querySelector('[data-aov-metric][aria-pressed="true"]')?.dataset.aovMetric);
                take('display', panel.querySelector('[data-aov-display][aria-pressed="true"]')?.dataset.aovDisplay);
                take('highlight', panel.querySelector('[data-aov-hi][aria-pressed="true"]')?.dataset.aovHi);
                take('period', panel.querySelector('[data-aov-pmode][aria-pressed="true"]')?.dataset.aovPmode);
                take('barStyle', panel.querySelector('[data-aov-bar-style]')?.value);
                take('donutStyle', panel.querySelector('[data-aov-donut-style]')?.value);
                panel.querySelectorAll('[data-aov-color]').forEach(input => { if (setting.colors[input.dataset.aovColor] !== undefined && /^#[0-9a-f]{6}$/i.test(input.value)) setting.colors[input.dataset.aovColor] = input.value; });
                setting.source = 'Current tab';
            }
            result[key] = setting;
        });
        return result;
    }
    // Only what the reader changed in the Report pages editor is applied; everything else stays exactly as the dashboard draws it.
    function adjustmentOverrides(settings, baseline) {
        const out = {};
        Object.keys(settings || {}).forEach(key => {
            const diff = {}, now = settings[key], was = baseline[key] || {};
            ['type', 'metric', 'display', 'barStyle', 'donutStyle', 'highlight', 'period'].forEach(name => { if (now[name] && now[name] !== 'auto' && now[name] !== was[name]) diff[name] = now[name]; });
            Object.keys(now.colors || {}).forEach(name => { if (now.colors[name] !== was.colors?.[name]) (diff.colors = diff.colors || {})[name] = now.colors[name]; });
            if (Object.keys(diff).length) out[key] = diff;
        });
        return out;
    }
    function adjustmentLive(root, overrides, extract) {
        const specs = {};
        ADJ_PANELS.forEach(spec => { specs[spec.key] = {workspace: spec.workspace, kind: spec.kind, find: spec.find, fit: spec.fit, override: overrides[spec.key]}; });
        return resolveLive(root, specs, {parallel: true, lockStorage: true, extract}).then(live => { if (live.kpi) live.kpi.adj = true; return live; });
    }
    window.ORDESKChargesAuditReports = {eligible,sources,snapshot,render,overviewSettings,cardSettings,adjustmentSettings,adjustmentOverrides,adjustmentLive,adjustmentOrder:ADJ_PANELS.map(spec => spec.key),adjustmentTabs:Object.fromEntries(ADJ_PANELS.map(spec => [spec.key, spec.workspace]))};
})();


(function () {
    'use strict';

    const scriptUrl = new URL(document.currentScript.src, window.location.href);
    const palette = { positive: '#4d82dd', negative: '#c55353', sku: '#8056cd', records: '#168a86' };
    const dependencies = new Map();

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
            sku: panel.querySelector('[data-chart-color-series="sku"]')?.value || color('.summary-secondary-series .summary-period-bar, [data-location-bar="sku"], [data-company-summary-bar="sku"]', palette.sku),
            records: panel.querySelector('[data-chart-color-series="records"]')?.value || palette.records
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
        if (isDirectoryModule(context.module) && panel.matches('.directory-kpis')) {
            const snapshot = JSON.parse(panel.querySelector('table[data-ordesk-table-snapshot]').dataset.ordeskTableSnapshot);
            block.columns = snapshot.columns; block.rows = snapshot.rows; block.display = snapshot.display;
            block.subtitle = 'Current employees by status. Total Employees = Active + Resigned + AWOL + Terminated + Transferred.';
            return block;
        }
        // V2.706: employee report units, period scope and availability travel with the live table.
        if (isDirectoryModule(context.module) && panel.matches('[data-directory-status], [data-directory-tenure]')) {
            const table = panel.querySelector('table[data-ordesk-table-snapshot]');
            if (table) {
                const snapshot = JSON.parse(table.dataset.ordeskTableSnapshot);
                block.columns = snapshot.columns; block.rows = snapshot.rows; block.display = snapshot.display;
            }
            block.subtitle = [text(panel.querySelector('[data-status-summary], [data-tenure-summary]')),
                text(panel.querySelector('[data-status-availability]'))].filter(Boolean).join(' · ');
            if (!block.rows.length) block.empty = text(panel.querySelector('.empty')) || 'No employees match these filters.';
            return block;
        }
        if (isDirectoryModule(context.module) && panel.dataset.personnelSnapshot) {
            const snap = JSON.parse(panel.dataset.personnelSnapshot);
            if (panel.matches('[data-directory-position]') && snap.table) {
                block.columns = snap.table.columns; block.rows = snap.table.rows; block.display = snap.table.display;
                block.subtitle = snap.settings.periodLabel + '; period columns are snapshots; Total persons counts each person once.';
                return block;
            }
            const currentTable = panel.querySelector('table[data-ordesk-table-snapshot]');
            if (!snap.kpi && currentTable) {
                const table = JSON.parse(currentTable.dataset.ordeskTableSnapshot);
                block.columns = table.columns; block.rows = table.rows; block.display = table.display;
                block.subtitle = 'Current employee snapshot; Table; one count per employee.';
                return block;
            }
            const setting = snap.settings || {};
            let rows = snap.rows.slice();
            if (setting.sort === 'descending') rows.sort((a,b)=>b.employees-a.employees);
            if (setting.sort === 'ascending') rows.sort((a,b)=>a.employees-b.employees);
            const total = rows.reduce((sum,r)=>sum+r.employees,0);
            block.columns = [{key:'label',label:panel.dataset.personnelLabel || 'Indicator'}, {key:'employees',label:'Employees',numeric:true}];
            block.rows = rows;
            if (!snap.kpi) block.rows.push({label:'Total',employees:total});
            block.display = setting.display || 'total';
            if (setting.display && setting.display !== 'total') {
                block.columns[1].percentKey = 'share';
                block.rows.forEach(row=>row.share=total ? row.employees/total*100 : 0);
            }
            block.subtitle = snap.kpi ? 'Active Manpower and ACTIVE describe the same employees; indicators are not additive.' : 'Current employee snapshot; one count per employee. Chart: '+(setting.type || 'bar')+'; Display: '+block.display;
            return block;
        }
        const choice = {
            metric: panel.dataset.summaryMetric || 'qty',
            display: panel.dataset.recordDisplay || root.dataset.recordDisplay || 'total',
            colors: colors(panel)
        };
        const caption = panel.querySelector('[data-company-period-caption], [data-local-period-caption]');
        if (caption) {
            block.subtitle += ' · ' + text(caption).split(' · ')[0];
        }

        // V2.598: panels drawn by the Adjustment chart engine publish exactly what is on screen in
        // data-adj-shown, so the report uses the same rows, metrics and order the reader sees.
        const totalTables = [...panel.querySelectorAll('table[data-ordesk-table-snapshot]')];
        if (totalTables.length) {
            const tables = totalTables.map(table => JSON.parse(table.dataset.ordeskTableSnapshot));
            const sameColumns = tables.every(table => JSON.stringify(table.columns) === JSON.stringify(tables[0].columns));
            if (sameColumns) {
                block.columns = tables[0].columns;
                block.rows = tables.flatMap((table, index) => table.rows.map(row => ({...row, label: row.label + (tables.length > 1 ? ' · ' + (totalTables[index].closest('[data-year]')?.dataset.year || (index + 1)) : '')})));
                block.display = tables[0].display;
                block.chart = {...choice, display: block.display};
                return block;
            }
        }
        const adjustmentChart = panel.querySelector('[data-adj-shown]');
        if (adjustmentChart) {
            let shown = null;
            try { shown = JSON.parse(adjustmentChart.dataset.adjShown); } catch (_) { shown = null; }
            if (shown && Array.isArray(shown.rows) && Array.isArray(shown.metricDefs)) {
                const keys = shown.metricDefs.map(def => def.key);
                // V2.676: a share is measured against its own series, as the dashboard does: when the rows carry a year (periods of several years compared),
                // every year is its own series. The share is a NUMBER (percent / 100 in the workbook); V2.675 wrote the text "9.82%", which became NaN in Excel.
                const bases = {};
                const baseOf = (row, key) => bases[(row.year || '') + '|' + key];
                shown.rows.forEach(row => keys.forEach(key => {
                    const id = (row.year || '') + '|' + key;
                    bases[id] = (bases[id] || 0) + (row[key] === null || row[key] === undefined ? 0 : Math.abs(Number(row[key])));
                }));
                block.columns = [{ key: 'label', label: shown.seriesNoun === 'group' ? 'Group' : 'Period' }].concat(
                    shown.metricDefs.map(def => ({ key: def.key, label: def.label, numeric: true, percentKey: def.key + 'Pct' }))
                );
                block.rows = shown.rows.map(row => {
                    const out = { label: row.full_label || row.label };
                    keys.forEach(key => {
                        const value = row[key] === null || row[key] === undefined ? null : Math.round(Number(row[key]) * 100) / 100;
                        out[key] = value;
                        out[key + 'Pct'] = value === null || !(baseOf(row, key) > 0) ? null : Math.round(10000 * value / baseOf(row, key)) / 100;
                    });
                    return out;
                });
                if (shown.period) block.subtitle += ' · ' + shown.period;
                choice.metric = shown.metric === 'both' ? 'qty' : shown.metric;
                choice.display = shown.display || choice.display;
                block.display = choice.display;
                block.chart = choice;
                return block;
            }
        }

        if (panel.classList.contains('adjustment-kpi-panel')) {
            block.title = 'KPI Summary';
            block.columns = [{ key: 'label', label: 'Indicator' }, { key: 'value', label: 'Value', numeric: true, percentKey: 'valuePct' }, { key: 'basis', label: 'Basis' }];
            panel.querySelectorAll('.adjustment-kpi-grid').forEach((grid, index) => {
                grid.querySelectorAll('.adjustment-kpi').forEach(card => {
                    const body = card.querySelector('div');
                    const label = text(body?.querySelector('span'));
                    block.rows.push({
                        label: /^(Total )?Records$/.test(label) ? label : (grid.classList.contains('adjustment-sku-grid') ? 'SKU · ' : grid.hasAttribute('data-label-plain') ? '' : 'Quantity · ') + label,
                        value: sourceValue(body?.querySelector('strong')),
                        valuePct: percentage(body?.querySelector('strong')),
                        basis: text(body?.querySelector('small'))
                    });
                });
            });
        } else if (panel.querySelector('[data-summary-graph-period]')) {
            const hasRecords = panel.hasAttribute('data-summary-records');
            block.columns = metricColumns(false);
            if (hasRecords) block.columns.push({key:'records',label:'Records',numeric:true,percentKey:'recordsPct'});
            [...panel.querySelectorAll('[data-summary-graph-period]')].filter(plot => panel.dataset.summaryDomain || !(plot.closest('.summary-period-card') || {}).hidden).forEach(plot => {
                block.rows.push({
                    label: plot.dataset.periodTitle || text(plot.nextElementSibling),
                    qty: plot.dataset.qtyAvailable === '0' ? null : numeric(plot.dataset.qty),
                    sku: plot.dataset.skuAvailable === '0' ? null : numeric(plot.dataset.sku),
                    qtyPct: numeric((plot.dataset.qtyPercent || '').replace('%', '')),
                    skuPct: numeric((plot.dataset.skuPercent || '').replace('%', '')),
                    records: hasRecords && plot.dataset.recordsAvailable !== '0' ? numeric(plot.dataset.records) : null,
                    recordsPct: hasRecords && plot.dataset.recordsAvailable !== '0' ? numeric((plot.dataset.recordsPercent || '').replace('%', '')) : null
                });
            });
            block.chart = choice;
        } else if (panel.querySelector('[data-location-row]')) {
            block.columns = metricColumns(true);
            if(panel.hasAttribute('data-summary-records'))block.columns.find(c=>c.key==='records').percentKey='recordsPct';
            const elements = [...panel.querySelectorAll('[data-location-row]')];
            const recordBase = elements.reduce((sum,row)=>sum+(numeric(row.dataset.locationRecords)||0),0);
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
                    records: sourceValue(row.querySelector('.location-records')),
                    recordsPct: recordBase?100*(numeric(row.dataset.locationRecords)||0)/recordBase:0
                });
            });
            block.chart = choice;
        } else if (panel.querySelector('[data-company-summary-name]')) {
            block.columns = metricColumns(true);
            const company = root.querySelector('[data-summary-domain="company"]');
            const plots = new Map([...company?.querySelectorAll('[data-summary-graph-period]') || []].map(plot => [plot.dataset.periodTitle, plot]));
            panel.querySelectorAll('[data-company-summary-name]').forEach(row => {
                const plot = plots.get(row.dataset.companySummaryName);
                // V2.676: the row's own Qty and SKU (the numbers the card shows) when the Company Performance chart does not publish them.
                const own = selector => { const node = row.querySelector(selector); return node ? sourceValue(node) : null; };
                block.rows.push({
                    label: row.dataset.companySummaryName,
                    qty: plot ? (plot.dataset.qtyAvailable === '0' ? null : numeric(plot.dataset.qty)) : own('[data-company-summary-qty]'),
                    sku: plot ? (plot.dataset.skuAvailable === '0' ? null : numeric(plot.dataset.sku)) : own('[data-company-summary-sku]'),
                    qtyPct: numeric((plot?.dataset.qtyPercent || '').replace('%', '')),
                    skuPct: numeric((plot?.dataset.skuPercent || '').replace('%', '')),
                    records: sourceValue(row.querySelector('[data-company-summary-records]'))
                });
            });
            block.chart = { metric: company?.dataset.summaryMetric || 'qty', display: company?.dataset.recordDisplay || 'total', colors: colors(panel) };
        } else if (panel.querySelector('table')) {
            const table = panel.querySelector('table');
            block.columns = [...table.querySelectorAll('thead th')].map((cell, index) => ({ key: 'c' + index, label: text(cell) }));
            table.querySelectorAll('tbody tr, tfoot tr').forEach(row => {
                const cells = [...row.children];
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
        if (context.version !== 1 || !context.sections || !(['adjustment','charges','dorm','audit_calendar','mis_calendar','admin_calendar'].includes(context.module) || isDirectoryModule(context.module)) || context.workspace !== root.dataset.workspace) {
            throw new Error('Reload the dashboard before downloading this report.');
        }
        const generated = new Date();
        context.generated = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', dateStyle: 'long', timeStyle: 'short' }).format(generated);
        context.filenameStamp = generated.toISOString().replace(/[:.]/g, '-');
        context.chartView = context.module === 'charges' ? context.chartView : root.dataset.dashChart === 'table' ? 'Table' : 'Bar';
        context.rootData = Object.fromEntries(Object.entries(root.dataset).filter(([key]) => key.startsWith('dash') || key === 'recordDisplay'));
        if (auditMode(root)) return window.ORDESKChargesAuditReports.snapshot(root, context, reportChartSettings);
        const panels = selectedPanels(root);
        if (!panels.length) throw new Error('Select at least one report section.');
        const blocks = panels.map(panel => {
            const block = context.module === 'charges' ? extractCharges(panel, root, context) : extractPanel(panel, root, context);
            const order = panel.querySelector('[data-dashboard-sort]');
            if (order) block.subtitle += ' · Sort: ' + order.selectedOptions[0].textContent;
            return block;
        });
        if (!blocks.length) blocks.push({ title: 'No visible widgets', columns: [], rows: [], empty: 'All widgets are hidden. Enable widgets in Management to include them in this report.' });
        const rowCount = blocks.reduce((sum, block) => sum + block.rows.length, 0);
        if (rowCount > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        return { context, blocks, visualCards: visualCards(panels, blocks, context) };
    }

    function loadDependency(name) {
        if (name === 'zip' && window.JSZip) return Promise.resolve();
        if (name === 'canvas' && window.html2canvas) return Promise.resolve();
        if (name === 'pdf' && window.PDFLib) return Promise.resolve();
        if (name === 'pptx' && window.PptxGenJS) return Promise.resolve();
        if (!dependencies.has(name)) {
            const files = { canvas: 'vendor/report/html2canvas-1.4.1.min.js', zip: 'vendor/report/jszip-3.10.1.min.js', pdf: 'vendor/report/pdf-lib-1.17.1.min.js', pptx: 'vendor/report/pptxgenjs-4.0.1.min.js' };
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

    function excelStyle(column, value, module) {
        if (column?.percentage) return 3;
        if (typeof value !== 'number') return 0;
        if (/records|sku|count|blank quantity/i.test(column?.label || '')) return 4;
        if (module === 'charges' && /amount|charges|outstanding|settled|^Q[1-4]$|^Total$/i.test(column?.label || '')) return 5;
        return 2;
    }

    function cell(value, reference, style) {
        if (value === null || value === undefined || value === '') return '<c r="' + reference + '" s="' + style + '"/>';
        if (typeof value === 'number' && Number.isFinite(value)) return '<c r="' + reference + '" s="' + style + '"><v>' + value + '</v></c>';
        return '<c r="' + reference + '" s="' + style + '" t="inlineStr"><is><t xml:space="preserve">' + xml(value) + '</t></is></c>';
    }

    function workbookSheets(snapshot) {
        const metadataRows = [
            ['Report', 'ORDESK ' + snapshot.context.reportTitle],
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
        return sheets;
    }

    async function createExcel(snapshot) {
        await loadDependency('zip');
        const zip = new window.JSZip();
        const sheets = workbookSheets(snapshot);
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
                content += '<row r="' + number + '">' + row.map((value, i) => cell(value, columnName(i) + number, excelStyle(sheet.columns[i], value, snapshot.context.module))).join('') + '</row>';
            });
            content += '</sheetData><autoFilter ref="A1:' + columnName(sheet.columns.length - 1) + Math.max(1, sheet.rows.length + 1) + '"/></worksheet>';
            zip.file('xl/worksheets/sheet' + id + '.xml', content);
        });
        relationships += '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        zip.file('[Content_Types].xml', types + '</Types>');
        zip.file('xl/workbook.xml', workbook + '</sheets></workbook>');
        zip.file('xl/_rels/workbook.xml.rels', relationships);
        zip.file('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        zip.file('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="'+(snapshot.workbookPesoOff?'#,##0.00;[Red]-#,##0.00':'₱#,##0.00;[Red]-₱#,##0.00')+'"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF244A95"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="10" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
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

    const selections = new Map();
    function reportRoot() { return document.querySelector('[data-ordesk-report-root]'); }
    function selectionKey(root) {
        const context = JSON.parse(root.dataset.reportContext);
        return 'ordesk-report-v518:' + context.accountId + ':' + context.module + ':' + context.workspace;
    }
    function visiblePanels(root) {
        return [...root.querySelectorAll('[data-report-section-id]')].filter(panel => !panel.hidden && !panel.classList.contains('dash-widget-hidden') && getComputedStyle(panel).display !== 'none');
    }
    function currentSelection(root) {
        const key = selectionKey(root);
        if (!selections.has(key)) {
            let saved;
            try { saved = JSON.parse(sessionStorage.getItem(key)); } catch (_) { /* private browser storage may be unavailable */ }
            const available = visiblePanels(root).map(panel => panel.dataset.reportSectionId);
            selections.set(key, new Set(Array.isArray(saved) ? saved.filter(id => available.includes(id)) : available.slice(0, 3)));
        }
        return selections.get(key);
    }
    function remember(root) {
        try { sessionStorage.setItem(selectionKey(root), JSON.stringify([...currentSelection(root)])); } catch (_) { /* selection still works for this page */ }
    }
    function auditMode(root) {
        return Boolean(root && dialog?.open && dialog.querySelector('input[name="report-layout"]:checked')?.value === 'audit'
            && window.ORDESKChargesAuditReports?.eligible(root));
    }
    function selectedPanels(root) {
        return auditMode(root) ? window.ORDESKChargesAuditReports.sources(root)
            : visiblePanels(root).filter(panel => currentSelection(root).has(panel.dataset.reportSectionId));
    }
    let reportChartSettings = {}, reportChartBaseline = {}, reportGraph = 'trend';
    let reportGraphTypes = {trend:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},category:{gauge:'Semi-donut',bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},business:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},summary:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},branch:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'},area:{bar:'Bar',horizontal:'Horizontal Bar',line:'Line',table:'Table'}};
    let reportGraphTitles = {trend:'Charges Trend',category:'Category Breakdown',business:'SW / Ocampos Breakdown',summary:'Charges Summary',branch:'Branch / Section Performance',area:'Area / H.O Performance'};
    /* V2.586: Page-first report options. Pick a page, then change only what that page shows. */
    let reportPageDefs = [
        {id:1, title:'Executive Overview', summary:'KPIs · Charges Trend · SW / Ocampos', graphs:['trend','business']},
        {id:2, title:'Category & Summary', summary:'Category Breakdown · Charges Summary', graphs:['category','summary']},
        {id:3, title:'Area & Branch', summary:'Area / H.O · Branch / Section', graphs:['area','branch']},
        {id:4, title:'Company KPI Cards', summary:'One card for every company', cards:true}
    ];
    let reportGraphShort = {trend:'Charges Trend', business:'SW / Ocampos', category:'Category', summary:'Charges Summary', area:'Area / H.O', branch:'Branch / Section'};
    // V2.656: the Adjustment Report pages. Same editor, same behaviour; the pages group the Adjustment dashboard tabs and the settings are the
    // panels' own Graph Options (Chart Type, Bar / Donut style, Graph Data Qty / SKU / Records, Display, period, colors).
    const adjustmentPageDefs = [
        {id:1, title:'Executive Overview', summary:'KPIs · Adjustment Summary · SW / Ocampos', graphs:['summary','business-group']},
        {id:2, title:'Trends', summary:'Monthly / Quarterly Calculation', graphs:[], note:'This page is the Monthly / Quarterly Calculation table. It follows your dashboard (Trend Period) and has no chart settings.'},
        {id:3, title:'Company & Location', summary:'Company Performance · Company Summary · Locations · SW / Ocampos Breakdown', graphs:['company','locations','business-group-breakdown']},
        {id:4, title:'Analysis', summary:'Type · Reason · Inventory Category', graphs:['type','reason','category']},
        {id:5, title:'Management', summary:'Management Summary · Warehouse · Source', graphs:['warehouse','source']}
    ];
    const adjustmentGraphShort = {summary:'Adjustment Summary','business-group':'SW / Ocampos',company:'Company Performance',locations:'Locations','business-group-breakdown':'SW / Ocampos Breakdown',type:'Type',reason:'Reason',category:'Category',warehouse:'Warehouse',source:'Source'};
    function useReportProfile() {
        if (reportModule() !== 'adjustment') return;
        reportPageDefs = adjustmentPageDefs;
        reportGraphShort = adjustmentGraphShort;
        reportGraphTitles = adjustmentGraphShort;
        reportGraphTypes = Object.fromEntries(Object.keys(adjustmentGraphShort).map(key => [key, {bar:'Bar',horizontal:'Horizontal Bar',line:'Line',gauge:'Semi-donut',table:'Table'}]));
    }
    function adjustmentControlsMarkup() {
        const switchOf = (name, pairs) => '<div class="report-chart-switch">' + pairs.map(([key, label]) => '<button type="button" data-report-setting="' + name + '" data-report-value="' + key + '">' + label + '</button>').join('') + '</div>';
        return '<div class="report-chart-editor report-page-controls" data-page-controls>'
            + '<p data-chart-source></p>'
            + '<label>Chart Type<select data-report-setting="type"></select></label>'
            + '<label data-report-bar-style hidden>Bar style<select data-report-setting="barStyle"><option value="extruded">Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>'
            + '<label data-report-donut-style hidden>Donut style<select data-report-setting="donutStyle"><option value="tilt">Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>'
            + '<fieldset data-report-highlight hidden><legend>Highlight highest</legend>' + switchOf('highlight', [['on', 'ON'], ['off', 'OFF']]) + '</fieldset>'
            + '<fieldset><legend>Graph Data</legend>' + switchOf('metric', [['qty', 'Qty'], ['sku', 'SKU'], ['records', 'Records'], ['both', 'Qty + SKU']]) + '</fieldset>'
            + '<fieldset><legend>Display</legend>' + switchOf('display', [['total', 'Total'], ['percent', '%'], ['both', 'Total + %']]) + '</fieldset>'
            + '<details class="report-more"><summary>More options</summary>'
            + '<fieldset data-report-period hidden><legend>Compare by</legend>' + switchOf('period', [['monthly', 'Monthly'], ['quarterly', 'Quarterly']]) + '</fieldset>'
            + '<details class="report-chart-colors"><summary>Colors</summary><div data-report-colors></div></details></details>'
            + '<div class="report-chart-actions"><button class="btn btn-light" type="button" data-reset-report-page>Reset graph</button><button class="btn btn-light" type="button" data-report-done>Done</button></div></div>';
    }
    let activeReportPage = 0;
    function reportEditorMarkup() {
        useReportProfile();
        const controls = `<div class="report-chart-editor report-page-controls" data-page-controls>
            <p data-chart-source></p>
            <label>Chart Type<select data-report-setting="type"></select></label>
            <label data-report-bar-style hidden>Bar style<select data-report-setting="barStyle"><option value="extruded">Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>
            <label data-report-donut-style hidden>Donut style<select data-report-setting="donutStyle"><option value="tilt">Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>
            <fieldset data-report-highlight hidden><legend>Highlight highest</legend><div class="report-chart-switch">${[['on','ON'],['off','OFF']].map(([key,label])=>`<button type="button" data-report-setting="highlight" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <fieldset data-report-axis hidden><legend>Side axis</legend><div class="report-chart-switch">${[['amount','Amount'],['percent','%']].map(([key,label])=>`<button type="button" data-report-setting="axis" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <fieldset><legend>Show</legend><div class="report-chart-switch">${[['amount','Amount'],['records','Records'],['both','Both']].map(([key,label])=>`<button type="button" data-report-setting="metric" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <fieldset><legend>Values</legend><div class="report-chart-switch">${[['total','Total'],['percent','%'],['both','Total + %']].map(([key,label])=>`<button type="button" data-report-setting="display" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
            <details class="report-more"><summary>More options</summary>
                <fieldset data-report-line-labels hidden><legend>Value labels</legend><div class="report-chart-switch">${[['on','ON'],['off','OFF']].map(([key,label])=>`<button type="button" data-report-setting="valueLabels" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
                <label data-report-topn hidden>Show<select data-report-setting="topN"><option value="default">Default</option><option value="10">Top 10</option><option value="20">Top 20</option><option value="50">Top 50</option><option value="all">All</option></select></label>
                <fieldset data-report-peso hidden><legend>Peso sign</legend><div class="report-chart-switch">${[['on','ON'],['off','OFF']].map(([key,label])=>`<button type="button" data-report-setting="peso" data-report-value="${key}">${label}</button>`).join('')}</div></fieldset>
                <div data-report-trend-settings><label>Compare by<select data-report-setting="period"><option value="monthly">Monthly</option><option value="quarterly">Quarterly</option></select></label><label hidden>Period scope<select data-report-setting="periodScope" data-report-period-scope></select></label><label data-report-dataset-control>Data<select data-report-setting="trendData"><option value="total">Total Charges</option><option value="employee">Employee Charges</option></select></label></div>
                <label>Order<select data-report-setting="sort"><option value="default">Default order</option><option value="descending">Highest to Lowest</option><option value="ascending">Lowest to Highest</option></select></label>
                <details class="report-chart-colors"><summary>Colors</summary><div data-report-colors></div></details>
            </details>
            <div class="report-chart-actions"><button class="btn btn-light" type="button" data-reset-report-page>Reset graph</button><button class="btn btn-light" type="button" data-report-done>Done</button></div></div>`;
        const editorControls = reportModule() === 'adjustment' ? adjustmentControlsMarkup() : controls;
        const cardsControls = `<div class="report-chart-editor report-page-controls report-cards-editor">
            <p>By default this page follows what you chose in Company KPI Cards.</p>
            <label>Show<select data-report-cards="show"><option value="">Follow Company KPI Cards</option><option value="all">All companies</option><option value="active">With activity only</option></select></label>
            <label>Sort<select data-report-cards="sort"><option value="">Follow Company KPI Cards</option><option value="amount_desc">Highest amount</option><option value="amount_asc">Lowest amount</option><option value="records_desc">Most records</option><option value="name_asc">Company A–Z</option><option value="change_desc">Biggest increase (2+ years)</option><option value="change_asc">Biggest decrease (2+ years)</option></select></label>
            <label>Mini trend<select data-report-cards="trend"><option value="">Follow Company KPI Cards</option><option value="monthly">Monthly</option><option value="quarterly">Quarterly</option><option value="off">Off</option></select></label>
            <button class="btn btn-light" type="button" data-reset-report-cards>Reset this page</button></div>`;
        return `<div data-report-chart-tools hidden><h3 class="report-pages-title">Report pages</h3>
            <p class="report-chart-status" data-chart-status></p>
            <div class="report-pages">${reportPageDefs.map(page=>`<section class="report-page-card" data-report-page="${page.id}">
                <button type="button" class="report-page-head" data-report-page-toggle="${page.id}" aria-expanded="false" aria-controls="reportPageBody${page.id}"><span class="report-page-num">${page.id}</span><span class="report-page-text"><strong>${page.title}</strong><small data-page-summary>${page.summary}</small></span><span class="report-page-badge" data-page-badge hidden>Edited</span><span class="report-page-chev" aria-hidden="true"></span></button>
                <div class="report-page-body" id="reportPageBody${page.id}" data-page-body hidden>${page.cards ? cardsControls : page.note ? '<p class="report-chart-status">' + page.note + '</p>' : ''}</div></section>`).join('')}</div>
            <div hidden data-controls-store>${editorControls}</div></div>`;
    }
    function pageEdited(page) {
        if (page.cards) {
            const settings = window.ORDESKChargesAuditReports.cardSettings;
            return Boolean(settings.show || settings.sort || settings.trend);
        }
        return page.graphs.some(key => JSON.stringify(reportChartSettings[key]) !== JSON.stringify(reportChartBaseline[key]));
    }
    function updateReportPages() {
        const tools = dialog.querySelector('[data-report-chart-tools]');
        if (!tools || !currentRoot) return;
        let edited = 0;
        reportPageDefs.forEach(page => {
            const on = pageEdited(page);
            if (on) edited++;
            const badge = tools.querySelector('[data-report-page="' + page.id + '"] [data-page-badge]');
            if (badge) badge.hidden = !on;
        });
        tools.querySelector('[data-chart-status]').textContent = edited
            ? edited + ' page' + (edited === 1 ? '' : 's') + ' customized for this report. The other pages follow your dashboard.'
            : 'Every page follows your dashboard settings. Open a page to change how it looks.';
        let companyCount = NaN;
        try { companyCount = (JSON.parse(currentRoot.querySelector('[data-audit-part="company_kpi"]')?.dataset.auditModel || '{}').cards?.companies || []).length; } catch (_) { /* summary stays generic */ }
        const summary = tools.querySelector('[data-report-page="4"] [data-page-summary]');
        if (summary && companyCount > 0) summary.textContent = companyCount + ' compan' + (companyCount === 1 ? 'y' : 'ies') + ' · up to 15 cards per page';
    }
    function openReportPage(id) {
        const tools = dialog.querySelector('[data-report-chart-tools]');
        activeReportPage = id;
        tools.querySelectorAll('[data-report-page]').forEach(card => {
            const open = Number(card.dataset.reportPage) === id;
            card.classList.toggle('is-open', open);
            card.querySelector('[data-report-page-toggle]').setAttribute('aria-expanded', String(open));
            card.querySelector('[data-page-body]').hidden = !open;
        });
        const page = reportPageDefs.find(item => item.id === id);
        if (!page) return;
        if (!page.cards && page.graphs.length) {
            if (!page.graphs.includes(reportGraph)) reportGraph = page.graphs[0];
            const body = tools.querySelector('[data-report-page="' + id + '"] [data-page-body]');
            body.querySelector('[data-page-picker]')?.remove();
            if (page.graphs.length > 1) {
                const picker = element('div', 'report-page-picker');
                picker.dataset.pagePicker = '';
                picker.setAttribute('role', 'group');
                picker.setAttribute('aria-label', 'Chart on this page');
                page.graphs.forEach(key => { const button = element('button', '', reportGraphShort[key]); button.type = 'button'; button.dataset.pageGraph = key; picker.append(button); });
                body.prepend(picker);
            }
            const controls = tools.querySelector('[data-page-controls]');
            if (controls) body.append(controls);
            populateReportEditor();
        }
        // Show the page being edited when a current preview exists.
        const previewPages = dialog.querySelectorAll('.report-preview-page').length;
        if (id && previewPages) { previewIndex = Math.min(id - 1, previewPages - 1); navigatePreview(); }
    }
    function populateAdjustmentEditor() {
        const setting = reportChartSettings[reportGraph];
        if (!setting) return;
        const tools = dialog.querySelector('[data-report-chart-tools]');
        tools.querySelectorAll('[data-page-graph]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.pageGraph === reportGraph)));
        tools.querySelector('[data-chart-source]').textContent = setting.source === 'Report default' ? 'Using the dashboard default for this chart.' : 'Starts from your ' + String(setting.source).toLowerCase() + '.';
        const showFor = (selector, types) => { const holder = tools.querySelector(selector); if (holder) holder.hidden = !types.includes(setting.type); };
        showFor('[data-report-bar-style]', ['bar', 'auto']);
        showFor('[data-report-donut-style]', ['gauge']);
        showFor('[data-report-highlight]', ['table']);
        const period = tools.querySelector('[data-report-period]');
        if (period) period.hidden = reportGraph === 'summary';
        const types = tools.querySelector('[data-report-setting="type"]');
        types.replaceChildren();
        Object.entries({auto:'As the dashboard draws it',bar:'Bar',horizontal:'Horizontal Bar',line:'Line',gauge:'Semi-donut',table:'Table'})
            .filter(([key]) => key !== 'auto' || reportChartBaseline[reportGraph]?.type === 'auto')
            .forEach(([key, label]) => { const option = element('option', '', label); option.value = key; types.append(option); });
        tools.querySelectorAll('select[data-report-setting]').forEach(select => { select.value = setting[select.dataset.reportSetting]; });
        tools.querySelectorAll('button[data-report-setting]').forEach(button => button.setAttribute('aria-pressed', String(setting[button.dataset.reportSetting] === button.dataset.reportValue)));
        updateReportPages();
        const colorList = tools.querySelector('[data-report-colors]');
        colorList.replaceChildren();
        [['qty', 'Qty'], ['negative', 'Negative Qty'], ['sku', 'SKU'], ['records', 'Records']].forEach(([key, label]) => {
            const wrap = element('label', '', label), input = element('input');
            input.type = 'color'; input.value = setting.colors[key];
            input.dataset.reportColorMap = 'colors'; input.dataset.reportColorKey = key;
            input.setAttribute('aria-label', label + ' report color');
            wrap.append(input); colorList.append(wrap);
        });
    }
    function populateReportEditor() {
        if (reportModule() === 'adjustment') { populateAdjustmentEditor(); return; }
        const setting = reportChartSettings[reportGraph];
        if (!setting) return;
        const tools=dialog.querySelector('[data-report-chart-tools]');
        tools.querySelectorAll('[data-page-graph]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.pageGraph===reportGraph)));
        tools.querySelector('[data-chart-source]').textContent=setting.source==='Report default'?'Using the report default for this chart.':'Starts from your '+String(setting.source).replace(/^Saved /,'').replace(/ settings$/i,'').toLowerCase()+' settings.';
        const showFor=(selector,types)=>{const holder=tools.querySelector(selector);if(holder)holder.hidden=!types.includes(setting.type);};
        showFor('[data-report-line-labels]',['bar','line']);showFor('[data-report-bar-style]',['bar']);showFor('[data-report-donut-style]',['gauge']);showFor('[data-report-highlight]',['table']);showFor('[data-report-axis]',['bar','line']);showFor('[data-report-topn]',['bar','horizontal','table']);
        const peso=tools.querySelector('[data-report-peso]');if(peso)peso.hidden=setting.metric==='records';
        const types=tools.querySelector('[data-report-setting="type"]');types.replaceChildren();
        Object.entries(reportGraphTypes[reportGraph]).forEach(([key,label])=>{const option=element('option','',label);option.value=key;types.append(option);});
        tools.querySelectorAll('select[data-report-setting]').forEach(select=>select.value=setting[select.dataset.reportSetting]);
        tools.querySelectorAll('button[data-report-setting]').forEach(button=>button.setAttribute('aria-pressed',String(setting[button.dataset.reportSetting]===button.dataset.reportValue)));
        tools.querySelector('[data-report-trend-settings]').hidden=false;
        tools.querySelector('[data-report-dataset-control]').hidden = reportGraph !== 'trend';
        const graph=JSON.parse(currentRoot.querySelector('[data-audit-part="'+reportGraph+'"]')?.dataset.auditModel||'{}').graphChoices;
        const scope=tools.querySelector('[data-report-period-scope]');scope.replaceChildren();scope.closest('label').hidden=true;setting.periodScope='all';
        const all=element('option','','All filtered periods');all.value='all';scope.append(all);
        Object.entries(graph?.periodOptions?.[setting.period]||{}).forEach(([value,label])=>{const option=element('option','',label);option.value=value;scope.append(option);});
        if(![...scope.options].some(option=>option.value===setting.periodScope))setting.periodScope='all';scope.value=setting.periodScope;

        updateReportPages();
        const colorList=tools.querySelector('[data-report-colors]');colorList.replaceChildren();
        const addColor=(map,key,label,value)=>{
            const wrap=element('label','',label),input=element('input');input.type='color';input.value=value;
            input.dataset.reportColorMap=map;input.dataset.reportColorKey=key;input.setAttribute('aria-label',label+' report color');wrap.append(input);colorList.append(wrap);
        };
        const model=JSON.parse(currentRoot.querySelector('[data-audit-part="kpi"]')?.dataset.auditModel || '{"series":[]}');
        const quarterBars=['branch','area'].includes(reportGraph)
            && (setting.type==='bar' || (setting.type==='horizontal' && setting.rowMode==='every'))
            && setting.period==='quarterly';
        if (!quarterBars) Object.entries(setting.colors).forEach(([key,value])=>addColor('colors',key,key==='positive'?'Positive Amount':key==='negative'?'Negative Amount':'Records',value));
        const groupLine=['branch','area'].includes(reportGraph) && setting.type==='line';
        if (quarterBars && graph) {
            const choice=window.ORDESKChargesGraphChoices.resolve(graph,setting);
            (choice.series || []).forEach(year=>addColor('quarterColors',year.id,year.label+' bars',
                setting.quarterColors?.[year.id] || quarterDefault(year)));
        } else if (groupLine) {
            const part=JSON.parse(currentRoot.querySelector('[data-audit-part="'+reportGraph+'"]')?.dataset.auditModel||'{"rows":[]}');
            const rows=Array.isArray(setting.selectedGroups)
                ? part.rows.filter(row=>setting.selectedGroups.includes(row.label)) : part.rows.slice(0,3);
            rows.forEach(row=>addColor('categoryColors',row.label,row.label,
                setting.categoryColors[row.label]||setting.colors.positive));
        } else model.series.forEach((year,index)=>addColor('yearColors',year.id,year.label,
            setting.yearColors[year.id]||['#4c80df','#a6c2f1','#168a86','#8056cd','#d9a22b'][index%5]));
        if(reportGraph==='category') {
            const categories=JSON.parse(currentRoot.querySelector('[data-audit-part="category"]')?.dataset.auditModel || '{"rows":[]}');
            categories.rows.forEach(row=>addColor('categoryColors',row.label,row.label,setting.categoryColors[row.label]||(/lost/i.test(row.label)?'#d95b66':/^sr/i.test(row.label)?'#8054cc':/account/i.test(row.label)?'#d49c22':'#8197b5')));
        }
    }
    function resetCardSettings() {
        const settings=window.ORDESKChargesAuditReports.cardSettings;settings.show=settings.sort=settings.trend=null;
        dialog.querySelectorAll('[data-report-cards]').forEach(select=>{select.value='';});
        updateReportPages();
    }
    function initializeReportEditor() {
        if(!window.ORDESKChargesAuditReports.eligible(currentRoot))return;
        const adjustment=reportModule()==='adjustment';
        reportChartBaseline=adjustment?window.ORDESKChargesAuditReports.adjustmentSettings(currentRoot):window.ORDESKChargesAuditReports.overviewSettings(currentRoot);
        reportChartSettings=JSON.parse(JSON.stringify(reportChartBaseline));reportGraph=adjustment?reportPageDefs[0].graphs[0]:'trend';resetCardSettings();
        populateReportEditor();
    }

    async function adjustmentSnapshot(root) {
        if (!root || root.getAttribute('aria-busy') === 'true') throw new Error('Wait for the dashboard to finish loading.');
        const context = JSON.parse(root.dataset.reportContext || '{}');
        if (context.version !== 1 || !context.sections || context.module !== 'adjustment' || context.workspace !== root.dataset.workspace) throw new Error('Reload the dashboard before downloading this report.');
        const engine = window.ORDESKChargesAuditReports;
        const generated = new Date();
        context.generated = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', dateStyle: 'long', timeStyle: 'short' }).format(generated);
        context.filenameStamp = generated.toISOString().replace(/[:.]/g, '-');
        context.chartView = 'Audit Report';
        context.rootData = Object.fromEntries(Object.entries(root.dataset).filter(([key]) => key.startsWith('dash') || key === 'recordDisplay'));
        const overrides = engine.adjustmentOverrides(reportChartSettings, reportChartBaseline);
        const live = await engine.adjustmentLive(root, overrides, (panel, doc) => extractPanel(panel, doc.querySelector('[data-ordesk-report-root]') || root, context));
        if (!engine.adjustmentOrder.some(key => live[key])) throw new Error('No Adjustment panels are visible. Enable widgets in Management, then update the preview.');
        const blocks = engine.adjustmentOrder.map(key => live[key]?.block).filter(Boolean);
        if (blocks.reduce((sum, block) => sum + block.rows.length, 0) > 20000) throw new Error('Narrow the report filters before downloading this summary.');
        // V2.674: a tab that gave no panel at all (its data is still being prepared, or all its widgets are hidden) is named in the preview note, never silently dropped.
        const tabNames = {overview: 'Overview', trends: 'Trends', location_company: 'Location & Company', analysis: 'Analysis', management: 'Management'};
        const missingTabs = Object.keys(tabNames).filter(tab => { const keys = Object.keys(engine.adjustmentTabs).filter(key => engine.adjustmentTabs[key] === tab); return keys.length && !keys.some(key => live[key]); }).map(tab => tabNames[tab]);
        return {context: {...context, reportLayout: 'audit', dataScope: 'Current applied dashboard filters and visible widgets, copied from the Adjustment dashboard tabs. Dashboard records follow the existing posted-record scope.'}, blocks, visualCards: [], adjustmentLive: live, adjustmentMissingTabs: missingTabs};
    }
    // V2.655: modules whose Download Report can make PowerPoint / JPEG slides (one panel per slide). Same list as odr_validate_request().
    function reportSlides() { return ['charges', 'adjustment'].includes(reportModule()); }
    function reportModule() { try { return JSON.parse(currentRoot.dataset.reportContext || '{}').module || ''; } catch (_) { return ''; } }
    function syncLayout() {
        const audit = auditMode(currentRoot);
        const charges=reportModule()==='charges',slides=reportSlides();
        dialog.querySelector('[data-ppt-format]').hidden=!slides;
        dialog.querySelector('[data-jpg-format]').hidden=!slides;
        dialog.querySelector('[data-png-format]').hidden=charges;
        if(dialog.querySelector('input[name="report-format"]:checked').closest('label').hidden)dialog.querySelector('input[name="report-format"][value="'+(slides?'pptx':'pdf')+'"]').checked=true;
        dialog.querySelector('[data-audit-included]').hidden = !audit;
        dialog.querySelector('[data-custom-content]').hidden = audit;
        dialog.querySelector('[data-content-title]').textContent = audit ? 'Report filters' : 'Report content';
        dialog.querySelector('[data-report-chart-tools]').hidden = !audit;
    }
    let previewIndex = 0;
    function navigatePreview(delta = 0) {
        const pages = [...dialog.querySelectorAll('.report-preview-page')];
        previewIndex = Math.max(0, Math.min(pages.length - 1, previewIndex + delta));
        const paginated = dialog.dataset.auditEnabled === 'true';
        pages.forEach((page, index) => {page.hidden = paginated && index !== previewIndex;});
        const nav = dialog.querySelector('[data-page-navigation]');
        nav.hidden = !paginated || !pages.length;
        nav.querySelector('[data-page-position]').textContent = 'Page ' + (previewIndex + 1) + ' of ' + pages.length;
        nav.querySelector('[data-page-prev]').disabled = previewIndex === 0;
        nav.querySelector('[data-page-next]').disabled = previewIndex >= pages.length - 1;
        if (paginated) dialog.querySelector('.report-preview').scrollTop = 0;
    }

    function visualCards(panels, blocks, context) {
        return panels.flatMap((panel, index) => {
            const clone = panel.cloneNode(true);
            preserveDrawing(panel, clone);
            // Calculation tables that only feed Excel / PDF (Audit Calendar chart cards) are never drawn on a card.
            clone.querySelectorAll('[data-export-only]').forEach(element => element.remove());
            // The dashboard's grey year chip is a header, not a series: in the report it read as a legend entry ("2026").
            if (isAcalModule(context.module)) clone.querySelectorAll('.cov-legend > .cov-year-chip').forEach(chip => { if (/^\d{4}$/.test(chip.textContent.trim())) chip.remove(); });
            if (isDirectoryModule(context.module)) {
                // V2.713: the search row, quick filters and notes are screen controls; the Filters strip and Graph Options (details) are stripped below.
                clone.querySelectorAll('.adir-tenure-quick, .adir-tenure-controls, .adir-tenure-tools, .adir-tenure-note, .adir-tenure-insights, .adir-period-toolbar, .adir-status-toolbar').forEach(element => element.remove());
                // V2.712: tenure bars are buttons on screen; the generic button strip below would delete them from the report.
                clone.querySelectorAll('button.adir-tenure-bar').forEach(bar => {
                    const flat = document.createElement('div');
                    flat.className = bar.className; flat.innerHTML = bar.innerHTML;
                    bar.replaceWith(flat);
                });
            }
            // Exact period and KPI year tables remain in official output even if collapsed on screen.
            clone.querySelectorAll('details.cov-period-values, details.cov-kpi-breakdown').forEach(details => {
                const values = document.createElement('div');
                values.className = 'cov-export-values';
                details.querySelector('summary')?.remove();
                while (details.firstChild) values.append(details.firstChild);
                values.querySelectorAll('.cov-values-scroll').forEach(wrapper => {
                    wrapper.style.maxHeight = 'none'; wrapper.style.overflow = 'visible';
                });
                values.querySelectorAll('thead th').forEach(cell => { cell.style.position = 'static'; });
                details.replaceWith(values);
            });
            window.ORDESKReportStage.keepTableLabels(clone);
            clone.querySelectorAll('[data-dashboard-sort-ui], .charges-controls, .charges-trend-toolbar, .trend-toolbar, .trend-control, .chart-color-menu, .view-all, .btn, button, form, input, select, textarea, .branch-head, .trend-head-actions, .trend-switch, [data-company-period-list], [data-company-period-caption], .company-period-buttons, details').forEach(element => element.remove());
            const trendNote = clone.querySelector('.trend-note');
            if (trendNote) trendNote.textContent = text(trendNote).replace('Switch data view to compare separately.', '').trim();
            clone.querySelectorAll('.cov-company-list, .cov-company-list>[data-cov-rows]').forEach(list=>{list.style.maxHeight='none';list.style.overflow='visible';});
            clone.querySelectorAll('.cov-list-header').forEach(header=>header.style.position='static');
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
            settings.textContent = block.chart ? 'Graph Data: ' + ({qty:'Qty',sku:'SKU',amount:'Amount',records:'Records',both:'Both'}[block.chart.metric]) + ' · Display: ' + displayName[block.chart.display] : 'Display: ' + (displayName[block.display] || 'Total');
            if (isDirectoryModule(context.module) && panel.dataset.statusSettings) {
                const state = JSON.parse(panel.dataset.statusSettings);
                // V2.707: Headcount | Movement view and the Charges chart types only.
                settings.textContent = 'View: ' + (state.view === 'headcount' ? 'Headcount' : 'Movement') + ' · Chart: ' + ({bar:'Bar',line:'Line',horizontal:'Horizontal Bar',table:'Table'}[state.type] || 'Bar')
                    + ' · ' + (() => {
                        const chosen = state.positionsLabel && state.positionsLabel !== 'All Positions' ? state.positionsLabel : (!state.positionsLabel && Array.isArray(state.positions) && state.positions.length ? state.positions.join(', ') : '');
                        return chosen ? 'Positions: ' + chosen : 'All Positions';
                    })()
                    + (state.type === 'bar' ? ' · Bar style: ' + ({extruded:'Extruded 3D', deep:'Deep block 3D', floor:'Floor grid 3D', flat:'Flat'}[state.barStyle] || 'Extruded 3D') : '')
                    + ' · Display: ' + displayName[state.display] + (['bar','line'].includes(state.type) ? ' · Side axis: ' + (state.axis === 'percent' ? '%' : 'Count') : '');
            }
            if (isDirectoryModule(context.module) && panel.dataset.tenureSettings) {
                // V2.713: Employment Duration prints its Graph Options like the other cards; the bars are copied from the screen as drawn.
                const state = JSON.parse(panel.dataset.tenureSettings);
                // V2.714: Chart Type + Charges bar styles (an old slim / round value prints as Extruded 3D, what the screen migrates it to).
                const type = {bar:'bar', line:'line', horizontal:'horizontal', table:'table'}[state.type] || 'horizontal';
                settings.textContent = 'Chart: ' + {bar:'Bar', line:'Line', horizontal:'Horizontal Bar', table:'Table'}[type]
                    + (type === 'bar' ? ' · Bar style: ' + ({extruded:'Extruded 3D', deep:'Deep block 3D', floor:'Floor grid 3D', flat:'Flat'}[state.barStyle] || 'Extruded 3D') : '')
                    + ' · Display: ' + ({count:'Count',percent:'%',both:'Count + %'}[state.display] || 'Count')
                    + (['bar','line'].includes(type) ? ' · Side axis: ' + (state.axis === 'percent' ? '%' : 'Count') + ' · Value labels: ' + (state.labels === 'off' ? 'OFF' : 'ON') : '')
                    + ' · Highlight longest bar: ' + (state.highlight === 'off' ? 'OFF' : 'ON');
            }
            if (isDirectoryModule(context.module)) {
                const position = panel.dataset.personnelSnapshot ? JSON.parse(panel.dataset.personnelSnapshot).settings : null;
                const state = panel.dataset.statusSettings ? JSON.parse(panel.dataset.statusSettings) : panel.dataset.tenureSettings ? JSON.parse(panel.dataset.tenureSettings) : position;
                if (position) settings.textContent = 'Chart: ' + ({bar:'Bar',horizontal:'Horizontal Bar',line:'Line',gauge:'Semi-donut',table:'Table'}[position.type] || 'Horizontal Bar') + (position.type === 'bar' ? ' · Bar style: ' + ({extruded:'Extruded 3D', deep:'Deep block 3D', floor:'Floor grid 3D', flat:'Flat'}[position.barStyle] || 'Extruded 3D') : '') + ' · Display: ' + (displayName[position.display] || 'Total') + ' · Sort: ' + position.sort;
                if (state?.periodLabel) settings.textContent = 'Period: ' + state.periodLabel + ' · ' + settings.textContent;
            }
            const localPeriod = panel.querySelector('[data-company-period-caption], [data-local-period-caption]');
            if (localPeriod) settings.textContent = 'Period: ' + text(localPeriod).split(' · ')[0] + ' · ' + settings.textContent;
            const chargesPeriod = panel.querySelector('[data-charges-period-control] .active');
            if (chargesPeriod) settings.textContent = 'Period: ' + text(chargesPeriod) + ' · ' + settings.textContent;
            const period = context.module === 'charges' ? [...panel.querySelectorAll('.trend-control')].find(control => text(control.querySelector('.trend-control-label')) === 'Trend Period')?.querySelector('.active') : panel.querySelector('.trend-switch .active');
            if (period) settings.textContent = 'Period: ' + text(period) + ' · ' + settings.textContent;
            const sortControl = panel.querySelector('[data-dashboard-sort]');
            if (sortControl) settings.textContent += ' · Sort: ' + sortControl.selectedOptions[0].textContent;
            // A KPI block has no display option, so its "Display: Total" line is noise.
            if (block.chart || !clone.matches('.adjustment-kpi-panel,.approved-kpi-panel,.ar-section-kpi') && !clone.querySelector('.adjustment-kpi-panel,.approved-kpi-panel,.ar-section-kpi')) (clone.querySelector('.panel-head') || clone).append(settings);
            // Audit Calendar sections have no Display option either: the caption would only ever say "Display: Total".
            if (isAcalModule(context.module)) settings.remove();
            const rows =[...clone.querySelectorAll('.cov-company-list .cov-row, .full-breakdown-list .hbar-row, .company-summary-row, [data-location-row], table tbody tr')];
            // Long rankings keep their original row design and continue on another card.
            if (!(isDirectoryModule(context.module) || isAcalModule(context.module)) && rows.length > 12 && !clone.querySelector('[data-summary-graph-period]') && !clone.querySelector('[data-charges-kind="trend"]')) {
                const cards = [];
                for (let start = 0; start < rows.length; start += 12) {
                    const part = clone.cloneNode(true);
                    const partRows = [...part.querySelectorAll('.cov-company-list .cov-row, .full-breakdown-list .hbar-row, .company-summary-row, [data-location-row], table tbody tr')];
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

    // V2.718: measure complete Directory comparisons before balancing their periods/groups.
    // Table pagination alone cannot reduce a chart whose entire comparison series repeats on every page.
    async function partitionDirectoryComparison(html, fits) {
        const adapter = window.ORDESKAuditDirectory, stage = window.ORDESKReportStage;
        const holder = document.createElement('div'); holder.innerHTML = html;
        const original = holder.firstElementChild, domain = adapter?.reportDomain(original);
        if (!domain?.periods.length || !domain.rows.length) return null;
        const parse = value => { const node = document.createElement('div'); node.innerHTML = value; return node.firstElementChild; };
        const balanced = (items, count) => Array.from({length:count}, (_, index) => items.slice(Math.floor(index * items.length / count), Math.floor((index + 1) * items.length / count)));
        const paginate = async value => {
            if (await fits(value)) return [value];
            const probe = parse(value), rows = [...probe.querySelectorAll('table tbody tr')];
            if (!rows.length) return null;
            // One data row is the lower bound for table pagination; preserve all charts, headers and footers.
            rows.slice(1).forEach(row => row.remove());
            if (!await fits(probe.outerHTML)) return null;
            try { return await stage.partitionMeasuredRows(value, fits); }
            catch (error) {
                if (String(error.message || '').startsWith('Employee details cannot fit at the report text size.')) return null;
                throw error;
            }
        };
        const number = async pieces => {
            const result = pieces.map((value, index) => {
                const card = parse(value); stage.setCount(card, index, pieces.length); return card.outerHTML;
            });
            for (const piece of result) if (!await fits(piece)) return null;
            return result;
        };
        // Preserve one card, or table-only continuations, whenever the complete chart already fits.
        const complete = await paginate(html);
        if (complete) return complete;
        const attempt = async (periodParts, rowParts) => {
            const pieces = [];
            for (const periods of periodParts) for (const rows of rowParts) {
                const card = original.cloneNode(true);
                adapter.reportSlice(card, periods, rows);
                const pages = await paginate(card.outerHTML);
                if (!pages) return null;
                pieces.push(...pages);
            }
            return number(pieces);
        };
        for (let count = 2; count <= domain.periods.length; count++) {
            const result = await attempt(balanced(domain.periods, count), [null]);
            if (result) return result;
        }
        // Even one period may contain too many position/bucket groups. Balance that domain too.
        const periods = balanced(domain.periods, domain.periods.length);
        for (let count = 2; count <= domain.rows.length; count++) {
            const result = await attempt(periods, balanced(domain.rows, count));
            if (result) return result;
        }
        throw new Error('A single Directory period and group cannot fit at the report text size. Review the selected detail view before downloading.');
    }

    // Audit Calendar: the chart and its values table go on separate slides ("<Section> · values"); each ranked plot keeps its caption inside its own
    // .cov-rank-section so it can be split alone; Cancelled / Changed shows the newest 20 rows (Excel keeps the full list).
    function splitAcalCard(html) {
        const holder = document.createElement('div'); holder.innerHTML = html;
        const root = holder.firstElementChild;
        if (!root) return [html];
        // "Include values tables" (dialog checkbox, default off): the dashboard keeps these tables collapsed, so the report drops them too.
        // A card whose only content is its values table (Cancelled / Changed) keeps it.
        if (!document.querySelector('dialog [data-acal-values]')?.checked) {
            const probe = root.cloneNode(true);
            probe.querySelectorAll('.cov-export-values').forEach(node => node.remove());
            if (probe.querySelector('svg:not(.dot),table,[class*="cov-row"],[data-cov-rows],.cov-gauges')) root.querySelectorAll('.cov-export-values').forEach(node => node.remove());
        }
        root.querySelectorAll('.cov-plot-section > svg').forEach(acalValueGrid);
        root.querySelectorAll('.cov-rank-section').forEach(section => {
            const caption = section.previousElementSibling;
            if (caption?.matches('.cov-rank-caption')) section.prepend(caption);
        });
        // Several ranked plots (QTR "Areas 1-5 / 6-10") would be squeezed unreadable on one slide: one plot per slide.
        const chart = () => {
            const ranks = [...root.querySelectorAll('.cov-rank-section')];
            if (ranks.length < 2) return [root.outerHTML];
            return ranks.map((_, keep) => { const copy = root.cloneNode(true); copy.querySelectorAll('.cov-rank-section').forEach((section, index) => { if (index !== keep) section.remove(); }); return copy.outerHTML; });
        };
        const values = root.querySelector('.cov-export-values'), head = root.querySelector('.panel-head') || root.querySelector('h2');
        if (!values || !head) return chart();
        const changes = [...values.querySelectorAll('table.acal-chg tbody tr')];
        if (changes.length > 20) {
            const note = values.querySelector('.cov-note'), total = Number(/of (\d+)/.exec(note?.textContent || '')?.[1]) || changes.length;
            changes.slice(20).forEach(row => row.remove());
            note?.remove();
            values.insertAdjacentHTML('afterbegin', '<p class="cov-note">Showing the newest 20 of ' + total + '. Full list in Excel.</p>');
        }
        const second = root.cloneNode(false), secondHead = head.cloneNode(true);
        const title = secondHead.matches('h1,h2') ? secondHead : secondHead.querySelector('h1,h2');
        if (title) title.textContent += ' · values';
        second.append(secondHead, values);
        return [...chart(), second.outerHTML];
    }

    // V2.886 Audit Calendar report: a grouped bar chart (3+ series) drops the numbers on its bars and lists every value, zeros in grey,
    // in a grid under the chart, one column per bar group. Built from the bars' data attributes, so no layout measuring is needed.
    function acalValueGrid(svg) {
        const bars = [...svg.querySelectorAll('rect[data-cov-row]')];
        const series = [...new Set(bars.map(bar => bar.dataset.covSeries))];
        const box = (svg.getAttribute('viewBox') || '').trim().split(/\s+/).map(Number);
        if (series.length < 3 || box.length !== 4 || box.some(Number.isNaN)) return;
        const [x0, y0, width, height] = box;
        svg.querySelectorAll('text[paint-order]').forEach(node => node.remove());
        const centres = new Map();
        bars.forEach(bar => { const key = bar.dataset.covRow; if (!centres.has(key)) centres.set(key, []); centres.get(key).push(Number(bar.getAttribute('x')) + Number(bar.getAttribute('width')) / 2); });
        const centre = key => centres.get(key).reduce((sum, x) => sum + x, 0) / centres.get(key).length;
        // Fixed font: html2canvas draws the SVG as an image, where the page web font is not available.
        const font = 'Arial, Helvetica, sans-serif', rowH = 18, labelW = Math.ceil(Math.max(...series.map(name => name.length)) * 6.6) + 24, top = y0 + height + 6;
        const add = (tag, attrs, text) => { const node = document.createElementNS('http://www.w3.org/2000/svg', tag); Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, String(value))); if (text != null) node.textContent = text; svg.append(node); };
        series.forEach((name, index) => {
            const y = top + index * rowH, own = bars.filter(bar => bar.dataset.covSeries === name);
            if (index % 2 === 0) add('rect', {x:x0 - labelW, y, width:width + labelW, height:rowH, fill:'#f3f6fb'});
            add('circle', {cx:x0 - labelW + 9, cy:y + rowH / 2, r:4.5, fill:own[0].getAttribute('fill') || '#5d7493'});
            add('text', {x:x0 - labelW + 19, y:y + rowH - 5, 'font-size':11, 'font-family':font, 'font-weight':600, fill:'#244a95'}, name);
            own.forEach(bar => { const value = bar.dataset.covValue || ''; add('text', {x:centre(bar.dataset.covRow), y:y + rowH - 5, 'text-anchor':'middle', 'font-size':11, 'font-family':font, 'font-weight':700, fill:/^0(\.0+)?%?$/.test(value) ? '#a3b0c2' : '#17356f'}, value); });
        });
        svg.setAttribute('viewBox', [x0 - labelW, y0, width + labelW, height + 10 + series.length * rowH].join(' '));
    }

    async function* renderReportPages(snapshot) {
        await loadDependency('canvas');
        if (snapshot.context.reportLayout === 'audit') { yield* window.ORDESKChargesAuditReports.render(snapshot); return; }
        const staging = document.createElement('div');
        staging.className = 'adjustment-dashboard dashboard-content report-export-mode style-' + (snapshot.context.style || 'executive');
        Object.assign(staging.dataset, snapshot.context.rootData || {});
        staging.dataset.reportModule = snapshot.context.module;
        staging.dataset.dashChart = snapshot.context.chartView.toLowerCase();
        staging.style.cssText = 'position:absolute;left:-20000px;top:0;width:1280px;padding:0;background:#fff;pointer-events:none;';
        staging.setAttribute('aria-hidden', 'true');
        document.body.append(staging);
        // All visual formats and modules capture the same 16:9 stage pages.
        // XLSX keeps its separate structured numeric workbook path.
        {
            let slideNumber = 0;
            // V2.673: a slide that cannot be fitted perfectly is kept and listed (preview line + PowerPoint notes); it never stops the report.
            const failures = snapshot.layoutWarnings = [];
            try {
                if (document.fonts?.ready) await document.fonts.ready;
                if (!snapshot.visualCards.length) throw new Error('Select at least one report section.');
                const visualPages = [];
                const fitsDirectory = async piece => {
                    const page = document.createElement('article'); page.className = 'ar-page ar-slide ar-slide-full';
                    const content = document.createElement('div'); content.className = 'ar-slide-content';
                    const card = document.createElement('section'); card.className = 'ar-card ar-slide-card'; card.innerHTML = piece;
                    content.append(card); page.append(content); staging.replaceChildren(page);
                    await window.ORDESKReportStage.ready(page);
                    try { window.ORDESKReportStage.fit(page, content, card, 0, true); return true; }
                    catch (error) { if (error.dense) return false; throw error; }
                };
                const acal = isAcalModule(snapshot.context.module);
                // A piece that cannot fit even at one rank section / one row stays whole (fitSoft keeps it and lists it in the note).
                // shortcut: 30 measurements per card, then the piece stays whole (fitSoft lists it); raise if long cards get crowded.
                let budget = 0;
                const budgeted = async piece => { if (++budget > 30) throw new Error('Measuring budget used.'); return fitsDirectory(piece); };
                const measured = async (html, selector) => { try { return await window.ORDESKReportStage.partitionMeasuredRows(html, budgeted, selector); } catch (error) { return [html]; } };
                let cardNumber = 0;
                for (const original of snapshot.visualCards) {
                    cardNumber += 1; budget = 0;
                    if (acal) { setMessage('Measuring section ' + cardNumber + ' of ' + snapshot.visualCards.length + '…'); await new Promise(resolve => setTimeout(resolve, 0)); }
                    if (isDirectoryModule(snapshot.context.module)) {
                        // Comparison cards own their coordinated period/group slicing, including gauges.
                        const comparison = await partitionDirectoryComparison(original, fitsDirectory);
                        if (comparison) { visualPages.push(...comparison); continue; }
                    }
                    for (const card of acal ? splitAcalCard(original) : [original]) for (const html of window.ORDESKReportStage.partitionVisual(card)) {
                        if (acal) {
                            // Rank sections first, then table rows.
                            for (const part of await measured(html, '.cov-rank-section')) visualPages.push(...await measured(part));
                            continue;
                        }
                        if (!isDirectoryModule(snapshot.context.module)) { visualPages.push(html); continue; }
                        visualPages.push(...await window.ORDESKReportStage.partitionMeasuredRows(html, fitsDirectory));
                    }
                }
                for (const html of visualPages) {
                    slideNumber += 1;
                    const page = document.createElement('article'); page.className = 'ar-page ar-slide ar-slide-full';
                    const content = document.createElement('div'); content.className = 'ar-slide-content';
                    const card = document.createElement('section'); card.className = 'ar-card ar-slide-card';
                    card.innerHTML = html;
                    content.append(card); page.append(content); staging.replaceChildren(page);
                    await window.ORDESKReportStage.ready(page);
                    // Audit Calendar pieces were measured above; fitSoft keeps a stubborn one instead of stopping the report.
                    const outcome = isDirectoryModule(snapshot.context.module)
                        ? {metrics:window.ORDESKReportStage.fit(page, content, card, slideNumber), warning:null}
                        : window.ORDESKReportStage.fitSoft(page, content, card, slideNumber);
                    if (outcome.warning) failures.push({slide:slideNumber, message:outcome.warning, title:(card.querySelector('h1,h2,.ar-slide-title')?.textContent || '').replace(/\s+/g, ' ').trim(), offenders:outcome.offenders || []});
                    // html2canvas clips an inline 3D semi-donut (Audit Calendar Report Timeliness); as a plain image of itself it is drawn whole, as on Charges slides.
                    await Promise.all([...card.querySelectorAll('.cov-gauge-group svg')].map(async svg => {
                        const box = svg.getBoundingClientRect();
                        if (!(box.width > 0 && box.height > 0)) return;
                        const copy = svg.cloneNode(true), image = new Image();
                        copy.setAttribute('xmlns', 'http://www.w3.org/2000/svg'); copy.setAttribute('width', String(box.width)); copy.setAttribute('height', String(box.height));
                        image.alt = svg.getAttribute('aria-label') || ''; image.style.cssText = 'display:block;margin:0 auto;width:' + box.width + 'px;height:' + box.height + 'px;';
                        image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(copy));
                        try { await image.decode(); svg.replaceWith(image); } catch (_) { /* the inline drawing stays */ }
                    }));
                    yield await window.html2canvas(page, {scale: 1.5, width: 1920, height: 1080, backgroundColor: '#ffffff', logging: false, windowWidth: 2000, windowHeight: 1200, scrollX: 0, scrollY: 0, useCORS: false, allowTaint: false, removeContainer: true});
                    await new Promise(resolve => setTimeout(resolve, 0));
                }
                if (failures.length) console.warn('[ORDESK report] slides kept with a layout warning', failures);
            } finally { staging.remove(); }
            return;
        }
    }

    function canvasBlob(canvas, type = 'image/png') {
        if (!canvas.width || !canvas.height) return Promise.reject(new Error('The report image is empty. Update the preview and retry.'));
        return new Promise((resolve, reject) => canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('The report image could not be generated.')), type, type === 'image/jpeg' ? .92 : .96));
    }

    async function createPdf(snapshot, pages) {
        if (!pages.length) throw new Error('No report pages were generated. Update the preview and retry.');
        await loadDependency('pdf');
        const pdf = await window.PDFLib.PDFDocument.create();
        pdf.setTitle('ORDESK ' + snapshot.context.reportTitle + ' — ' + snapshot.context.workspaceName);
        pdf.setAuthor(snapshot.context.generatedBy);
        // Exact page images already approved in the preview. No second render.
        for (const item of pages) {
            const image = item.blob.type === 'image/jpeg' ? await pdf.embedJpg(await item.blob.arrayBuffer()) : await pdf.embedPng(await item.blob.arrayBuffer());
            // Capture is 1.5x (2880x1620). Detect the page shape, not an exact
            // pixel resolution, so Custom Sections keeps the same 16:9 PDF too.
            const wide = item.height > 0 && Math.abs(item.width / item.height - 16 / 9) < .001;
            const dimensions = wide ? [960,540] : snapshot.context.reportLayout === 'audit' ? [960,960*item.height/item.width] : item.width >= item.height ? [841.89,595.28] : [595.28,841.89];
            const page = pdf.addPage(dimensions);
            const padding=wide || snapshot.context.reportLayout==='audit'?0:32;
            const scale = Math.min((dimensions[0]-padding)/image.width,(dimensions[1]-padding)/image.height);
            page.drawImage(image,{x:(dimensions[0]-image.width*scale)/2,y:(dimensions[1]-image.height*scale)/2,width:image.width*scale,height:image.height*scale});
        }
        return new Blob([await pdf.save()],{type:'application/pdf'});
    }

    async function createPowerPoint(snapshot,pages) {
        if (!pages.length) throw new Error('No report pages were generated. Update the preview and retry.');
        await loadDependency('zip');
        await loadDependency('pptx');
        if(typeof window.PptxGenJS!=='function')throw new Error('PowerPoint assets are incomplete. Upload the latest report vendor files and reload.');
        const pptx=new window.PptxGenJS();pptx.layout='LAYOUT_WIDE';
        pptx.author=snapshot.context.generatedBy;pptx.company='ORDESK';
        pptx.subject='Selected filters and chart settings';pptx.title='ORDESK '+snapshot.context.reportTitle;
        for(const [index,page] of pages.entries()) {
            const data=await new Promise((resolve,reject)=>{
                const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=()=>reject(new Error('A report slide image could not be read.'));reader.readAsDataURL(page.blob);
            });
            const slide=pptx.addSlide();slide.background={color:'FFFFFF'};
            const slideWidth=13.333333,slideHeight=7.5;
            const scale=Math.min(slideWidth/page.width,slideHeight/page.height),w=page.width*scale,h=page.height*scale;
            slide.addImage({data,x:(slideWidth-w)/2,y:(slideHeight-h)/2,w,h,altText:'ORDESK report slide '+(index+1)});
            slide.addNotes('ORDESK '+snapshot.context.reportTitle+' · '+snapshot.context.workspaceName+' · slide '+(index+1)+' of '+pages.length+((snapshot.layoutWarnings||[]).some(item=>item.slide===index+1)?' (layout note: spacing on this slide may be tight'+(((snapshot.layoutWarnings||[]).find(item=>item.slide===index+1)?.offenders||[]).length?': '+(snapshot.layoutWarnings||[]).find(item=>item.slide===index+1).offenders.slice(0,4).join('; '):'')+')':'')+'. Filters: '+(snapshot.context.filters||[]).map(filter=>filter.label+': '+filter.value).join(' · ')+'. Generated '+snapshot.context.generated+' (Asia/Manila) by '+snapshot.context.generatedBy+'.');
        }
        return pptx.write({outputType:'blob',compression:true});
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


    function extractCharges(panel, root, context) {
        const block = {title:text(panel.querySelector('h2')) || 'KPI Summary',subtitle:text(panel.querySelector('.sub')),display:'total',columns:[],rows:[],chart:null};
        if (panel.hasAttribute('data-cov-kpis')) {
            const model = JSON.parse(panel.dataset.covKpis);
            block.columns = [{key:'label', label:'Indicator'}];
            if (model.series.length > 1) {
                block.columns.push({key:'amount', label:'Selected Years Total (PHP)', numeric:true}, {key:'records', label:'Selected Years Records', numeric:true});
            }
            model.series.forEach(year => {
                block.columns.push({key:'year_' + year.id + '_amount', label:year.label + ' Amount (PHP)', numeric:true},
                    {key:'year_' + year.id + '_records', label:year.label + ' Records', numeric:true});
            });
            if (model.series.length === 2) {
                const pair = model.series.slice().sort((a, b) => Number(b.label) - Number(a.label)), label = pair[0].label + ' vs ' + pair[1].label;
                block.columns.push({key:'change', label:label + ' Change (PHP)', numeric:true}, {key:'change_percent', label:label + ' Change %', percentage:true});
            }
            block.rows = model.rows.map(row => {
                const value = {label:row.label, amount:row.amount, records:row.records};
                model.series.forEach(year => {
                    value['year_' + year.id + '_amount'] = row.years[year.id].amount;
                    value['year_' + year.id + '_records'] = row.years[year.id].records;
                });
                if (model.series.length === 2) {
                    const pair = model.series.slice().sort((a, b) => Number(b.label) - Number(a.label)); const current = row.years[pair[0].id].amount, previous = row.years[pair[1].id].amount;
                    value.change = current - previous;
                    value.change_percent = Math.abs(previous) > .000001 ? value.change / Math.abs(previous) * 100 : null;
                }
                return value;
            });
            return block;
        }
        if (panel.querySelector('.cov-year-matrix')) {
            const table = panel.querySelector('.cov-year-matrix');
            block.columns = [...table.querySelectorAll('thead th')].map((cell, index) => ({key:'c' + index, label:text(cell), numeric:index > 1}));
            table.querySelectorAll('tbody tr').forEach(row => {
                const cells = [...row.children];
                if (cells.length !== block.columns.length) return;
                block.rows.push(Object.fromEntries(cells.map((cell, index) => ['c' + index, index > 1 ? sourceValue(cell) : text(cell)])));
            });
            return block;
        }
        if (panel.querySelector('[data-cov-chart]')) {
            const element = panel.querySelector('[data-cov-chart]');
            const model = JSON.parse(element.dataset.covChart);
            const rows = JSON.parse(panel.dataset.chargesSortedModel || '[]');
            block.display = panel.dataset.chargesDisplay || 'total';
            block.chart = {metric: panel.dataset.chargesMetric || 'amount', display: block.display};
            block.columns = [{key:'label', label:'Period / Group'}];
            if (Array.isArray(model.series) && model.series.length) {
                ['amount', 'records'].forEach(metric => model.series.forEach(year => {
                    const key = 'year_' + year.id + '_' + metric;
                    block.columns.push({key, label:year.scope + ' ' + (metric === 'amount' ? 'Amount (PHP)' : 'Records'), numeric:true});
                    block.columns.push({key:key + '_share', label:year.scope + ' ' + metric + ' share %', percentage:true});
                }));
                block.rows = rows.map(row => {
                    const value = {label:row.label};
                    ['amount', 'records'].forEach(metric => model.series.forEach(year => {
                        const key = 'year_' + year.id + '_' + metric;
                        const base = model.rows.reduce((sum, item) => sum + Math.abs(item.years[year.id][metric]), 0);
                        value[key] = row.years[year.id][metric];
                        value[key + '_share'] = base ? value[key] / base * 100 : 0;
                    }));
                    return value;
                });
                block.subtitle += ' · Selected years: ' + model.series.map(year => year.label).join(', ')
                    + ' · Chart: ' + panel.dataset.covType + ' · Graph Data: ' + block.chart.metric + ' · Display: ' + block.display;
                if (!rows.length) block.empty = 'No activity matches the selected filters.';
                return block;
            }
            const prefixes = model.compare ? ['', 'previous_'] : [''];
            // Excel retains both numeric metrics, irrespective of visible graph selection.
            ['amount', 'records'].forEach(metric => prefixes.forEach(prefix => {
                const key = prefix + metric;
                const period = prefix ? model.previous : model.current;
                block.columns.push({key, label:period + ' ' + (metric === 'amount' ? 'Amount (PHP)' : 'Records'), numeric:true});
                block.columns.push({key:key + '_share', label:period + ' ' + metric + ' share %', percentage:true});
            }));
            block.rows = rows.map(row => {
                const result = {...row};
                ['amount', 'records'].forEach(metric => prefixes.forEach(prefix => {
                    const key = prefix + metric;
                    const base = model.rows.reduce((sum, item) => sum + Math.abs(item[key]), 0);
                    result[key + '_share'] = base ? row[key] / base * 100 : 0;
                }));
                return result;
            });
            block.subtitle += ' · Chart: ' + panel.dataset.covType + ' · Graph Data: ' + block.chart.metric + ' · Display: ' + block.display;
            if (!rows.length) block.empty = 'No activity matches the current filters.';
            return block;
        }
        if (panel.hasAttribute('data-charges-panel')) {
            const modelElement = panel.querySelector('[data-charges-model]') || panel;
            const rows = JSON.parse(panel.dataset.chargesSortedModel || modelElement.dataset.chargesModel || '[]');
            const amountBase = rows.reduce((sum, row) => sum + Math.abs(row.amount), 0);
            const recordsBase = rows.reduce((sum, row) => sum + row.records, 0);
            block.display = panel.dataset.chargesDisplay || 'total';
            block.chart = { metric: panel.dataset.chargesMetric || 'amount', display: block.display };
            block.columns = [
                { key: 'label', label: 'Period / Group' },
                { key: 'amount', label: 'Amount (PHP)', numeric: true },
                { key: 'records', label: 'Records', numeric: true },
                { key: 'amountShare', label: 'Amount share %', percentage: true },
                { key: 'recordsShare', label: 'Records share %', percentage: true }
            ];
            block.rows = rows.map(row => ({
                ...row,
                amountShare: amountBase ? row.amount / amountBase * 100 : 0,
                recordsShare: recordsBase ? row.records / recordsBase * 100 : 0
            }));
            block.subtitle += ' · Graph Data: ' + ({amount:'Amount', records:'Records', both:'Both'}[block.chart.metric]);
            block.subtitle += ' · Colors: ' + [...panel.querySelectorAll('[data-charges-color]')].map(input => input.dataset.chargesColor + ' ' + input.value).join(', ');
            block.subtitle += ' · ' + text(panel.querySelector('.charges-basis'));
            if (!rows.length) block.empty = 'No activity matches the current filters.';
            return block;
        }
        const valueColumns = [{key:'label',label:'Indicator / Group'},{key:'value',label:'Value'},{key:'records',label:'Records',numeric:true},{key:'amount',label:'Amount (PHP)',numeric:true},{key:'share',label:'Share %',percentage:true}];
        block.columns=valueColumns;
        const count = value => numeric((String(value).match(/([\d,]+)\s*records/i)||[])[1]);
        const append = (label, value, records=null, share=null, basis='') => {
            const amount=numeric(value);
            block.rows.push({label,value:amount===null?value:'',records,amount,share,basis});
        };
        if (panel.querySelector('.kpi')) {
            panel.querySelectorAll('.kpi').forEach(card=>append(text(card.querySelector('div > span')),text(card.querySelector('strong')),count(text(card.querySelector('small')))));
        } else if (panel.querySelector('table')) {
            // Existing authorised, bounded table; retain text identifiers and numeric amounts/counts.
            return extractPanel(panel,root,context);
        } else if (panel.classList.contains('trend-panel')) {
            const display=text(panel.querySelector('.donut-display-form .active'));
            block.display=display==='%'?'percent':display==='Total + %'?'both':'total';
            const donut=panel.querySelectorAll('.trend-donut-list .mini-row');
            const line=panel.querySelectorAll('.trend-label-grid > div');
            const bars=panel.querySelectorAll('.bar-col');
            if(donut.length) donut.forEach(row=>append(text(row.querySelector('.trend-period-label')).replace(/:$/,''),row.querySelector('.trend-period-value').dataset.total,count(text(row)),numeric(row.querySelector('.trend-period-value').dataset.percent)));
            else if(line.length) line.forEach(row=>append(text(row.querySelector('b')),text(row.querySelector('span')),count(text(row.querySelector('small')))));
            else if(bars.length) bars.forEach(row=>append(ownText(row.querySelector('.bar-label')),row.dataset.reportValue,numeric(row.dataset.reportRecords)));
            else panel.querySelectorAll('.summary-box').forEach(row=>append(text(row.querySelector('span')),text(row.querySelector('b')),count(text(row.querySelector('small')))));
            block.subtitle+=' · Chart: '+context.chartView+' · '+text(panel.querySelector('.trend-toolbar'));
        } else {
            panel.querySelectorAll('.hbar-row, .rank-row:not(.rank-head), .category-row:not(.category-head)').forEach(row=>{
                const cells=[...row.children];
                const name=row.querySelector('.hbar-name,.category-name') || cells[1];
                const value=row.querySelector('.hbar-value,strong') || cells[3];
                append(ownText(name),ownText(value),row.matches('.hbar-row')?count(text(name)):sourceValue(cells[row.matches('.rank-row')?2:1]), numeric(text(row.querySelector('.share-cell b')).replace('%','')));
            });
            panel.querySelectorAll('.summary-box').forEach(box=>{
                const label=text(box.querySelector('span')); const value=text(box.querySelector('b')); const basis=text(box.querySelector('small'));
                const money=value.includes('₱')?numeric(value):basis.includes('₱')?numeric((basis.match(/₱\s*[-\d,.]+/)||[])[0]):null;
                block.rows.push({label,value:value.includes('₱')?'':numeric(value)??value,amount:money,records:null,share:value.endsWith('%')?numeric(value.replace('%','')):null,basis});
            });
            panel.querySelectorAll('.month-bars .bar-col').forEach(row=>append('Monthly Trend · '+text(row.querySelector('.bar-label')),row.dataset.reportValue,numeric(row.dataset.reportRecords)));
            panel.querySelectorAll('.mini-list .mini-row').forEach(row=>append(ownText(row.firstElementChild.querySelector('b')||row.firstElementChild),text(row.lastElementChild),count(text(row.firstElementChild))));
        }
        block.columns.push({key:'basis',label:'Context'});
        if(!block.rows.length) block.empty=text(panel.querySelector('.empty'))||'No data match the current filters.';
        return block;
    }

    function preserveDrawing(original, clone) {
        // html2canvas serialises SVG separately; embed the live drawing styles.
        const originals=[...original.querySelectorAll('svg,svg *')];
        clone.querySelectorAll('svg,svg *').forEach((node,index)=>{
            const style=getComputedStyle(originals[index]);
            ['fill','stroke','stroke-width','stroke-linecap','stroke-linejoin','opacity','font-family','font-size'].forEach(property=>node.style.setProperty(property,style.getPropertyValue(property)));
        });
        const originalsDonut=[...original.querySelectorAll('.donut')];
        clone.querySelectorAll('.donut').forEach((node,index)=>{
            // Draw the already calculated colour stops; no financial calculation here.
            const gradient=originalsDonut[index].getAttribute('style') || getComputedStyle(originalsDonut[index]).backgroundImage;
            const stops=[...gradient.matchAll(/(#[\da-f]{3,8}|rgba?\([^)]+\))\s+([-\d.]+)%\s+([-\d.]+)%/gi)];
            if(!stops.length) return;
            const canvas=document.createElement('canvas');canvas.width=400;canvas.height=400;const ctx=canvas.getContext('2d');
            stops.forEach(stop=>{ctx.beginPath();ctx.moveTo(200,200);ctx.arc(200,200,200,(Number(stop[2])/100)*Math.PI*2-Math.PI/2,(Number(stop[3])/100)*Math.PI*2-Math.PI/2);ctx.closePath();ctx.fillStyle=stop[1];ctx.fill();});
            node.style.background='url("'+canvas.toDataURL('image/png')+'") center/cover no-repeat';
            canvas.width=0;
        });
    }

    let dialog, currentRoot, cached, generation=0, busy=false, opener, toastTimer;
    function element(tag, className, content) { const node=document.createElement(tag);if(className)node.className=className;if(content!==undefined)node.textContent=content;return node; }
    function toast(message) {
        let node=document.querySelector('.ordesk-report-toast');
        if(!node){node=element('div','ordesk-report-toast');node.setAttribute('role','status');document.body.append(node);}
        (dialog?.open ? dialog : document.body).append(node);node.textContent=message;node.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>node.hidden=true,4500);
    }
    function releasePreview() {
        if(cached)cached.pages.forEach(page=>URL.revokeObjectURL(page.url));
        cached=null;
    }
    function reportError(error) {
        const message=String(error?.message || '');
        return /^(Reload|Report |Your |Invalid |Choose |Select |Wait |Narrow |The report|No report|This selection|PowerPoint |A report)/.test(message) ? message : 'Unable to prepare this report. Please try again.';
    }
    function setMessage(message,error=false) {
        const node=dialog.querySelector('[data-preview-status]');node.textContent=message;node.dataset.error=String(error);
    }
    function format() { return dialog.querySelector('input[name="report-format"]:checked').value; }
    function appliedStateKey(root) {
        return JSON.stringify([location.href,root?.dataset.reportContext,root?.dataset.reportManifest,
            reportModule()==='charges'?window.ORDESKChargesAuditReports.overviewSettings(root):null]);
    }
    function refreshChargesSettings(root) {
        if(!auditMode(root)||reportModule()!=='charges')return;
        const applied=window.ORDESKChargesAuditReports.overviewSettings(root);
        for(const key of Object.keys(applied)) {
            const old=reportChartBaseline[key] || {}, edited=reportChartSettings[key] || {}, next=JSON.parse(JSON.stringify(applied[key]));
            for(const [name,value] of Object.entries(edited)) {
                if(name==='source'||JSON.stringify(value)===JSON.stringify(old[name]))continue;
                if(['colors','yearColors','quarterColors','categoryColors'].includes(name)) {
                    for(const [id,color] of Object.entries(value || {}))if(color!==old[name]?.[id])next[name][id]=color;
                } else next[name]=JSON.parse(JSON.stringify(value));
            }
            reportChartSettings[key]=next;
        }
        reportChartBaseline=JSON.parse(JSON.stringify(applied));
        populateReportEditor();
    }
    function countSelection() { return selectedPanels(currentRoot).length; }
    function updateButtons() {
        const count=countSelection();dialog.querySelector('[data-selected-count]').textContent=auditMode(currentRoot)?'Audit Report'+(cached?.pages.length?' · '+cached.pages.length+' slides':''):count+' section'+(count===1?'':'s')+' selected';
        dialog.querySelector('[data-update-preview]').disabled=busy||(!count&&!auditMode(currentRoot));
        dialog.querySelector('[data-download]').disabled=busy||!count||!cached;
        dialog.querySelectorAll('[data-report-section-id],input[name="report-format"],input[name="report-layout"],[data-selection-action],[data-reset-report],[data-reset-report-charts],[data-report-setting],[data-report-graph],[data-report-color-map],[data-report-cards],[data-reset-report-cards],[data-reset-report-page],[data-page-graph]').forEach(node=>node.disabled=busy);
    }
    function dirty() {
        generation++;dialog.dataset.stale='true';releasePreview();dialog.querySelector('[data-preview-pages]').replaceChildren();previewIndex=0;navigatePreview();
        setMessage((countSelection()||auditMode(currentRoot))?'Preview has changes. Click Update Preview.':'Select at least one section to preview or download.');
        updateButtons();
    }
    async function authorize(root,chosenFormat,ids) {
        const context=JSON.parse(root.dataset.reportContext);
        const body=new URLSearchParams({csrf_token:root.dataset.reportCsrf,manifest:root.dataset.reportManifest,module:context.module,workspace:context.workspace,format:chosenFormat});
        ids.forEach(id=>body.append('sections[]',id));
        const response=await fetch(new URL('../dashboard_report_authorize.php',scriptUrl),{method:'POST',credentials:'same-origin',body,headers:{'Accept':'application/json'}});
        let result;try{result=await response.json();}catch(_){throw new Error('Your report session changed. Reload the dashboard and retry.');}
        if(!response.ok||!result.ok)throw new Error(result.message||'Report access could not be confirmed.');
    }
    async function updatePreview() {
        if(busy||(!countSelection()&&!auditMode(currentRoot)))return;
        const run=++generation;busy=true;releasePreview();updateButtons();
        const pane=dialog.querySelector('[data-preview-pages]');pane.replaceChildren();setMessage('Preparing preview…');
        const pages=[];const selectedFormat=format();let previewPhase='data';
        try {
            const root=currentRoot;
            refreshChargesSettings(root);
            const stateKey=appliedStateKey(root);
            let snapshot;
            if(auditMode(root)&&reportModule()==='adjustment') {
                setMessage('Loading the other Adjustment tabs… this can take up to a minute.');
                snapshot=await adjustmentSnapshot(root);
                if(run!==generation||!dialog.open)return;
                setMessage('Preparing preview…');
            } else snapshot=collectSnapshot(root);
            const ids=selectedPanels(root).map(panel=>panel.dataset.reportSectionId);
            previewPhase='authorization';
            await authorize(root,selectedFormat,ids);
            previewPhase='rendering';
            if(run!==generation||!dialog.open)return;
            if(selectedFormat==='xlsx') {
                const sheets=workbookSheets(snapshot);
                const list=element('div','report-sheet-preview');
                list.append(element('h3','', 'Excel workbook · '+sheets.length+' sheets'));
                sheets.forEach(sheet=>{const row=element('div','report-sheet');row.append(element('strong','',sheet.name),element('small','',sheet.rows.length+' rows · '+sheet.columns.map(column=>column.label).join(', ')));list.append(row);});
                pane.append(list);
                setMessage('Ready · Excel contains only the selected sections and filter summary.');
            } else {
                const slideMode=true;
                for await(const canvas of renderReportPages(snapshot)) {
                    if(run!==generation||!dialog.open){canvas.width=0;break;}
                    const blob=await canvasBlob(canvas,selectedFormat==='png'?'image/png':'image/jpeg');
                    if(!blob?.size)throw new Error('The report image is empty. Update the preview and retry.');
                    const item={blob,width:canvas.width,height:canvas.height,url:URL.createObjectURL(blob)};
                    canvas.width=0;canvas.height=0;pages.push(item);
                    if(pages.reduce((total,page)=>total+page.blob.size,0)>256*1024*1024)throw new Error('This selection exceeds the report memory budget. Export fewer sections at a time.');
                    const page=element('figure','report-preview-page');const image=element('img');image.src=item.url;image.alt='Report page '+pages.length;
                    page.append(element('figcaption','', (slideMode?'Slide ':'Page ')+pages.length),image);pane.append(page);navigatePreview();setMessage('Preparing preview · '+pages.length+(slideMode?' slide':' page')+(pages.length===1?'':'s')+'…');
                }
                if(run===generation&&dialog.open)setMessage('Ready · '+pages.length+(slideMode?' slide':' page')+(pages.length===1?'':'s')+((selectedFormat==='png'||selectedFormat==='jpg')&&pages.length>1?' · Images download as a ZIP.': ' · Download matches this preview.')+layoutNote(snapshot));
            }
            if(run!==generation||!dialog.open){pages.forEach(page=>URL.revokeObjectURL(page.url));return;}
            if(stateKey!==appliedStateKey(root))throw new Error('Report settings changed while rendering. Update the preview and retry.');
            if(selectedFormat!=='xlsx'&&!pages.length)throw new Error('No report pages were generated. Update the preview and retry.');
            cached={snapshot,pages,format:selectedFormat,ids,root,stateKey};delete dialog.dataset.stale;previewIndex=0;navigatePreview();
        } catch(error) {
            pages.forEach(page=>URL.revokeObjectURL(page.url));pane.replaceChildren();previewIndex=0;navigatePreview();
            console.error('[ORDESK report preview]',{phase:previewPhase,error});
            const known=reportError(error);
            const detail=previewPhase!=='authorization'&&known==='Unable to prepare this report. Please try again.'
                ? 'Report preview ('+previewPhase+'): '+String(error?.message||error?.name||'Unknown error').replace(/[\r\n]+/g,' ').slice(0,240)
                : known;
            if(run===generation)setMessage(detail,true);
        } finally { busy=false;if(dialog.open)updateButtons(); }
    }
    // V2.673: small note for slides the layout check could not fully clear (the slide itself is kept as rendered).
    function layoutNote(snapshot) {
        const slides=[...new Set((snapshot.layoutWarnings||[]).map(item=>item.slide))];
        const missing=snapshot.adjustmentMissingTabs||[];
        // Plain text only; the technical detail stays in console.warn.
        const shown=slides.slice(0,3).join(', ')+(slides.length>3?' and '+(slides.length-3)+' more':'');
        return (slides.length?' · Note: slide'+(slides.length>1?'s ':' ')+shown+' may look crowded. Use fewer periods, or use Excel for the full list.':'')
            +(missing.length?' · Note: no slides from the '+missing.join(' and ')+' tab'+(missing.length>1?'s':'')+' (still being prepared, or all its widgets are hidden).':'');
    }
    async function download() {
        if(busy||!cached)return;
        const ready=cached;busy=true;updateButtons();setMessage('Preparing download…');
        try {
            if(ready.stateKey!==appliedStateKey(ready.root)){dirty();throw new Error('Report settings changed. Update the preview before downloading.');}
            await authorize(ready.root,ready.format,ready.ids);
            if(!dialog.open||cached!==ready)return;
            const name='ORDESK-'+ready.snapshot.context.module+'-'+ready.snapshot.context.workspace+'-'+ready.snapshot.context.filenameStamp;
            let blob,extension=ready.format;
            if(ready.format==='xlsx')blob=await createExcel(ready.snapshot);
            else if(ready.format==='pdf')blob=await createPdf(ready.snapshot,ready.pages);
            else if(ready.format==='pptx')blob=await createPowerPoint(ready.snapshot,ready.pages);
            else if(ready.pages.length===1)blob=ready.pages[0].blob;
            else {
                await loadDependency('zip');const zip=new window.JSZip();ready.pages.forEach((page,index)=>zip.file(name+(ready.format==='jpg'?'-slide-':'-page-')+(index+1)+'.'+(ready.format==='jpg'?'jpg':'png'),page.blob));blob=await zip.generateAsync({type:'blob',compression:'STORE'});extension='zip';
            }
            if(!dialog.open||cached!==ready)return;
            if(ready.stateKey!==appliedStateKey(ready.root)){dirty();throw new Error('Report settings changed. Update the preview before downloading.');}
            if(!blob?.size)throw new Error('No report file was generated. Update the preview and retry.');
            saveBlob(blob,name+'.'+extension);setMessage('Ready · Download matches this preview.');toast('Report ready. Download started.');
        } catch(error){setMessage(reportError(error),true);}finally{busy=false;if(dialog.open)updateButtons();}
    }
    function makeDialog() {
        dialog=element('dialog','ordesk-report-dialog');dialog.setAttribute('aria-labelledby','ordeskReportTitle');
        dialog.innerHTML=`<div class="report-dialog-shell">
            <header class="report-dialog-header"><div><h2 id="ordeskReportTitle">Preview &amp; Download Report</h2><p data-report-subtitle></p></div><button type="button" data-close-report aria-label="Close report preview">✕</button></header>
            <div class="report-dialog-body"><aside class="report-options" aria-label="Report options">
                <fieldset class="report-layouts" data-report-layouts hidden><legend>Report layout</legend><label><input type="radio" name="report-layout" value="audit"><strong>Audit Report</strong><small>Standard layout for Audit</small></label><label><input type="radio" name="report-layout" value="custom" checked><strong>Custom Sections</strong><small>Choose report sections</small></label></fieldset>
                <h3 data-content-title>Report content</h3><details class="report-filter-details"><summary>View active filters</summary><dl data-report-filters></dl></details>
                <div data-custom-content><div class="report-selection-actions"><button type="button" data-selection-action="all">Select all</button><button type="button" data-selection-action="none">Clear</button></div>
                <div class="report-section-list" data-section-list></div></div>
                <label class="report-include-values" data-acal-values-row hidden><input type="checkbox" data-acal-values><span>Include values tables<small>Adds the "Period values" table slides. Off = only what the dashboard shows.</small></span></label>
                <span data-audit-included hidden></span>
                ${reportEditorMarkup()}
                <fieldset class="report-formats"><legend>File format</legend><label data-ppt-format hidden><input type="radio" name="report-format" value="pptx"> PowerPoint <small>One panel per full slide</small></label><label><input type="radio" name="report-format" value="pdf" checked> PDF <small>Page preview</small></label><label data-jpg-format hidden><input type="radio" name="report-format" value="jpg"> JPEG <small>Slides as images / ZIP</small></label><label data-png-format><input type="radio" name="report-format" value="png"> PNG <small>Pages as images / ZIP</small></label><label><input type="radio" name="report-format" value="xlsx"> Excel <small>Selected sheets</small></label></fieldset>
                <button class="btn btn-light" type="button" data-update-preview>Update Preview</button>
            </aside><section class="report-preview" aria-label="Report output preview"><div class="report-preview-heading"><h3>Output preview</h3><p data-preview-status role="status" aria-live="polite"></p></div><nav class="report-page-navigation" data-page-navigation aria-label="Report pages" hidden><span data-page-position></span><button type="button" data-page-prev>‹ Previous</button><button type="button" data-page-next>Next ›</button><span>Fit page</span></nav><div data-preview-pages></div></section></div>
            <footer class="report-dialog-footer"><div class="report-footer-info"><button type="button" data-reset-report>Reset</button><span data-selected-count></span></div><div><button class="btn btn-light" type="button" data-close-report>Cancel</button><button class="btn btn-primary" type="button" data-download disabled>Download</button></div></footer>
        </div>`;
        document.body.append(dialog);
        dialog.addEventListener('click',event=>{
            if(event.target.closest('[data-close-report]'))dialog.close();
            if(event.target.closest('[data-update-preview]'))updatePreview();
            if(event.target.closest('[data-download]'))download();
            if(event.target.closest('[data-report-done]')){dialog.querySelector('[data-report-page].is-open [data-report-page-toggle]')?.click();return;}
            const settingButton=event.target.closest('button[data-report-setting]');
            if(settingButton&&!busy) {reportChartSettings[reportGraph][settingButton.dataset.reportSetting]=settingButton.dataset.reportValue;populateReportEditor();dirty();}
            if(event.target.closest('[data-reset-report-charts]')&&!busy) {initializeReportEditor();dirty();}
            if(event.target.closest('[data-reset-report-cards]')&&!busy) {resetCardSettings();dirty();}
            const pageToggle=event.target.closest('[data-report-page-toggle]');
            if(pageToggle&&!busy) {const id=Number(pageToggle.dataset.reportPageToggle);openReportPage(id===activeReportPage?0:id);}
            const graphPick=event.target.closest('[data-page-graph]');
            if(graphPick&&!busy) {reportGraph=graphPick.dataset.pageGraph;populateReportEditor();}
            if(event.target.closest('[data-reset-report-page]')&&!busy) {const page=reportPageDefs.find(item=>item.id===activeReportPage);if(page&&page.graphs){page.graphs.forEach(key=>{reportChartSettings[key]=JSON.parse(JSON.stringify(reportChartBaseline[key]));});populateReportEditor();dirty();}}
            if(event.target.closest('[data-page-prev]'))navigatePreview(-1);
            if(event.target.closest('[data-page-next]'))navigatePreview(1);
            if(event.target.closest('[data-reset-report]')){dialog.querySelector('input[name="report-layout"][value="'+(window.ORDESKChargesAuditReports?.eligible(currentRoot)?'audit':'custom')+'"]').checked=true;initializeReportEditor();syncLayout();const set=currentSelection(currentRoot);set.clear();visiblePanels(currentRoot).slice(0,3).forEach(panel=>set.add(panel.dataset.reportSectionId));dialog.querySelectorAll('input[data-report-section-id]').forEach(input=>input.checked=set.has(input.dataset.reportSectionId));dialog.querySelector('input[name="report-format"][value="pdf"]').checked=true;remember(currentRoot);dirty();}
            const action=event.target.closest('[data-selection-action]');
            if(action){const set=currentSelection(currentRoot);set.clear();if(action.dataset.selectionAction==='all')visiblePanels(currentRoot).forEach(panel=>set.add(panel.dataset.reportSectionId));dialog.querySelectorAll('input[data-report-section-id]').forEach(input=>input.checked=set.has(input.dataset.reportSectionId));remember(currentRoot);dirty();}
        });
        dialog.addEventListener('change',event=>{
            const input=event.target;
            if(input.matches('input[name="report-format"]') && cached && !['xlsx','png'].includes(cached.format) && !['xlsx','png'].includes(input.value)) {
                // These formats package the identical cached JPEG pages; selecting a
                // container format must not take a new data/settings snapshot.
                cached.format=input.value;
                setMessage('Ready · '+cached.pages.length+' slides · Download matches this preview.'+layoutNote(cached.snapshot));
                updateButtons();return;
            }
            if(input.matches('[data-report-graph]')) {reportGraph=input.value;populateReportEditor();return;}
            if(input.matches('select[data-report-setting]')) {reportChartSettings[reportGraph][input.dataset.reportSetting]=input.value;populateReportEditor();}
            if(input.matches('[data-report-color-map]')) {reportChartSettings[reportGraph][input.dataset.reportColorMap][input.dataset.reportColorKey]=input.value;populateReportEditor();}
            if(input.matches('[data-report-cards]')){window.ORDESKChargesAuditReports.cardSettings[input.dataset.reportCards]=input.value||null;updateReportPages();}
            if(input.matches('input[name="report-layout"]'))syncLayout();
            if(input.matches('input[data-report-section-id]')){const set=currentSelection(currentRoot);input.checked?set.add(input.dataset.reportSectionId):set.delete(input.dataset.reportSectionId);remember(currentRoot);}
            dirty();
        });
        dialog.addEventListener('close',()=>{generation++;releasePreview();dialog.querySelector('[data-preview-pages]').replaceChildren();document.body.classList.remove('report-modal-open');opener?.focus();});
        dialog.addEventListener('keydown',event=>{
            if(event.key!=='Tab')return;
            const nodes=[...dialog.querySelectorAll('button:not(:disabled),input:not(:disabled),select:not(:disabled),summary,a[href]')].filter(node=>node.getClientRects().length);
            const first=nodes[0],last=nodes[nodes.length-1];if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
        });
    }
    function openReport(trigger) {
        if(busy){toast('Please wait for the report operation to finish.');return;}
        currentRoot=reportRoot();if(!currentRoot){toast('Wait for the dashboard to finish loading.');return;}
        if(!dialog)makeDialog();opener=trigger;releasePreview();
        const context=JSON.parse(currentRoot.dataset.reportContext);
        dialog.querySelector('[data-report-subtitle]').textContent=context.reportTitle+' · '+context.workspaceName;
        const filters=dialog.querySelector('[data-report-filters]');filters.replaceChildren();
        context.filters.forEach(filter=>filters.append(element('dt','',filter.label),element('dd','',filter.value)));
        const list=dialog.querySelector('[data-section-list]');list.replaceChildren();
        const chosen=currentSelection(currentRoot);
        visiblePanels(currentRoot).forEach(panel=>{const label=element('label');const input=element('input');input.type='checkbox';input.dataset.reportSectionId=panel.dataset.reportSectionId;input.checked=chosen.has(panel.dataset.reportSectionId);const item=context.sections.find(section=>section.id===panel.dataset.reportSectionId);label.append(input,element('span','',item?.name||text(panel.querySelector('h2'))||'KPI Summary'));list.append(label);});
        dialog.querySelector('[data-acal-values-row]').hidden=!isAcalModule(context.module);
        const auditEnabled=Boolean(window.ORDESKChargesAuditReports?.eligible(currentRoot));
        dialog.dataset.auditEnabled=String(auditEnabled);
        dialog.querySelector('[data-report-layouts]').hidden=!auditEnabled;
        dialog.querySelector('input[name="report-layout"][value="'+(auditEnabled?'audit':'custom')+'"]').checked=true;
        dialog.querySelector('input[name="report-format"][value="'+(reportSlides()?'pptx':'pdf')+'"]').checked=true;
        document.body.classList.add('report-modal-open');dialog.showModal();initializeReportEditor();openReportPage(0);dialog.querySelector('.report-options').scrollTop=0;syncLayout();dirty();if(countSelection()||auditMode(currentRoot))updatePreview();
    }
    // V2.658 (universal dashboard standard): Download Report is offered on the Overview tab only. A button marked data-report-entry="<workspace>" is shown
    // only on that tab; the deck still covers every tab (the other tabs are read from hidden copies of the page), so no export is lost.
    function syncReportEntry(workspace) {
        document.querySelectorAll('[data-open-report][data-report-entry]').forEach(button => { button.hidden = button.dataset.reportEntry !== workspace; });
    }
    document.addEventListener('ordesk:workspace', event => syncReportEntry(event.detail && event.detail.workspace));
    document.addEventListener('click',event=>{const trigger=event.target.closest('[data-open-report]');if(trigger)openReport(trigger);});
    window.ORDESKDashboardReports={collectSnapshot,workbookSheets,createExcel,renderReportPages};
})();
