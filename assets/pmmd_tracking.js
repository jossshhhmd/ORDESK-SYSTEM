/* V2.1041 PMMD Tracking: submit lock, inline panels, auto-submit filters, qty stepper, QR + sticker print, dashboard card, System Admin delete. */
(function () {
    'use strict';
    const $$ = (s, r) => [...(r || document).querySelectorAll(s)];

    // V2.1041 System Admin permanent delete: row checkboxes (form="pm-del-x") or a detail page's Delete button open an inline panel.
    // "Delete permanently" stays disabled until DELETE is typed; Esc / Cancel close it and return focus to the button that opened it.
    $$('form[data-pmmd-del]').forEach(form => {
        const boxes = $$('input[name="ids[]"]').filter(b => b.form === form), all = form.querySelector('[data-all]'), bar = form.querySelector('[data-bar]'),
            pan = form.querySelector('[data-panel]'), list = form.querySelector('[data-list]'), conf = form.querySelector('[name="confirm_text"]'),
            go = form.querySelector('[data-go]'), clear = form.querySelector('[data-clear]'), noun = form.querySelector('[data-noun]'), asks = $$('[data-pmmd-ask="' + form.id + '"]');
        let from = asks[0];
        const sync = () => {
            const s = boxes.filter(b => b.checked), n = s.length;
            $$('[data-n]', form).forEach(el => { el.textContent = n; });
            noun.textContent = noun.dataset.noun.split('|')[n === 1 ? 0 : 1];
            if (!n) { pan.hidden = true; conf.value = ''; }
            if (bar) { bar.hidden = !pan.hidden; clear.hidden = !n; asks[0].disabled = !n; all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
            boxes.forEach(b => b.closest('tr, .pmmd-loc')?.classList.toggle('is-sel', b.checked));
            list.replaceChildren(...s.map(b => Object.assign(document.createElement('li'), {textContent: b.dataset.name})));
            asks.forEach(a => a.setAttribute('aria-expanded', String(!pan.hidden)));
            go.disabled = conf.value !== 'DELETE';
        };
        const close = () => { pan.hidden = true; conf.value = ''; sync(); from?.focus(); };
        boxes.forEach(b => b.addEventListener('change', sync));
        all?.addEventListener('change', () => { boxes.forEach(b => { b.checked = all.checked; }); sync(); });
        clear?.addEventListener('click', () => { boxes.forEach(b => { b.checked = false; }); sync(); all.focus(); });
        asks.forEach(a => a.addEventListener('click', () => { from = a; pan.hidden = false; sync(); conf.focus(); }));
        form.querySelector('[data-cancel]').addEventListener('click', close);
        pan.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
        conf.addEventListener('input', sync);
        form.addEventListener('reset', () => setTimeout(sync, 0));
        sync();
    });

    // Archive / Restore ask inline instead of a browser pop-up: the button turns into "Archive this record? [Archive] [Cancel]".
    // Registered before the submit lock below so a "no" never locks the form.
    $$('form[data-pmmd-confirm]').forEach(form => {
        const btn = form.querySelector('button[type="submit"]'), ask = document.createElement('span');
        const mk = (text, cls, type) => Object.assign(document.createElement('button'), {type, className: 'btn ' + cls + ' pmmd-sm', textContent: text});
        const yes = mk(btn.textContent.trim(), 'btn-primary', 'submit'), no = mk('Cancel', 'btn-light', 'button'), q = document.createElement('span');
        ask.className = 'pmmd-ask'; ask.hidden = true; ask.setAttribute('role', 'group'); q.textContent = form.dataset.pmmdConfirm; ask.setAttribute('aria-label', q.textContent); // focus jumps into the group, so the screen reader reads the question first
        ask.append(q, yes, no); btn.after(ask);
        yes.addEventListener('click', () => { form.dataset.pmmdOk = '1'; });
        no.addEventListener('click', () => { ask.hidden = true; btn.hidden = false; btn.focus(); });
        ask.addEventListener('keydown', e => { if (e.key === 'Escape') no.click(); }); // Esc = Cancel, like the other inline panels
        form.addEventListener('submit', e => {
            if (form.dataset.pmmdOk) return;
            e.preventDefault(); btn.hidden = true; ask.hidden = false; yes.focus();
        });
    });

    // Disable the submit button after the first click so a double click cannot post twice.
    const unlock = form => { $$('button[type="submit"]', form).forEach(b => { b.disabled = false; }); delete form.dataset.pmmdOk; form.querySelectorAll('.pmmd-ask').forEach(a => { a.hidden = true; a.previousElementSibling.hidden = false; }); form.querySelector('[data-pmmd-qty]')?.dispatchEvent(new Event('input')); form.querySelector('[name="confirm_text"]')?.dispatchEvent(new Event('input')); }; // re-check DELETE so the delete button never comes back enabled
    const locked = [];
    $$('.pmmd-page form[method="post"]').forEach(form => form.addEventListener('submit', e => {
        if (e.defaultPrevented) return; // the inline confirm said "ask first": keep the buttons usable
        $$('button[type="submit"]', form).forEach(b => { b.disabled = true; });
        locked.push(form);
        setTimeout(() => unlock(form), 8000); // server error / slow reply
    }));
    // Browser Back to a form page (frozen copy or reloaded with the old typed values): buttons usable again and the typed values cleared,
    // so Back + Save cannot post the same record twice (required fields stop an empty Save). Widgets re-sync on the form's reset event.
    window.addEventListener('pageshow', e => {
        if (!e.persisted && ((performance.getEntriesByType('navigation')[0] || {}).type !== 'back_forward')) return;
        locked.length = 0;
        $$('.pmmd-page form[method="post"]').forEach(f => { f.reset(); unlock(f); });
    });

    // Real buttons that show or hide an inline panel (every button pointing at the same panel keeps aria-expanded in sync).
    $$('[data-pmmd-toggle]').forEach(btn => btn.addEventListener('click', () => {
        const box = document.getElementById(btn.dataset.pmmdToggle);
        if (!box) return;
        box.hidden = !box.hidden;
        $$('[data-pmmd-toggle="' + box.id + '"]').forEach(b => b.setAttribute('aria-expanded', String(!box.hidden)));
        if (!box.hidden) { box.scrollIntoView({block: 'nearest'}); box.querySelector('input:not([type=hidden]),select,textarea')?.focus(); }
    }));

    // A link like materials#pm-locs opens that panel (only opens, so a panel the server already opened stays open).
    const hashBox = location.hash.length > 1 && document.getElementById(location.hash.slice(1));
    if (hashBox && hashBox.hidden) document.querySelector('[data-pmmd-toggle="' + hashBox.id + '"]')?.click();

    // Filter selects / checkboxes apply right away (the Apply button stays for keyboard and no-JS use).
    $$('[data-pmmd-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit()));

    // Branch picker: the search box hides chips (and empty groups) live.
    $$('[data-pmmd-bpick]').forEach(box => {
        const chips = [...box.querySelectorAll('[data-pmmd-bc]')], none = box.querySelector('[data-pmmd-bnone]');
        const search = box.querySelector('[data-pmmd-bsearch]'), clear = box.querySelector('[data-pmmd-bclear]'), count = box.querySelector('[data-pmmd-bcount]');
        const apply = q => {
            chips.forEach(c => { c.hidden = q !== '' && !c.textContent.toLowerCase().includes(q); });
            let shown = 0;
            box.querySelectorAll('[data-pmmd-bgroup]').forEach(g => { const n = g.querySelectorAll('[data-pmmd-bc]:not([hidden])').length; g.hidden = !n; g.querySelector('[data-pmmd-bgn]').textContent = n; shown += n; });
            none.hidden = shown > 0; clear.hidden = q === '';
            count.textContent = q === '' ? chips.length + ' branches' : shown + ' of ' + chips.length;
        };
        // Chrome keeps the last focused radio as the group's Tab stop; once the search hides it, Tab skips the whole group.
        // On the user's own Tab out of the search box / Clear button, focus a visible chip and come back (then the browser's Tab lands on it).
        let usedRadio = false;
        box.addEventListener('focusin', e => { if (e.target.type === 'radio') usedRadio = true; });
        [search, clear].forEach(el => el.addEventListener('keydown', e => {
            const vis = chips.find(c => !c.hidden);
            if (e.key === 'Tab' && !e.shiftKey && usedRadio && vis) { vis.querySelector('input').focus({preventScroll: true}); el.focus({preventScroll: true}); }
        }));
        search.addEventListener('input', () => apply(search.value.trim().toLowerCase()));
        box.closest('form')?.addEventListener('reset', () => setTimeout(() => apply(search.value.trim().toLowerCase()))); // Back to a form: typed search and picks are cleared
        clear.addEventListener('click', () => { search.value = ''; apply(''); search.focus(); });
        search.addEventListener('keydown', e => {
            if (e.key === 'Enter') e.preventDefault(); // never submit the filter form from the search box
            else if (e.key === 'Escape' && search.value) { e.stopPropagation(); search.value = ''; apply(''); }
        });
        // Submit with no branch chosen: show every chip again so the native "select one" bubble can point at a visible radio.
        box.querySelectorAll('input[type=radio]').forEach(r => r.addEventListener('invalid', () => { if (search.value) { search.value = ''; apply(''); } }));
    });

    // List filter: the Branch button opens the picker inline under the filter row (Esc or the button closes it).
    $$('[data-pmmd-bfilter]').forEach(btn => {
        const panel = document.getElementById(btn.getAttribute('aria-controls'));
        const set = on => { panel.hidden = !on; btn.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) panel.querySelector('[data-pmmd-bsearch]').focus(); };
        btn.addEventListener('click', () => set(panel.hidden));
        panel.addEventListener('keydown', e => { if (e.key === 'Escape') { set(false); btn.focus(); } });
    });

    // Usage form: "Other" personnel needs a typed name.
    $$('[data-pmmd-personnel]').forEach(sel => {
        const wrap = sel.closest('form').querySelector('[data-pmmd-other]');
        const input = wrap && wrap.querySelector('input');
        const sync = () => { const on = sel.value === 'other'; wrap.hidden = !on; input.required = on; };
        if (wrap) { sel.addEventListener('change', sync); sel.form.addEventListener('reset', () => setTimeout(sync)); sync(); }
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
    // Same limits as the server (5 files, empty or other types refused, size from php.ini via data-pmmd-max / data-pmmd-total), shown inline before anything is sent.
    const mb = b => (Math.floor(b / 104857.6) / 10).toFixed(1).replace(/\.0$/, '') + ' MB'; // rounded down, same as pmmd_mb()
    $$('[data-pmmd-file]').forEach(inp => {
        const box = inp.labels[0], s = box.querySelector('small'), hint = s.textContent, max = Number(inp.dataset.pmmdMax) || 10 * 1024 * 1024, total = Number(inp.dataset.pmmdTotal) || 0;
        inp.addEventListener('change', () => {
            const files = [...inp.files], n = files.map(f => f.name);
            const bad = files.length > 5 ? 'Choose at most 5 files.' : (files.map(f => !/\.(pdf|jpe?g|png|xlsx)$/i.test(f.name) ? f.name + ' is not a PDF, JPG, PNG or XLSX file.' : !f.size ? f.name + ' is empty.' : f.size > max ? f.name + ' is larger than ' + mb(max) + '.' : '').find(Boolean) || (total && files.reduce((a, f) => a + f.size, 0) > total ? 'These files are larger than ' + mb(total) + ' together.' : ''));
            inp.setCustomValidity(bad); box.classList.toggle('is-bad', !!bad);
            s.textContent = bad || (n.length ? n.length + ' file' + (n.length > 1 ? 's' : '') + ': ' + n.join(', ') : hint);
        });
        inp.form.addEventListener('reset', () => setTimeout(() => inp.dispatchEvent(new Event('change')))); // Back to the form: picked files cleared, hint restored
    });

    // Long dropdowns (more than 12 options) become an inline search + chips under the field; the real <select> stays in the form (visually hidden, still validated).
    $$('.pmmd-page select').filter(sel => sel.options.length > 12).forEach(sel => {
        const wrap = document.createElement('div'), btn = document.createElement('button'), panel = document.createElement('div');
        const host = sel.closest('.pmmd-filters>div, .pmmd-fields>div') || sel.closest('form.pmmd-inline, .pmmd-inline') || sel.parentElement;
        wrap.className = 'pmmd-pick'; btn.type = 'button'; btn.className = 'btn btn-light pmmd-bfbtn'; btn.setAttribute('aria-expanded', 'false');
        panel.className = 'pmmd-bpanel pmmd-pickpanel'; panel.hidden = true;
        panel.innerHTML = '<div class="pmmd-bpick"><div class="pmmd-bbar"><div class="pmmd-bsearchbox"><svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13 13l5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><input type="search" class="pmmd-bsearch" autocomplete="off"><button type="button" class="pmmd-bclear" aria-label="Clear search" hidden>&times;</button></div><span class="pmmd-bcount" role="status" aria-live="polite"></span></div><div class="pmmd-bchips"></div><p class="pmmd-empty" hidden>Nothing matches.</p></div>';
        const search = panel.querySelector('input'), clear = panel.querySelector('.pmmd-bclear'), count = panel.querySelector('.pmmd-bcount'), none = panel.querySelector('.pmmd-empty'), list = panel.querySelector('.pmmd-bchips');
        const name = (sel.getAttribute('aria-label') || (sel.labels[0] && sel.labels[0].textContent) || 'option').trim().toLowerCase();
        const what = name.replace(/^(add|choose) /, ''); search.placeholder = 'Search ' + what; search.setAttribute('aria-label', 'Search ' + what);
        const chips = [...sel.options].filter(o => !(sel.required && o.value === '')).map(o => { const c = document.createElement('button'); c.type = 'button'; c.className = 'pmmd-bchip'; c.textContent = o.text; c.dataset.v = o.value; list.append(c); return c; });
        const show = () => { const q = search.value.trim().toLowerCase(); let n = 0; chips.forEach(c => { c.hidden = q !== '' && !c.textContent.toLowerCase().includes(q); if (!c.hidden) n++; c.classList.toggle('is-on', c.dataset.v === sel.value); c.setAttribute('aria-pressed', String(c.dataset.v === sel.value)); }); none.hidden = n > 0; clear.hidden = q === ''; count.textContent = q === '' ? chips.length + ' options' : n + ' of ' + chips.length; };
        const label = () => { btn.replaceChildren(Object.assign(document.createElement('span'), {textContent: sel.options[sel.selectedIndex]?.text || ''})); btn.insertAdjacentHTML('beforeend', '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="M5 8l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'); };
        const open = on => { panel.hidden = !on; btn.setAttribute('aria-expanded', String(on)); if (on) { show(); search.focus(); } };
        sel.replaceWith(wrap); wrap.append(sel, btn); sel.classList.add('pmmd-sr'); sel.tabIndex = -1; sel.setAttribute('aria-hidden', 'true'); host.after(panel);
        label(); show();
        sel.form?.addEventListener('reset', () => setTimeout(() => { label(); show(); })); // Back to the form: the chosen option goes back to the default
        btn.addEventListener('click', () => open(panel.hidden));
        // Save with nothing chosen: open the first empty picker only (like the browser, which also points at the first problem); focus after the browser has moved it.
        sel.addEventListener('invalid', () => { if (!sel.form.querySelector('.pmmd-pickpanel:not([hidden])')) { open(true); setTimeout(() => search.focus(), 0); } });
        sel.labels.forEach(l => l.addEventListener('click', e => { e.preventDefault(); open(true); }));
        search.addEventListener('input', show); clear.addEventListener('click', () => { search.value = ''; show(); search.focus(); });
        search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
        panel.addEventListener('keydown', e => { if (e.key === 'Escape') { open(false); btn.focus(); } });
        list.addEventListener('click', e => { const c = e.target.closest('.pmmd-bchip'); if (!c) return; sel.value = c.dataset.v; label(); open(false); btn.focus(); sel.dispatchEvent(new Event('change', {bubbles: true})); });
    });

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
