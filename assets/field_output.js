/* V2.1081 MIS Calendar: "Output" block on a schedule. Mounts every [data-fo="visit:ID|daily:..."] element, in the drawer and in My schedule.
   No <form> here: it also sits inside the On-site "Edit schedule" form. */
(() => {
    'use strict';
    const root = document.querySelector('[data-fcal-route]');
    if (!root || !root.dataset.fcalOutput) return;
    const API = root.dataset.fcalApi;
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const token = () => { try { return JSON.parse(document.getElementById('afConfig').textContent).csrf; } catch (e) { return ''; } };
    let uid = 0;

    async function call(params, body) {
        const res = await fetch(body ? API : API + '?' + new URLSearchParams(params), {method: body ? 'POST' : 'GET', credentials: 'same-origin', headers: {Accept: 'application/json'}, body});
        const j = await res.json().catch(() => ({}));
        if (!res.ok || !j.ok) throw new Error(j.message || 'Output could not be loaded. Reload and try again.');
        return j.data;
    }

    function compress(file) {
        return new Promise((resolve, reject) => {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { reject(new Error('Use a JPG, PNG or WEBP photo.')); return; }
            const url = URL.createObjectURL(file), img = new Image();
            img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('That photo could not be read.')); };
            img.onload = () => {
                URL.revokeObjectURL(url);
                // Each photo stays under 700 KB: below a 1 MB MySQL max_allowed_packet, and 10 of them below an 8 MB post_max_size.
                const shrink = (k, q) => {
                    const c = document.createElement('canvas');
                    c.width = Math.max(1, Math.round(img.naturalWidth * k)); c.height = Math.max(1, Math.round(img.naturalHeight * k));
                    const g = c.getContext('2d');
                    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
                    c.toBlob(b => {
                        if (!b) reject(new Error('That photo could not be processed.'));
                        else if (b.size <= 700 * 1024) resolve(b);
                        else shrink(q > 0.6 ? k : k * 0.8, q > 0.6 ? q - 0.1 : q);
                    }, 'image/jpeg', q);
                };
                shrink(Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight)), 0.8);
            };
            img.src = url;
        });
    }

    const badge = s => '<span class="fo-badge ' + (s === 'DONE' ? 'fo-done">Done' : 'fo-pending">Pending') + '</span>';
    const gallery = list => list.length ? '<div class="fo-grid">' + list.map((p, i) => '<a class="fo-thumb" href="' + esc(p.url) + '" target="_blank" rel="noopener" aria-label="Open photo ' + (i + 1) + '"><img src="' + esc(p.url) + '" alt="Photo ' + (i + 1) + '" loading="lazy"></a>').join('') + '</div>' : '';

    function mount(box) {
        if (box.foReady) return;
        box.foReady = true;
        box.classList.add('fo');
        const n = ++uid;
        let data = null, draft = null, busy = false;
        const say = (text, bad) => { const m = box.querySelector('[data-fo-msg]'); if (m) { m.textContent = text; m.className = 'fo-msg' + (bad ? ' fo-bad' : ''); } };
        const head = status => '<div class="fo-head"><h3>Output</h3>' + (status ? badge(status) : '') + '</div>';

        function card(o) {
            const note = !o.mine ? ''
                : o.locked ? 'Locked. Ask your Team Coordinator to reopen it.'
                : o.reopened ? 'Reopened by your Team Coordinator. You can edit it again.'
                : 'Submitted ' + o.submitted + '. You can edit this ' + (o.status === 'DONE' ? 'until 11:59 PM today.' : 'until you mark it Done.');
            return '<div class="fo-card">' + (o.mine ? '' : '<p class="fo-who"><b>' + esc(o.name) + '</b> · Submitted ' + esc(o.submitted) + ' ' + badge(o.status) + '</p>')
                + '<p class="fo-text">' + esc(o.remarks) + '</p>' + gallery(o.photos)
                + (note ? '<p class="fo-note">' + esc(note) + '</p>' : (o.photos.length ? '<p class="fo-note">Click a photo to view it full size.</p>' : ''))
                + (o.can_edit ? '<button type="button" class="fo-btn fo-soft" data-fo-edit="' + o.id + '">Edit output</button>' : '')
                + (o.can_reopen && !o.mine ? '<button type="button" class="fo-btn fo-line" data-fo-reopen="' + o.id + '">Reopen output</button>' : '')
                + (o.can_reopen && o.mine && o.locked ? '<button type="button" class="fo-btn fo-line" data-fo-reopen="' + o.id + '">Reopen output</button>' : '') + '</div>';
        }

        function thumbs() {
            const all = draft.keep.concat(draft.add);
            const grid = box.querySelector('[data-fo-thumbs]');
            grid.innerHTML = all.map((p, i) => '<div class="fo-pick"><span class="fo-thumb"><img src="' + esc(p.url) + '" alt="Photo ' + (i + 1) + '"></span><button type="button" class="fo-btn fo-remove" data-fo-remove="' + i + '" aria-label="Remove photo ' + (i + 1) + '">Remove</button></div>').join('');
            box.querySelector('[data-fo-count]').textContent = all.length + ' of ' + data.max + ' photos';
            box.querySelectorAll('[data-fo-add]').forEach(b => { b.disabled = busy || all.length >= data.max; });
        }

        function form() {
            return '<fieldset class="fo-status"><legend>Status</legend>' + [['DONE', 'Done'], ['PENDING', 'Pending']].map(([v, l]) => '<label><input type="radio" name="fo_status_' + n + '" value="' + v + '" data-fo-status' + (draft.status === v ? ' checked' : '') + '>' + l + '</label>').join('') + '</fieldset>'
                + '<label class="fo-field" for="foText' + n + '">What was done</label><textarea id="foText' + n + '" rows="4" maxlength="4000" data-fo-text placeholder="Example: Replaced printer toner and tested payroll PC">' + esc(draft.remarks) + '</textarea>'
                + '<p class="fo-field">Photos (optional, up to ' + data.max + ')</p><div class="fo-grid" data-fo-thumbs></div>'
                + '<div class="fo-adds"><button type="button" class="fo-btn fo-line fo-desk" data-fo-add="files">+ Add photos</button><button type="button" class="fo-btn fo-line fo-phone" data-fo-add="camera">Take photo</button><button type="button" class="fo-btn fo-line fo-phone" data-fo-add="files">From gallery</button><span class="fo-note" data-fo-count></span></div>'
                + '<input type="file" hidden multiple accept="image/jpeg,image/png,image/webp" data-ordesk-file-preview="off" data-fo-input="files"><input type="file" hidden accept="image/jpeg,image/png,image/webp" capture="environment" data-ordesk-file-preview="off" data-fo-input="camera">'
                + '<button type="button" class="fo-btn fo-main" data-fo-submit>Submit output</button>';
        }

        function render() {
            const mine = data.outputs.find(o => o.mine);
            let html = head(!draft && mine ? mine.status : '');
            data.outputs.forEach(o => { if (!(draft && o.mine)) html += card(o); });
            data.legacy.forEach(o => { html += '<div class="fo-card"><p class="fo-who"><b>' + esc(o.name) + '</b> · Submitted ' + esc(o.submitted) + '</p><p class="fo-text">' + esc(o.remarks) + '</p>' + (o.url ? gallery([{url: o.url}]) : '') + '</div>'; });
            if (draft) html += form();
            else if (data.can_add) html += (data.outputs.length || data.legacy.length ? '' : '<p class="fo-note">No output yet.</p>') + '<button type="button" class="fo-btn fo-main" data-fo-new>Add output</button>';
            else if (data.future) html += '<p class="fo-note">You can add the output on the schedule date.</p>';
            else if (!data.outputs.length && !data.legacy.length) html += '<p class="fo-note">No output yet.</p>';
            box.innerHTML = html + '<p class="fo-msg" data-fo-msg role="status" aria-live="polite"></p>';
            if (draft) thumbs();
        }

        async function load() {
            box.innerHTML = head('') + '<p class="fo-note" role="status">Loading output…</p>';
            try { data = await call({action: 'output', key: box.dataset.fo, date: box.dataset.date || ''}); draft = null; render(); }
            catch (e) { box.innerHTML = head('') + '<p class="fo-msg fo-bad" role="alert">' + esc(e.message) + '</p><button type="button" class="fo-btn fo-line" data-fo-retry>Try again</button>'; }
        }

        async function submit() {
            if (!draft.remarks.trim()) { say('Write what was done.', true); box.querySelector('[data-fo-text]').focus(); return; }
            const body = new FormData();
            Object.entries({action: 'output_save', csrf_token: token(), key: box.dataset.fo, date: box.dataset.date || '', status: draft.status, remarks: draft.remarks, keep: draft.keep.map(p => p.id).join(',')}).forEach(([k, v]) => body.append(k, v));
            draft.add.forEach(p => body.append('pictures[]', p.blob, 'photo.jpg'));
            busy = true; box.querySelector('[data-fo-submit]').disabled = true; say('Saving…');
            try { await call(null, body); draft.add.forEach(p => URL.revokeObjectURL(p.url)); busy = false; await load(); }
            catch (e) { busy = false; box.querySelector('[data-fo-submit]').disabled = false; say(e.message, true); }
        }

        box.addEventListener('click', async e => {
            e.stopPropagation();
            const b = e.target.closest('button');
            if (!b || busy) return;
            if (b.hasAttribute('data-fo-retry')) load();
            else if (b.hasAttribute('data-fo-new')) { draft = {status: 'DONE', remarks: '', keep: [], add: []}; render(); box.querySelector('[data-fo-text]').focus(); }
            else if (b.dataset.foEdit) { const o = data.outputs.find(x => String(x.id) === b.dataset.foEdit); draft = {status: o.status, remarks: o.remarks, keep: o.photos.slice(), add: []}; render(); }
            else if (b.dataset.foAdd) box.querySelector('[data-fo-input="' + b.dataset.foAdd + '"]').click();
            else if (b.dataset.foRemove !== undefined) {
                const i = Number(b.dataset.foRemove);
                if (i < draft.keep.length) draft.keep.splice(i, 1); else URL.revokeObjectURL(draft.add.splice(i - draft.keep.length, 1)[0].url);
                thumbs();
            } else if (b.hasAttribute('data-fo-submit')) submit();
            else if (b.dataset.foReopen) {
                if (!b.dataset.armed) { b.dataset.armed = '1'; b.textContent = 'Confirm: let them edit again'; return; }
                busy = true;
                try { await call(null, new URLSearchParams({action: 'output_reopen', csrf_token: token(), id: b.dataset.foReopen})); busy = false; await load(); }
                catch (err) { busy = false; say(err.message, true); }
            }
        });
        box.addEventListener('input', e => { e.stopPropagation(); if (draft && e.target.matches('[data-fo-text]')) draft.remarks = e.target.value; });
        box.addEventListener('change', async e => {
            e.stopPropagation();
            if (!draft) return;
            if (e.target.matches('[data-fo-status]')) draft.status = e.target.value;
            if (!e.target.matches('[data-fo-input]')) return;
            const files = Array.from(e.target.files), room = data.max - draft.keep.length - draft.add.length;
            e.target.value = '';
            busy = true; thumbs(); say('Processing photos…');
            let problem = files.length > room ? 'Only ' + data.max + ' photos allowed. The extra ones were not added.' : '';
            for (const file of files.slice(0, room)) {
                try { const blob = await compress(file); draft.add.push({blob, url: URL.createObjectURL(blob)}); } catch (err) { problem = err.message; }
            }
            busy = false; thumbs(); say(problem, !!problem);
        });
        load();
    }

    const scan = node => { if (node.nodeType !== 1) return; if (node.matches('[data-fo]')) mount(node); node.querySelectorAll('[data-fo]').forEach(mount); };
    new MutationObserver(list => list.forEach(m => m.addedNodes.forEach(scan))).observe(document.body, {childList: true, subtree: true});
    scan(document.body);
})();
