/* V2.1029 LGT approved forms: attachment merge for the PDF (single form + batch page) and the Approved Requests list (period filter, selection strip).
   Needs pdf-lib + html2canvas on the form pages, and audit_directory_insights.js (ORDESKAuditDirectory) on the list. */
(function () {
    'use strict';
    var W = 595.28, H = 841.89, M = 28, MAX_ATT = 15 * 1048576;
    var AP = (document.querySelector('script[data-ap-base]') || {dataset: {}}).dataset.apBase || 'ceo'; // LOG pages set data-ap-base="log"; LGT keeps the ceo_* URLs
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var ascii = function (s) { return String(s || '').replace(/[^\x20-\x7E]/g, '?'); }; // standard PDF fonts cannot draw other characters

    function fitBox(w0, h0, top) {
        var w = W - 2 * M, h = w * h0 / w0, maxH = H - M - top;
        if (h > maxH) { h = maxH; w = h * w0 / h0; }
        return { w: w, h: h, x: (W - w) / 2, y: H - top - h };
    }

    function notice(pdf, att, why) {
        return pdf.embedFont(PDFLib.StandardFonts.Helvetica).then(function (font) {
            var page = pdf.addPage([W, H]), gray = PDFLib.rgb(0.35, 0.4, 0.5);
            page.drawText(ascii(att.label) + ' attachment', { x: M, y: H - M - 10, size: 10, font: font, color: gray });
            page.drawText('Attachment not included', { x: M, y: H / 2 + 30, size: 20, font: font, color: PDFLib.rgb(0.1, 0.15, 0.25) });
            page.drawText(ascii(att.name).slice(0, 80), { x: M, y: H / 2, size: 12, font: font });
            page.drawText(why, { x: M, y: H / 2 - 22, size: 11, font: font, color: gray });
            page.drawText('Download it separately from the ticket.', { x: M, y: H / 2 - 40, size: 11, font: font, color: gray });
        });
    }

    function label(pdf, page, att) {
        return pdf.embedFont(PDFLib.StandardFonts.Helvetica).then(function (font) {
            page.drawText(ascii(att.label) + ' attachment', { x: M, y: page.getHeight() - 16, size: 10, font: font, color: PDFLib.rgb(0.45, 0.45, 0.45) });
        });
    }

    /* Adds the ticket attachment after the form page(s). Never skips silently: any failure becomes a notice page. */
    function appendAttachment(pdf, att) {
        var mime = String(att.mime || '').toLowerCase();
        var xlsx = window.ApprFiles && /\.xlsx$/i.test(att.name || ''); // Excel pages: LOG/LGT load approval_files.js, other pages do not
        if (!xlsx && !/^(application\/pdf|image\/jpeg|image\/png)$/.test(mime)) return notice(pdf, att, 'This file type cannot be merged into the PDF.');
        if (Number(att.size) > MAX_ATT) return notice(pdf, att, 'The file is larger than 15 MB.');
        return fetch(att.url || AP + '_approval_file.php?id=' + encodeURIComponent(att.id), { credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.arrayBuffer();
        }).then(function (bytes) {
            if (bytes.byteLength > MAX_ATT) return notice(pdf, att, 'The file is larger than 15 MB.');
            var before = pdf.getPageCount(), labelNew = function () { return Promise.all(pdf.getPages().slice(before).map(function (p) { return label(pdf, p, att); })); };
            if (xlsx) return ApprFiles.appendXlsx(pdf, bytes).then(labelNew);
            if (mime === 'application/pdf') {
                return PDFLib.PDFDocument.load(bytes).then(function (src) {
                    return pdf.copyPages(src, src.getPageIndices());
                }).then(function (pages) {
                    pages.forEach(function (p) { pdf.addPage(p); });
                    return window.ApprFiles ? labelNew() : label(pdf, pages[0], att); // LOG/LGT label every page
                });
            }
            return (mime === 'image/png' ? pdf.embedPng(bytes) : pdf.embedJpg(bytes)).then(function (img) {
                var page = pdf.addPage([W, H]), b = fitBox(img.width, img.height, M + 14);
                page.drawImage(img, { x: b.x, y: b.y, width: b.w, height: b.h });
                return label(pdf, page, att);
            });
        }).catch(function (e) { console.error(e); return notice(pdf, att, 'The file could not be read.'); });
    }

    function addCanvasPage(pdf, canvas) {
        var b = fitBox(canvas.width, canvas.height, M); // read before the caller frees the canvas
        return pdf.embedJpg(canvas.toDataURL('image/jpeg', 0.92)).then(function (img) {
            pdf.addPage([W, H]).drawImage(img, { x: b.x, y: b.y, width: b.w, height: b.h });
        });
    }

    function save(blob, name) {
        var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name;
        document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    }

    /* Batch page: combined = form page then every attachment; separate = form, its attachment, next form... Sequential to keep memory low. */
    function initBatch(root) {
        var btn = $('[data-adt-dl="pdf"]', root), err = $('#adt-dl-error'), prog = $('#ceaf-progress'), cb = $('[data-ceaf-att]', root);
        var pages = $$('[data-adt-page]', root), items = $$('[data-ceaf-files] > li', root), combined = root.dataset.layout === 'combined';
        var attOf = function (el) { var d = el.dataset; return { id: d.fileId, url: d.url, mime: d.fileMime, name: d.fileName, size: d.fileSize, label: d.fileLabel }; };
        var addFiles = function (p, pdf, root) { $$('[data-ceaf-file]', root).forEach(function (el) { p = p.then(function () { return appendAttachment(pdf, attOf(el)); }); }); return p; };
        var run = function () {
            var withAtt = cb && cb.checked, label0 = btn.textContent;
            err.hidden = true; btn.disabled = true; btn.textContent = 'Preparing...'; prog.hidden = false;
            var chain = PDFLib.PDFDocument.create().then(function (pdf) {
                var p = Promise.resolve();
                pages.forEach(function (el, i) {
                    p = p.then(function () {
                        prog.textContent = 'Preparing ' + (i + 1) + ' of ' + pages.length + '...';
                        return html2canvas(el, { scale: 2, backgroundColor: '#ffffff' }).then(function (canvas) {
                            var done = addCanvasPage(pdf, canvas);
                            canvas.width = canvas.height = 0; // free the bitmap
                            return done;
                        });
                    });
                    if (!combined && withAtt && items[i]) p = addFiles(p, pdf, items[i]);
                });
                if (combined && withAtt) items.forEach(function (li) { p = addFiles(p, pdf, li); });
                return p.then(function () { return pdf.save(); });
            }).then(function (bytes) { save(new Blob([bytes], { type: 'application/pdf' }), root.dataset.base + '.pdf'); });
            return chain.catch(function (e) {
                console.error(e); err.textContent = 'The file could not be created. Select fewer requests, use Print, or refresh and try again.'; err.hidden = false;
            }).then(function () { btn.disabled = false; btn.textContent = label0; prog.hidden = true; });
        };
        btn.addEventListener('click', run);
        if (root.dataset.auto === '1') run();
    }

    /* Approved Requests list: period filter (shared picker) + selection strip (max 20). */
    function initList(root) {
        var A = window.ORDESKAuditDirectory, cards = $$('.cea-ap-card', root), max = Number(root.dataset.max) || 20;
        var strip = $('[data-ap-strip]', root), empty = $('[data-ap-empty]', root);
        var today = root.dataset.today || new Date().toISOString().slice(0, 10), cy = Number(today.slice(0, 4));
        var years = cards.map(function (c) { return Number(c.dataset.date.slice(0, 4)); }).filter(Boolean);
        var first = Math.min.apply(null, years.concat(cy)), last = Math.min(cy, Math.max.apply(null, years.concat(first)));
        var mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var p2 = function (n) { return (n < 10 ? '0' : '') + n; };
        var mk = function (s, e, id, lab, full) { return { id: id, label: lab, full: full, start: s, end: e, state: s > today ? 'future' : (e >= today ? 'current' : 'past') }; };
        var model = { year: last, years: [], today: today, periods: { monthly: {}, quarterly: {}, yearly: [] } };
        for (var y = first; y <= cy; y++) {
            model.years.push(y); model.periods.monthly[y] = []; model.periods.quarterly[y] = [];
            for (var m = 1; m <= 12; m++) model.periods.monthly[y].push(mk(y + '-' + p2(m) + '-01', y + '-' + p2(m) + '-' + p2(new Date(y, m, 0).getDate()), String(m), mon[m - 1], mon[m - 1] + ' ' + y));
            for (var q = 1; q <= 4; q++) model.periods.quarterly[y].push(mk(y + '-' + p2(q * 3 - 2) + '-01', y + '-' + p2(q * 3) + '-' + p2(new Date(y, q * 3, 0).getDate()), String(q), 'Q' + q, 'Q' + q + ' ' + y));
            model.periods.yearly.push(mk(y + '-01-01', y + '-12-31', String(y), String(y), String(y)));
        }
        var state = A.normalizePeriods(model, A.periodDefaults());

        strip.innerHTML = '<span class="cea-ap-count" data-ap-count aria-live="polite"></span>'
            + '<label class="ceaf-att-opt"><input type="checkbox" data-ap-att checked> <span>Include attachment</span></label>'
            + '<button type="button" class="btn btn-primary" data-ap-go="combined">Combined form (1 page)</button>'
            + '<button type="button" class="btn btn-light" data-ap-go="separate">Separate forms (1 PDF)</button>'
            + '<span class="cea-ap-note" data-ap-note role="alert" hidden></span>';
        var count = $('[data-ap-count]', strip), note = $('[data-ap-note]', strip), goBtns = $$('[data-ap-go]', strip);
        var picks = function () { return cards.map(function (c) { return $('[data-ap-pick]', c); }).filter(function (i) { return i.checked; }); };
        var money = function (n) { return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };

        function refreshStrip() {
            var on = picks(), total = 0;
            on.forEach(function (i) { total += Number(i.closest('.cea-ap-card').dataset.amount) || 0; });
            count.textContent = on.length + ' selected · Total ' + money(total) + ' · max ' + max;
            goBtns.forEach(function (b) { b.disabled = !on.length; });
        }
        function filter() {
            var rows = A.chosenPeriods(model, state), shown = 0;
            cards.forEach(function (c) {
                var d = c.dataset.date, ok = rows.some(function (p) { return d >= p.start && d <= p.end; });
                c.hidden = !ok; if (ok) shown++; else $('[data-ap-pick]', c).checked = false;
            });
            empty.hidden = shown > 0; note.hidden = true; refreshStrip();
        }
        A.mountPeriods($('[data-ld-periods]', root), model, function () { return state; }, filter);
        root.addEventListener('change', function (e) {
            if (!e.target.matches('[data-ap-pick]')) return;
            if (picks().length > max) { e.target.checked = false; note.textContent = 'You can select up to ' + max + ' requests.'; note.hidden = false; }
            else note.hidden = true;
            refreshStrip();
        });
        strip.addEventListener('click', function (e) {
            var b = e.target.closest('[data-ap-go]'); if (!b || b.disabled) return;
            var ids = picks().map(function (i) { return i.value; });
            if (!ids.length || ids.length > max) return;
            location.href = AP + '_approved_forms.php?ids=' + ids.join(',') + '&layout=' + b.dataset.apGo + '&att=' + ($('[data-ap-att]', strip).checked ? 1 : 0) + '&auto=1';
        });
        filter();
    }

    /* Single form: attachment thumbnails inside the form card, so the JPEG and PDF show the attachment without opening the file.
       Never blocks a download: any failure becomes a plain file tile. Needs pdf.js (assets/vendor/report/pdf.min.js) for PDFs. */
    var THUMB_PAGES = 3, THUMB_W = 240;
    function thumbTile(row, text) { var d = document.createElement('div'); d.className = 'ceaf-thumb-tile'; d.textContent = text; row.appendChild(d); }
    function thumbPage(doc, row, i) {
        return doc.getPage(i).then(function (page) {
            var vp = page.getViewport({ scale: THUMB_W * 2 / page.getViewport({ scale: 1 }).width }), c = document.createElement('canvas');
            c.width = Math.round(vp.width); c.height = Math.round(vp.height); c.className = 'ceaf-thumb'; row.appendChild(c);
            return page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
        });
    }
    /* Admin Ticketing form: one [data-adt-thumb] block per file, drawn in order (sequential keeps pdf.js memory low). */
    function initAdminThumbs(box) {
        var p = Promise.resolve();
        $$('[data-adt-thumb]', box).forEach(function (el) {
            var d = el.dataset;
            p = p.then(function () { return thumbFile($('[data-ceaf-thumb-row]', el), { url: d.url, mime: d.mime, size: d.size }); });
        });
        return p;
    }
    function initThumbs(box) {
        var items = $$('[data-ceaf-file]', box), many = items.length > 1, p = Promise.resolve();
        items.forEach(function (el) { // several files: first page only, in a tile; one file: up to THUMB_PAGES
            var d = el.dataset;
            p = p.then(function () { return thumbFile($('[data-ceaf-thumb-row]', el), { url: d.url, mime: d.fileMime, size: d.fileSize, name: d.fileName }, many ? $('.ceaf-thumbs-name', el) : null); });
        });
        return p;
    }
    function thumbFile(row, f, tileName) {
        var mime = String(f.mime || '').toLowerCase(), url = f.url;
        var fallback = function () { row.textContent = ''; thumbTile(row, 'Preview not available for this file'); };
        if (Number(f.size) > MAX_ATT) { fallback(); return Promise.resolve(); }
        var read = function () { return fetch(url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.arrayBuffer(); }); };
        if (window.ApprFiles && /\.xlsx$/i.test(f.name || '')) {
            return read().then(function (bytes) { return ApprFiles.xlsxThumbs(row, bytes, tileName ? 1 : THUMB_PAGES, THUMB_W); })
                .then(function (more) { if (more && !tileName) thumbTile(row, '+' + more + ' more page' + (more === 1 ? '' : 's') + ' in the attached file'); })
                .catch(function (e) { console.error(e); fallback(); });
        }
        if (/^image\/(jpeg|png)$/.test(mime)) {
            return new Promise(function (done) {
                var img = new Image(); img.className = 'ceaf-thumb'; img.alt = '';
                img.onload = done; img.onerror = function () { fallback(); done(); };
                row.appendChild(img); img.src = url;
            });
        }
        if (mime === 'application/pdf' && window.pdfjsLib) {
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'assets/vendor/report/pdf.worker.min.js';
            return read()
                .then(function (bytes) { return pdfjsLib.getDocument({ data: bytes }).promise; })
                .then(function (doc) {
                    var n = Math.min(doc.numPages, tileName ? 1 : THUMB_PAGES), p = Promise.resolve();
                    if (tileName && doc.numPages > 1) tileName.textContent += ' (' + doc.numPages + ' pages)';
                    for (var i = 1; i <= n; i++) p = p.then(thumbPage.bind(null, doc, row, i));
                    return p.then(function () { if (!tileName && doc.numPages > n) thumbTile(row, '+' + (doc.numPages - n) + ' more page' + (doc.numPages - n === 1 ? '' : 's') + ' in the attached PDF'); });
                }).catch(function (e) { console.error(e); fallback(); });
        }
        fallback(); return Promise.resolve();
    }

    function appendAll(pdf, root) {
        return $$('[data-ceaf-file]', root).reduce(function (p, el) {
            var d = el.dataset;
            return p.then(function () { return appendAttachment(pdf, { id: d.fileId, url: d.url, mime: d.fileMime, name: d.fileName, size: d.fileSize, label: d.fileLabel }); });
        }, Promise.resolve());
    }

    window.LgtAppr = { appendAttachment: appendAttachment, appendAll: appendAll };
    document.addEventListener('DOMContentLoaded', function () {
        var batch = $('#ceaf-batch'), list = $('[data-ap-list]'), thumbs = $('#ceaf-thumbs');
        if (thumbs) window.LgtAppr.thumbsReady = initThumbs(thumbs);
        var adtThumbs = $('#adt-thumbs');
        if (adtThumbs) window.LgtAppr.thumbsReady = initAdminThumbs(adtThumbs);
        if (batch && window.PDFLib && window.html2canvas) initBatch(batch);
        if (list && window.ORDESKAuditDirectory) initList(list);
    });
})();
