/* V2.1025 PMMD Tracking: submit lock, inline panels, auto-submit filters, qty stepper, QR + sticker print, dashboard card. */
(function () {
    'use strict';
    const $$ = (s, r) => [...(r || document).querySelectorAll(s)];

    // Disable the submit button after the first click so a double click cannot post twice.
    $$('.pmmd-page form[method="post"]').forEach(form => form.addEventListener('submit', () => {
        $$('button[type="submit"]', form).forEach(b => { b.disabled = true; });
        setTimeout(() => $$('button[type="submit"]', form).forEach(b => { b.disabled = false; }), 8000); // back button / server error
    }));

    // Real buttons that show or hide an inline panel (every button pointing at the same panel keeps aria-expanded in sync).
    $$('[data-pmmd-toggle]').forEach(btn => btn.addEventListener('click', () => {
        const box = document.getElementById(btn.dataset.pmmdToggle);
        if (!box) return;
        box.hidden = !box.hidden;
        $$('[data-pmmd-toggle="' + box.id + '"]').forEach(b => b.setAttribute('aria-expanded', String(!box.hidden)));
        if (!box.hidden) { box.scrollIntoView({block: 'nearest'}); box.querySelector('input:not([type=hidden]),select,textarea')?.focus(); }
    }));

    // Filter selects / checkboxes apply right away (the Apply button stays for keyboard and no-JS use).
    $$('[data-pmmd-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit()));

    // Usage form: "Other" personnel needs a typed name.
    $$('[data-pmmd-personnel]').forEach(sel => {
        const wrap = sel.closest('form').querySelector('[data-pmmd-other]');
        const input = wrap && wrap.querySelector('input');
        const sync = () => { const on = sel.value === 'other'; wrap.hidden = !on; input.required = on; };
        if (wrap) { sel.addEventListener('change', sync); sync(); }
    });

    // Qty stepper: live "current -> after" preview; more than in stock = inline error and no submit.
    $$('[data-pmmd-qty]').forEach(inp => {
        const form = inp.form, cur = Number(inp.dataset.pmmdQty) || 0, out = form.querySelector('[data-pmmd-after]'), err = form.querySelector('[data-pmmd-qty-err]'), btn = form.querySelector('button[type="submit"]');
        const sync = () => {
            const q = Math.max(0, Math.floor(Number(inp.value) || 0)), bad = q > cur;
            out.textContent = cur + ' → ' + (cur - q);
            out.classList.toggle('is-bad', bad);
            err.hidden = !bad; btn.disabled = bad || q < 1;
        };
        $$('[data-step]', form).forEach(b => b.addEventListener('click', () => { inp.value = Math.max(1, (Math.floor(Number(inp.value)) || 0) + Number(b.dataset.step)); sync(); }));
        inp.addEventListener('input', sync); sync();
    });

    // QR of the absolute showcase URL (detail box + hidden print sticker).
    $$('[data-pmmd-qr]').forEach(el => {
        if (typeof QRCode === 'undefined') { el.textContent = 'QR library missing.'; return; }
        new QRCode(el, {text: el.dataset.pmmdQr, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M});
    });
    $$('[data-pmmd-qr-dl]').forEach(btn => btn.addEventListener('click', () => {
        const c = document.querySelector('.pmmd-qrbox canvas');
        if (!c) return;
        const a = document.createElement('a'); a.href = c.toDataURL('image/png'); a.download = btn.dataset.pmmdQrDl + '-qr.png'; document.body.append(a); a.click(); a.remove();
    }));
    // Print label: one 50 x 30 mm page with only the sticker (page size only while this print runs).
    // The sticker moves to <body> so the print CSS can hide every other body child with display:none.
    const sticker = document.querySelector('.pmmd-sticker');
    if (sticker) document.body.append(sticker);
    $$('[data-pmmd-print]').forEach(btn => btn.addEventListener('click', () => {
        const st = document.createElement('style'); st.textContent = '@page{size:50mm 30mm;margin:0}';
        document.head.append(st); document.documentElement.classList.add('pmmd-printing');
        const done = () => { st.remove(); document.documentElement.classList.remove('pmmd-printing'); window.removeEventListener('afterprint', done); };
        window.addEventListener('afterprint', done);
        window.print();
    }));

    // Upload boxes: show the picked file names (the real input is invisible over the drop box).
    $$('[data-pmmd-file]').forEach(inp => inp.addEventListener('change', () => {
        const s = inp.closest('.pmmd-drop').querySelector('small'), n = [...inp.files].map(f => f.name);
        s.textContent = n.length ? n.length + ' file' + (n.length > 1 ? 's' : '') + ': ' + n.join(', ') : 'PDF, JPG, PNG or XLSX';
    }));

    // Dashboard: shared Directory/Charges engine (window.ORDESKAuditDirectory: period picker + 3D bars), same wiring as assets/lgt_dashboard.js.
    const dataEl = document.getElementById('pmmdReport'), card = document.querySelector('[data-pmmd-card]'), A = window.ORDESKAuditDirectory;
    if (!dataEl || !card || !A) return;
    let model, lowNames = [];
    try { model = JSON.parse(dataEl.textContent); lowNames = JSON.parse(document.getElementById('pmmdLow')?.textContent || '[]'); } catch (_) { return; }
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const peso = n => '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const NS = 'http://www.w3.org/2000/svg';
    const node = (name, attrs, text) => { const n = document.createElementNS(NS, name); Object.entries(attrs || {}).forEach(([k, v]) => n.setAttribute(k, v)); if (text !== undefined) n.textContent = text; return n; };
    const kind = card.dataset.pmmdCard, cost = kind === 'project_cost', $ = s => card.querySelector(s);
    const field = {materials_used: 'usage', low_stock: 'usage', showcases: 'defects'}[kind];
    const unit = cost ? '' : kind === 'showcases' ? 'defects' : 'pcs';
    const defaults = () => ({...A.periodDefaults(), type: 'bar', barStyle: 'extruded'});
    let st = A.normalizePeriods(model, defaults());
    const fmt = v => cost ? peso(v) : String(v);
    // Map rows (usage / defects) summed over the checked periods; low_stock keeps only the items low on stock now.
    const totals = () => {
        const tot = {};
        A.chosenPeriods(model, st).forEach(r => Object.entries(r[field] || {}).forEach(([k, v]) => { if (kind !== 'low_stock' || lowNames.includes(k)) tot[k] = (tot[k] || 0) + Number(v); }));
        return Object.entries(tot).sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0])).map(([label, value]) => ({label, full: label, value}));
    };
    const data = () => cost ? A.chosenPeriods(model, st).map(r => ({label: r.label, full: r.full, value: Number(r.cost) || 0})) : totals();
    function draw(host, list) {
        host.replaceChildren();
        if (!list.length || list.every(d => !d.value)) {
            const p = document.createElement('p'); p.className = 'pmmd-empty';
            p.textContent = A.chosenPeriods(model, st).length ? (cost ? 'No invoices in the selected periods.' : kind === 'showcases' ? 'No defects logged in the selected periods.' : kind === 'low_stock' && !lowNames.length ? 'No item is low on stock right now.' : 'No material usage in the selected periods.') : 'No period selected. Pick at least one period, or press All.';
            host.append(p); return;
        }
        const W = Math.max(280, Math.floor(host.getBoundingClientRect().width) || 640), H = 300, L = 12, base = H - 44, plot = base - 40, n = list.length;
        const slot = (W - L - 12) / n, bw = Math.max(8, Math.min(54, slot * .6)), max = Math.max(...list.map(d => d.value)), face = {left: L, right: W - 12, zero: base, done: false};
        const svg = node('svg', {viewBox: `0 0 ${W} ${H}`, width: W, height: H, role: 'img', 'aria-label': $('h2').textContent});
        svg.append(node('line', {x1: L, x2: W - 12, y1: base, y2: base, stroke: '#ccd9eb'}));
        list.forEach((d, i) => {
            const cx = L + slot * i + slot / 2, x1 = cx - bw / 2, top = base - (d.value && max ? Math.max(d.value / max * plot, 2) : 0);
            const tip = node('title', {}, d.full + ': ' + fmt(d.value));
            const depth = d.value ? A.drawBar(svg, st.barStyle, x1, x1 + bw, top, base, '#4c80df', {}, tip, face) : 0;
            if (d.value) svg.append(node('text', {x: cx + depth / 2, y: top - depth - 6, 'text-anchor': 'middle', 'font-size': slot < 60 ? 10 : 12, 'font-weight': 800, fill: '#172033', stroke: '#fff', 'stroke-width': 4, 'paint-order': 'stroke', 'stroke-linejoin': 'round'}, fmt(d.value)));
            const max2 = Math.max(3, Math.floor(slot / 7)), name = d.label.length > max2 ? d.label.slice(0, max2 - 1) + '…' : d.label;
            svg.append(node('text', {x: cx, y: H - 18, 'text-anchor': 'middle', 'font-size': 12, fill: '#5f6f86'}, name));
        });
        host.append(svg);
    }
    function kpis(list) {
        const periods = A.chosenPeriods(model, st), total = list.reduce((s, d) => s + d.value, 0), top = [...list].sort((a, b) => b.value - a.value)[0];
        const k = cost
            ? [['Total cost', peso(total)], ['Periods with invoices', list.filter(d => d.value).length], ['Highest period', top && top.value ? top.full : '-'], ['Periods selected', periods.length]]
            : kind === 'showcases'
                ? [['Defects logged', total], ['Branches with defects', list.length], ['Most defects', top ? top.full : '-'], ['Periods selected', periods.length]]
                : [[kind === 'low_stock' ? 'Low stock items now' : 'Materials used', kind === 'low_stock' ? lowNames.length : list.length], ['Used in period', total + ' pcs'], ['Most used', top ? top.full : '-'], ['Periods selected', periods.length]];
        $('[data-pm-kpis]').innerHTML = k.map(([l, v], i) => `<div class="card pmmd-kpi pmmd-kpi-sm${i === 0 ? ' is-main' : ''}"><div><span>${esc(l)}</span><b title="${esc(v)}">${esc(v)}</b></div></div>`).join('');
    }
    function render(rebuild) {
        st = A.normalizePeriods(model, st);
        const all = data(), list = cost ? all : all.slice(0, 5), total = all.reduce((s, d) => s + d.value, 0);
        $('[data-pm-caption]').textContent = A.periodCaption(model, st) + (cost ? ' · Total ' + peso(total) : ' · Total ' + total + ' ' + unit);
        kpis(all);
        const chart = $('[data-pm-chart]'); chart.hidden = st.type === 'table';
        if (!chart.hidden) draw(chart, list);
        const h1 = cost ? 'Period' : kind === 'showcases' ? 'Branch' : 'Material', h2 = cost ? 'Invoice total' : kind === 'showcases' ? 'Defects' : 'Qty used';
        $('[data-pm-values]').innerHTML = all.length ? `<table class="pmmd-tbl"><thead><tr><th scope="col">${h1}</th><th scope="col" class="pmmd-num">${h2}</th></tr></thead><tbody>${all.map(d => `<tr><td data-label="${h1}">${esc(d.full)}</td><td data-label="${h2}" class="pmmd-num">${esc(fmt(d.value))}</td></tr>`).join('')}</tbody></table>` : '';
        if (rebuild !== false) options();
        sync();
    }
    function options() {
        const sel = (k, l, o) => `<label class="cov-type-label" data-gk-host="${k}">${l}<select data-gk="${k}" aria-label="${l}">${o.map(([x, y]) => `<option value="${x}"${st[k] === x ? ' selected' : ''}>${y}</option>`).join('')}</select></label>`;
        $('[data-go]').innerHTML = sel('type', 'Chart Type', [['bar', 'Bar'], ['table', 'Table']]) + sel('barStyle', 'Bar style', A.BAR_STYLES);
        $('[data-gk-host="barStyle"]').hidden = st.type !== 'bar';
    }
    card.addEventListener('change', e => { const s = e.target.closest('select[data-gk]'); if (s) { st[s.dataset.gk] = s.value; render(); } });
    card.addEventListener('click', e => {
        if (e.target.closest('[data-pm-reset]')) { st = defaults(); render(); }
        if (e.target.closest('[data-pm-done]')) $('details.cov-options').removeAttribute('open');
    });
    const sync = A.mountPeriods($('[data-pm-periods]'), model, () => st, () => render(false)) || (() => {});
    const pk = $('details.cov-period-picker'); if (pk) { pk.open = true; const t = $('.cov-period-picker-title', pk); if (t) t.textContent = 'Periods'; }
    render();
    let timer = 0, last = 0;
    new ResizeObserver(() => { const w = Math.floor($('[data-pm-chart]').getBoundingClientRect().width); if (!w || Math.abs(w - last) < 2) return; last = w; clearTimeout(timer); timer = setTimeout(() => render(false), 120); }).observe($('[data-pm-chart]'));

    // Download Report: Excel of this sub-tab with the same mode + checked periods.
    const dl = document.querySelector('[data-pmmd-download]');
    if (dl) dl.addEventListener('submit', () => {
        dl.querySelectorAll('.pmmd-gen').forEach(e => e.remove());
        const add = (k, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; i.className = 'pmmd-gen'; dl.append(i); };
        add('mode', st.period);
        // none checked = nothing to export; the server turns "no valid period" into a match-nothing filter
        const keys = A.chosenPeriods(model, st).map(r => r.key);
        (keys.length ? keys : ['none']).forEach(k => add('periods[]', k));
    });
})();
