/* V2.1104 Attachments of LOG + LGT approvals: preview cards, file picker, popup viewer, own Excel (.xlsx) reader
   on canvas, and the Excel pages / tiles of the approval PDF. Text only ever reaches the screen through canvas or
   textContent. Libraries (JSZip, pdf.js) load on first use. */
(function () {
    'use strict';
    var SRC = (document.currentScript && document.currentScript.src) || 'assets/approval_files.js';
    var BASE = SRC.replace(/approval_files\.js.*$/, '') + 'vendor/report/';
    var MAX_FILE = 10 * 1048576, MAX_TOTAL = 25 * 1048576;
    var MAX_ROWS = 3000, MAX_COLS = 60, MAX_XML = 40 * 1048576; // shortcut: bigger sheets are cut (and say so) / refused
    var PDF_MAX_PAGES = 30; // Excel pages per file inside the approval PDF
    var NUM_W = 36, HEAD_H = 20, FONT = "Calibri, 'Segoe UI', Arial, sans-serif";

    var loading = {};
    function lib(name, file) {
        if (window[name]) return Promise.resolve(window[name]);
        return loading[file] || (loading[file] = new Promise(function (ok, no) {
            var s = document.createElement('script'); s.src = BASE + file;
            s.onload = function () { ok(window[name]); };
            s.onerror = function () { delete loading[file]; no(new Error('Could not load ' + file)); };
            document.head.appendChild(s);
        }));
    }
    function pdfjs() { return lib('pdfjsLib', 'pdf.min.js').then(function (p) { p.GlobalWorkerOptions.workerSrc = BASE + 'pdf.worker.min.js'; return p; }); }

    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
    function mb(n) { return (n / 1048576).toFixed(2) + ' MB'; }
    function plural(n, w) { return n + ' ' + w + (n === 1 ? '' : 's'); }
    function kindOf(name) {
        var x = String(name).toLowerCase().split('.').pop();
        return x === 'xlsx' || x === 'pdf' ? x : (x === 'jpg' || x === 'jpeg' || x === 'png' ? 'img' : '');
    }

    /* ---------- XLSX ---------- */
    function all(n, tag) { return n ? Array.prototype.slice.call(n.getElementsByTagNameNS('*', tag)) : []; }
    function kids(n, tag) { return n ? Array.prototype.filter.call(n.children, function (c) { return c.localName === tag; }) : []; }
    function kid(n, tag) { return kids(n, tag)[0]; }
    function attr(n, a, d) { return n && n.hasAttribute(a) ? n.getAttribute(a) : d; }
    function yes(n, a) { var v = attr(n, a, ''); return v === '1' || v === 'true'; }
    function richText(n) { return all(n, 't').filter(function (t) { return t.parentNode.localName !== 'rPh'; }).map(function (t) { return t.textContent; }).join(''); }
    function xml(zip, path) {
        var f = zip.file(path);
        if (!f) return Promise.resolve(null);
        if (f._data && f._data.uncompressedSize > MAX_XML) return Promise.reject(new Error('This sheet is too large to preview.'));
        return f.async('string').then(function (s) { return new DOMParser().parseFromString(s, 'application/xml'); });
    }

    var INDEXED = ('000000 FFFFFF FF0000 00FF00 0000FF FFFF00 FF00FF 00FFFF 000000 FFFFFF FF0000 00FF00 0000FF FFFF00 FF00FF 00FFFF ' +
        '800000 008000 000080 808000 800080 008080 C0C0C0 808080 9999FF 993366 FFFFCC CCFFFF 660066 FF8080 0066CC CCCCFF ' +
        '000080 FF00FF FFFF00 00FFFF 800080 800000 008080 0000FF 00CCFF CCFFFF CCFFCC FFFF99 99CCFF FF99CC CC99FF FFCC99 ' +
        '3366FF 33CCCC 99CC00 FFCC00 FF9900 FF6600 666699 969696 003366 339966 003300 333300 993300 993366 333399 333333').split(' ');

    function tint(hex, t) {
        if (!t) return hex;
        var r = parseInt(hex.slice(1, 3), 16) / 255, g = parseInt(hex.slice(3, 5), 16) / 255, b = parseInt(hex.slice(5, 7), 16) / 255;
        var max = Math.max(r, g, b), min = Math.min(r, g, b), l = (max + min) / 2, d = max - min, h = 0, s = 0;
        if (d) {
            s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
            h = (max === r ? (g - b) / d + (g < b ? 6 : 0) : max === g ? (b - r) / d + 2 : (r - g) / d + 4) / 6;
        }
        l = t < 0 ? l * (1 + t) : l * (1 - t) + t;
        var q = l < 0.5 ? l * (1 + s) : l + s - l * s, p = 2 * l - q;
        var ch = function (v) {
            v = (v + 1) % 1;
            var c = v < 1 / 6 ? p + (q - p) * 6 * v : v < 0.5 ? q : v < 2 / 3 ? p + (q - p) * (2 / 3 - v) * 6 : p;
            return ('0' + Math.round(c * 255).toString(16)).slice(-2);
        };
        return '#' + ch(h + 1 / 3) + ch(h) + ch(h - 1 / 3);
    }

    function readStyles(doc, theme) {
        var scheme = all(theme, 'clrScheme')[0];
        var slot = function (n) { var c = kid(kid(scheme, n), 'srgbClr') || kid(kid(scheme, n), 'sysClr'); return c ? '#' + attr(c, 'lastClr', attr(c, 'val', '000000')) : null; };
        var themed = ['lt1', 'dk1', 'lt2', 'dk2', 'accent1', 'accent2', 'accent3', 'accent4', 'accent5', 'accent6'].map(slot);
        var color = function (n) {
            if (!n) return null;
            var c = null;
            if (n.hasAttribute('rgb')) c = '#' + n.getAttribute('rgb').slice(-6);
            else if (n.hasAttribute('theme')) c = themed[+n.getAttribute('theme')] || null;
            else if (n.hasAttribute('indexed')) { var i = INDEXED[+n.getAttribute('indexed')]; c = i ? '#' + i : null; }
            return c && /^#[0-9a-f]{6}$/i.test(c) ? tint(c, +attr(n, 'tint', 0)) : null;
        };
        var list = function (group, tag) { return kids(kid(doc && doc.documentElement, group), tag); };
        var on = function (f, tag) { var n = kid(f, tag); return !!n && attr(n, 'val', '1') !== '0' && attr(n, 'val', '1') !== 'none'; };
        var fonts = list('fonts', 'font').map(function (f) { return { b: on(f, 'b'), i: on(f, 'i'), u: on(f, 'u'), size: +attr(kid(f, 'sz'), 'val', 11), color: color(kid(f, 'color')) }; });
        var fills = list('fills', 'fill').map(function (f) { var p = kid(f, 'patternFill'); return p && attr(p, 'patternType', '') === 'solid' ? color(kid(p, 'fgColor')) : null; });
        var borders = list('borders', 'border').map(function (b) {
            var out = {};
            [['l', 'left'], ['l', 'start'], ['r', 'right'], ['r', 'end'], ['t', 'top'], ['b', 'bottom']].forEach(function (s) {
                var n = kid(b, s[1]);
                if (n && attr(n, 'style', '') && attr(n, 'style', '') !== 'none') out[s[0]] = { color: color(kid(n, 'color')) || '#000000', width: /medium|thick|double/.test(n.getAttribute('style')) ? 2 : 1 };
            });
            return out;
        });
        var formats = {};
        list('numFmts', 'numFmt').forEach(function (n) { formats[n.getAttribute('numFmtId')] = n.getAttribute('formatCode'); });
        return list('cellXfs', 'xf').map(function (x) {
            var a = kid(x, 'alignment'), id = attr(x, 'numFmtId', '0');
            return {
                font: fonts[+attr(x, 'fontId', 0)] || {}, fill: fills[+attr(x, 'fillId', 0)] || null, border: borders[+attr(x, 'borderId', 0)] || {},
                format: formats[id] || BUILTIN[id] || 'General', h: attr(a, 'horizontal', ''), v: attr(a, 'vertical', 'bottom'), wrap: yes(a, 'wrapText')
            };
        });
    }

    var BUILTIN = {
        1: '0', 2: '0.00', 3: '#,##0', 4: '#,##0.00', 9: '0%', 10: '0.00%', 14: 'm/d/yyyy', 15: 'd-mmm-yy', 16: 'd-mmm', 17: 'mmm-yy',
        18: 'h:mm AM/PM', 19: 'h:mm:ss AM/PM', 20: 'h:mm', 21: 'h:mm:ss', 22: 'm/d/yyyy h:mm', 37: '#,##0;(#,##0)', 38: '#,##0;(#,##0)',
        39: '#,##0.00;(#,##0.00)', 40: '#,##0.00;(#,##0.00)', 41: '#,##0', 42: '#,##0', 43: '#,##0.00', 44: '#,##0.00', 45: 'mm:ss', 46: '[h]:mm:ss', 47: 'mm:ss', 49: '@'
    };
    var MON = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    var DAY = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    function general(n) { return Number(n.toPrecision(15)).toLocaleString('en-US', { useGrouping: false, maximumFractionDigits: 10 }); }
    function p2(n) { return ('0' + n).slice(-2); }

    function formatDate(serial, code, d1904) {
        var d = new Date(Math.round((serial + (d1904 ? 1462 : 0) - 25569) * 86400) * 1000);
        var tokens = code.match(/\[h+\]|yyyy|yy|mmmm|mmm|mm|m|dddd|ddd|dd|d|hh|h|ss|s|AM\/PM|A\/P|"[^"]*"|\\.|\[[^\]]*\]|_.|\*.|./gi) || [];
        var half = /AM\/PM|A\/P/i.test(code), dateAt = tokens.map(function (t) { return /^(\[h+\]|[ymdhs])/i.test(t) ? t.toLowerCase() : ''; }).filter(Boolean), at = -1;
        return tokens.map(function (t) {
            var k = t.toLowerCase();
            if (/^(\[h+\]|[ymdhs])/.test(k)) at++;
            var minute = (k === 'm' || k === 'mm') && (/h/.test(dateAt[at - 1] || '') || /^s/.test(dateAt[at + 1] || ''));
            var hour = half ? d.getUTCHours() % 12 || 12 : d.getUTCHours();
            if (minute) return k === 'mm' ? p2(d.getUTCMinutes()) : d.getUTCMinutes();
            switch (k) {
                case 'yyyy': return d.getUTCFullYear();
                case 'yy': return p2(d.getUTCFullYear() % 100);
                case 'mmmm': return MON[d.getUTCMonth()];
                case 'mmm': return MON[d.getUTCMonth()].slice(0, 3);
                case 'mm': return p2(d.getUTCMonth() + 1);
                case 'm': return d.getUTCMonth() + 1;
                case 'dddd': return DAY[d.getUTCDay()];
                case 'ddd': return DAY[d.getUTCDay()].slice(0, 3);
                case 'dd': return p2(d.getUTCDate());
                case 'd': return d.getUTCDate();
                case 'hh': return p2(hour);
                case 'h': return hour;
                case 'ss': return p2(d.getUTCSeconds());
                case 's': return d.getUTCSeconds();
                case 'am/pm': return d.getUTCHours() < 12 ? 'AM' : 'PM';
                case 'a/p': return d.getUTCHours() < 12 ? 'A' : 'P';
            }
            if (/^\[h+\]$/.test(k)) return Math.floor((serial * 24) + 1e-9);
            if (t[0] === '"') return t.slice(1, -1);
            if (t[0] === '\\') return t[1];
            if (t[0] === '[' || t[0] === '*') return '';
            return t[0] === '_' ? ' ' : t;
        }).join('');
    }

    function formatNumber(n, code) {
        var parts = code.match(/("[^"]*"|\\.|[^;])+|(?=;)/g) || [code];
        var part = parts[0], abs = false;
        if (n < 0 && parts.length > 1) { part = parts[1]; abs = true; } else if (n === 0 && parts.length > 2) part = parts[2];
        if (/general/i.test(part)) return general(n);
        var clean = part.replace(/\[\$([^\]-]*)[^\]]*\]/g, '"$1"').replace(/\[[^\]]*\]/g, '').replace(/_./g, ' ').replace(/\*./g, '')
            .replace(/"([^"]*)"|\\(.)/g, function (m, q, c) { return (q != null ? q : c).replace(/[#0?.,%]/g, function (x) { return '\u0001' + x.charCodeAt(0) + '\u0001'; }); });
        var plain = function (s) { return s.replace(/\u0001(\d+)\u0001/g, function (m, c) { return String.fromCharCode(+c); }); };
        var m = clean.match(/[#0?][#0?,]*(\.[#0?]*)?/);
        if (!m || !/[#0]/.test(m[0])) return plain(clean.replace(/\?/g, ''));
        var pat = m[0], pre = clean.slice(0, m.index), post = clean.slice(m.index + pat.length), v = Math.abs(n);
        if (/%/.test(pre + post)) v *= 100;
        var scale = pat.match(/,+$/); if (scale) v /= Math.pow(1000, scale[0].length);
        var dot = pat.split('.'), dec = (dot[1] || '').replace(/[^#0?]/g, '').length, min = (dot[1] || '').replace(/[^0]/g, '').length;
        var out = v.toLocaleString('en-US', {
            minimumFractionDigits: min, maximumFractionDigits: dec, useGrouping: /[#0?],[#0?]/.test(dot[0]),
            minimumIntegerDigits: Math.max(1, Math.min(21, dot[0].replace(/[^0]/g, '').length))
        });
        return (n < 0 && !abs ? '-' : '') + plain(pre) + out + plain(post);
    }

    function colIndex(ref) { var m = /^[A-Z]+/.exec(ref || ''); if (!m) return 0; return m[0].split('').reduce(function (a, c) { return a * 26 + c.charCodeAt(0) - 64; }, 0); }
    function colName(n) { var s = ''; while (n > 0) { s = String.fromCharCode(65 + (n - 1) % 26) + s; n = Math.floor((n - 1) / 26); } return s; }

    function readSheet(doc, name, shared, styles, d1904) {
        var root = doc.documentElement, fmt = kid(root, 'sheetFormatPr');
        var defH = Math.round(+attr(fmt, 'defaultRowHeight', 15) * 96 / 72), defW = Math.round(+attr(fmt, 'defaultColWidth', 8.43) * 7 + 5);
        var colW = [], colHidden = [];
        kids(kid(root, 'cols'), 'col').forEach(function (c) {
            for (var i = +c.getAttribute('min'); i <= Math.min(+c.getAttribute('max'), MAX_COLS); i++) {
                if (c.hasAttribute('width')) colW[i] = Math.round(+c.getAttribute('width') * 7 + 5);
                colHidden[i] = yes(c, 'hidden');
            }
        });
        var byRow = {}, meta = {}, lastRow = 0, lastCol = 0, leftOut = 0, r = 0;
        kids(kid(root, 'sheetData'), 'row').forEach(function (row) {
            r = +attr(row, 'r', r + 1);
            var cells = {}, c = 0, used = false;
            kids(row, 'c').forEach(function (cell) {
                c = colIndex(cell.getAttribute('r')) || c + 1;
                if (c > MAX_COLS) return;
                var st = styles[+attr(cell, 's', 0)] || { font: {}, border: {}, format: 'General', h: '', v: 'bottom' };
                var type = attr(cell, 't', 'n'), v = kid(cell, 'v'), raw = v ? v.textContent : '', text = raw, num = false;
                if (type === 's') text = shared[+raw] || '';
                else if (type === 'inlineStr') text = richText(kid(cell, 'is'));
                else if (type === 'b') text = raw === '1' ? 'TRUE' : 'FALSE';
                else if (type === 'n' && raw !== '' && isFinite(+raw)) {
                    num = true;
                    var code = st.format, bare = code.replace(/"[^"]*"|\\.|\[(?!h)[^\]]*\]|_.|\*./gi, '');
                    text = code === '@' ? raw : (/[ymdhs]/i.test(bare) && !/general/i.test(bare) ? formatDate(+raw, code, d1904) : formatNumber(+raw, code));
                }
                if (text === '' && !st.fill && !st.border.l && !st.border.r && !st.border.t && !st.border.b) return;
                cells[c] = { text: text, num: num, st: st };
                used = true; if (c > lastCol) lastCol = c;
            });
            if (r > MAX_ROWS) { if (used) leftOut++; return; }
            byRow[r] = cells;
            meta[r] = { h: row.hasAttribute('ht') ? Math.round(+row.getAttribute('ht') * 96 / 72) : 0, hidden: yes(row, 'hidden'), custom: yes(row, 'customHeight') };
            if (used && r > lastRow) lastRow = r;
        });
        var merges = all(kid(root, 'mergeCells'), 'mergeCell').map(function (m) {
            var p = String(m.getAttribute('ref')).split(':'); if (p.length < 2) return null;
            return { c1: colIndex(p[0]), r1: +p[0].replace(/\D/g, ''), c2: Math.min(colIndex(p[1]), MAX_COLS), r2: Math.min(+p[1].replace(/\D/g, ''), MAX_ROWS) };
        }).filter(Boolean);
        merges.forEach(function (m) { if (byRow[m.r1] && byRow[m.r1][m.c1]) { lastRow = Math.max(lastRow, m.r2); lastCol = Math.max(lastCol, m.c2); } });
        if (!lastRow) lastRow = 1;
        if (!lastCol) lastCol = 1;

        var s = { name: name, leftOut: leftOut, cols: [], rows: [], x: [NUM_W], y: [HEAD_H], merges: [], covered: {} };
        var colAt = {}, rowAt = {}, i;
        for (i = 1; i <= lastCol; i++) {
            if (colHidden[i]) continue;
            colAt[i] = s.cols.length; s.cols.push({ n: i, w: colW[i] || defW });
            s.x.push(s.x[s.x.length - 1] + s.cols[s.cols.length - 1].w);
        }
        var measure = document.createElement('canvas').getContext('2d');
        for (i = 1; i <= lastRow; i++) {
            var info = meta[i] || {};
            if (info.hidden) continue;
            var cellsAt = byRow[i] || {}, h = info.h || defH;
            if (!info.custom) Object.keys(cellsAt).forEach(function (k) {
                var cell = cellsAt[k];
                if (!cell.text || (!cell.st.wrap && cell.text.indexOf('\n') < 0) || colAt[k] == null) return;
                if (merges.some(function (m) { return m.r1 === i && m.c1 === +k; })) return;
                measure.font = fontOf(cell.st.font);
                h = Math.max(h, lines(measure, cell.text, s.cols[colAt[k]].w - 8, cell.st.wrap).length * lineH(cell.st.font) + 4);
            });
            rowAt[i] = s.rows.length; s.rows.push({ n: i, cells: cellsAt, h: h });
            s.y.push(s.y[s.y.length - 1] + h);
        }
        merges.forEach(function (m) {
            var cs = [], rs = [], j;
            for (j = m.c1; j <= m.c2; j++) if (colAt[j] != null) cs.push(colAt[j]);
            for (j = m.r1; j <= m.r2; j++) if (rowAt[j] != null) rs.push(rowAt[j]);
            if (!cs.length || !rs.length) return;
            var out = { i0: rs[0], i1: rs[rs.length - 1], j0: cs[0], j1: cs[cs.length - 1], cell: (byRow[m.r1] || {})[m.c1] };
            s.merges.push(out);
            rs.forEach(function (a) { cs.forEach(function (b) { s.covered[a + ':' + b] = out; }); });
        });
        s.width = s.x[s.x.length - 1];
        s.height = s.y[s.y.length - 1];
        return s;
    }

    /** ArrayBuffer -> Promise of the visible sheets. */
    function readXlsx(bytes) {
        return lib('JSZip', 'jszip-3.10.1.min.js').then(function (JSZip) { return JSZip.loadAsync(bytes); }).then(function (zip) {
            return Promise.all(['xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/sharedStrings.xml', 'xl/styles.xml', 'xl/theme/theme1.xml'].map(function (p) { return xml(zip, p); })).then(function (d) {
                if (!d[0] || !d[1]) throw new Error('This is not a readable Excel file.');
                var rels = {};
                all(d[1], 'Relationship').forEach(function (r) { var t = r.getAttribute('Target'); rels[r.getAttribute('Id')] = t.charAt(0) === '/' ? t.slice(1) : 'xl/' + t; });
                var shared = all(d[2], 'si').map(richText), styles = readStyles(d[3], d[4]);
                var d1904 = yes(all(d[0], 'workbookPr')[0], 'date1904');
                var chain = Promise.resolve(), sheets = [];
                all(d[0], 'sheet').forEach(function (sh) {
                    if (attr(sh, 'state', 'visible') !== 'visible') return;
                    var rid = sh.getAttribute('r:id') || sh.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
                    if (!rels[rid] || rels[rid].indexOf('worksheets/') < 0) return;
                    chain = chain.then(function () { return xml(zip, rels[rid]); }).then(function (doc) { if (doc) sheets.push(readSheet(doc, sh.getAttribute('name'), shared, styles, d1904)); });
                });
                return chain.then(function () { if (!sheets.length) throw new Error('This workbook has no visible sheet.'); return sheets; });
            });
        });
    }

    /* ---------- one canvas painter for card, popup, form tile and PDF ---------- */
    function fontOf(f) { return (f.i ? 'italic ' : '') + (f.b ? 'bold ' : '') + ((f.size || 11) * 96 / 72) + 'px ' + FONT; }
    function lineH(f) { return Math.round((f.size || 11) * 96 / 72 * 1.22); }
    function lines(ctx, text, width, wrap) {
        var out = [];
        String(text).split(/\r?\n/).forEach(function (line) {
            if (!wrap) { out.push(line); return; }
            var cur = '';
            line.split(' ').forEach(function (word) {
                var next = cur ? cur + ' ' + word : word;
                if (ctx.measureText(next).width <= width) { cur = next; return; }
                if (cur) out.push(cur);
                while (word.length > 1 && ctx.measureText(word).width > width) { // a word wider than the cell breaks
                    var n = word.length - 1;
                    while (n > 1 && ctx.measureText(word.slice(0, n)).width > width) n--;
                    out.push(word.slice(0, n)); word = word.slice(n);
                }
                cur = word;
            });
            out.push(cur);
        });
        return out;
    }

    /** Draws the column letters and rows i0..i1-1 of sheet s. off = sheet pixels skipped above row i0 (0 = rows at their own place). */
    function paint(ctx, s, i0, i1, off) {
        var nc = s.cols.length, i, j;
        var top = function (r) { return s.y[r] - off; };
        ctx.textBaseline = 'alphabetic';
        ctx.fillStyle = '#fff'; ctx.fillRect(0, top(i0), s.width, top(i1) - top(i0));
        var jobs = [];
        for (i = i0; i < i1; i++) for (j = 0; j < nc; j++) {
            if (s.covered[i + ':' + j]) continue;
            jobs.push({ cell: s.rows[i].cells[s.cols[j].n], x: s.x[j], y: top(i), w: s.cols[j].w, h: s.rows[i].h, i: i, j: j });
        }
        s.merges.forEach(function (m) { if (m.i1 >= i0 && m.i0 < i1) jobs.push({ cell: m.cell, x: s.x[m.j0], y: top(m.i0), w: s.x[m.j1 + 1] - s.x[m.j0], h: s.y[m.i1 + 1] - s.y[m.i0], merged: true }); });
        jobs.forEach(function (b) {
            var st = b.cell && b.cell.st;
            ctx.fillStyle = (st && st.fill) || '#fff'; ctx.fillRect(b.x, b.y, b.w, b.h);
            ctx.strokeStyle = '#d0d7de'; ctx.lineWidth = 1; ctx.strokeRect(b.x + 0.5, b.y + 0.5, b.w, b.h);
        });
        jobs.forEach(function (b) {
            if (!b.cell) return;
            var st = b.cell.st, e = st.border;
            var side = function (spec, x1, y1, x2, y2) { if (!spec) return; ctx.strokeStyle = spec.color; ctx.lineWidth = spec.width; ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke(); };
            side(e.t, b.x, b.y + 0.5, b.x + b.w, b.y + 0.5); side(e.b, b.x, b.y + b.h + 0.5, b.x + b.w, b.y + b.h + 0.5);
            side(e.l, b.x + 0.5, b.y, b.x + 0.5, b.y + b.h); side(e.r, b.x + b.w + 0.5, b.y, b.x + b.w + 0.5, b.y + b.h);
        });
        jobs.forEach(function (b) {
            var c = b.cell;
            if (!c || c.text === '') return;
            var st = c.st, f = st.font, align = st.h === 'centerContinuous' ? 'center' : st.h;
            if (align !== 'left' && align !== 'center' && align !== 'right') align = c.num ? 'right' : 'left';
            ctx.font = fontOf(f); ctx.fillStyle = f.color || '#000';
            var clipW = b.w;
            if (!b.merged && !st.wrap && !c.num && align === 'left') { // like Excel, long text runs over empty neighbours
                var need = ctx.measureText(c.text).width + 8;
                for (var n = b.j + 1; need > clipW && n < nc; n++) {
                    var next = s.rows[b.i].cells[s.cols[n].n];
                    if (s.covered[b.i + ':' + n] || (next && next.text !== '')) break;
                    clipW += s.cols[n].w;
                }
            }
            var text = lines(ctx, c.text, b.w - 8, st.wrap), lh = lineH(f), block = text.length * lh;
            var first = st.v === 'top' ? b.y + 2 : st.v === 'center' ? b.y + Math.max(2, (b.h - block) / 2) : b.y + Math.max(2, b.h - block - 2);
            ctx.save(); ctx.beginPath(); ctx.rect(b.x, b.y, clipW, b.h + 1); ctx.clip();
            ctx.textAlign = align;
            var tx = align === 'left' ? b.x + 4 : align === 'right' ? b.x + b.w - 4 : b.x + b.w / 2;
            text.forEach(function (line, k) {
                var ly = first + k * lh + lh * 0.78;
                if (c.num) ctx.fillText(line, tx, ly, Math.max(8, b.w - 6)); else ctx.fillText(line, tx, ly); // a number is squeezed, never cut
                if (f.u) { var w = ctx.measureText(line).width; ctx.fillRect(align === 'left' ? tx : align === 'right' ? tx - w : tx - w / 2, ly + 2, w, 1); }
            });
            ctx.restore();
        });
        // column letters and row numbers
        ctx.font = '12px ' + FONT; ctx.textAlign = 'center'; ctx.lineWidth = 1; ctx.strokeStyle = '#d0d7de';
        var head = function (x, y, w, h, t) { ctx.fillStyle = '#f1f3f4'; ctx.fillRect(x, y, w, h); ctx.strokeRect(x + 0.5, y + 0.5, w, h); ctx.fillStyle = '#444'; ctx.fillText(t, x + w / 2, y + h / 2 + 4); };
        var hy = off === 0 ? 0 : top(i0) - HEAD_H;
        head(0, hy, NUM_W, HEAD_H, '');
        for (j = 0; j < nc; j++) head(s.x[j], hy, s.cols[j].w, HEAD_H, colName(s.cols[j].n));
        for (i = i0; i < i1; i++) head(0, top(i), NUM_W, s.rows[i].h, String(s.rows[i].n));
    }

    /** First row whose bottom is below sheet position y. */
    function rowAtY(s, y) { var lo = 0, hi = s.rows.length; while (lo < hi) { var m = (lo + hi) >> 1; if (s.y[m + 1] < y) lo = m + 1; else hi = m; } return lo; }

    /** New canvas holding rows i0..i1-1 (with the column letters), width cssW, pixel ratio q. */
    function sheetCanvas(s, i0, i1, cssW, q, cssH) {
        var k = cssW / s.width, off = i0 === 0 ? 0 : s.y[i0] - HEAD_H;
        var c = document.createElement('canvas');
        c.width = Math.round(cssW * q); c.height = Math.round((cssH || (s.y[i1] - s.y[i0] + HEAD_H + 1) * k) * q);
        var ctx = c.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
        ctx.scale(k * q, k * q);
        paint(ctx, s, i0, i1, off);
        return c;
    }

    /** Page-sized row ranges of every sheet; portrait, or landscape for a wide sheet. */
    function pdfPages(sheets) {
        var out = [];
        sheets.forEach(function (s) {
            var land = s.width > 900, W = land ? 841.89 : 595.28, H = land ? 595.28 : 841.89;
            var k = Math.min(0.75, (W - 56) / s.width), room = (H - 70) / k - HEAD_H, i = 0;
            while (i < s.rows.length) {
                var j = i + 1;
                while (j < s.rows.length && s.y[j + 1] - s.y[i] <= room) j++;
                out.push({ s: s, i0: i, i1: j, W: W, H: H, k: k });
                i = j;
            }
        });
        return out;
    }

    /** Appends the sheets of an .xlsx to a pdf-lib document, at most PDF_MAX_PAGES pages. Resolves to the first page. */
    function appendXlsx(pdf, bytes) {
        return readXlsx(bytes).then(function (sheets) {
            var pages = pdfPages(sheets), shown = pages.slice(0, PDF_MAX_PAGES), first = null, p = Promise.resolve();
            var left = sheets.reduce(function (a, s) { return a + s.leftOut; }, 0) + pages.slice(PDF_MAX_PAGES).reduce(function (a, g) { return a + g.i1 - g.i0; }, 0);
            shown.forEach(function (g) {
                p = p.then(function () {
                    var w = g.s.width * g.k, c = sheetCanvas(g.s, g.i0, g.i1, w, Math.min(2.6, 2600 / w));
                    var h = w * c.height / c.width, url = c.toDataURL('image/jpeg', 0.9);
                    c.width = c.height = 0;
                    return pdf.embedJpg(url).then(function (img) {
                        var page = pdf.addPage([g.W, g.H]);
                        var fit = Math.min(1, (g.H - 70) / h); // one very tall row
                        page.drawImage(img, { x: (g.W - w * fit) / 2, y: g.H - 28 - h * fit, width: w * fit, height: h * fit });
                        first = first || page;
                    });
                });
            });
            return p.then(function () {
                if (!left) return first;
                return pdf.embedFont(window.PDFLib.StandardFonts.Helvetica).then(function (font) {
                    var last = pdf.getPage(pdf.getPageCount() - 1);
                    last.drawText(plural(left, 'more row') + ' not shown. Download the file to see all.', { x: 28, y: 22, size: 10, font: font });
                    return first;
                });
            });
        });
    }

    /** Thumbnails of an .xlsx inside the approval form card (same classes as the PDF thumbnails). */
    function xlsxThumbs(row, bytes, max, width) {
        return readXlsx(bytes).then(function (sheets) {
            var pages = pdfPages(sheets);
            pages.slice(0, max).forEach(function (g) {
                var c = sheetCanvas(g.s, g.i0, g.i1, width, 2);
                c.className = 'ceaf-thumb'; row.appendChild(c);
            });
            return pages.length - Math.min(max, pages.length);
        });
    }

    /* ---------- a file, from the server or picked in this form ---------- */
    function source(o) {
        var cache = null;
        o.kind = kindOf(o.name);
        o.bytes = function () {
            if (!cache) cache = (o.file ? o.file.arrayBuffer() : fetch(o.url, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.arrayBuffer(); }))
                .catch(function (e) { cache = null; throw e; });
            return cache.then(function (b) { return b.slice(0); }); // pdf.js takes the buffer away
        };
        o.sheets = function () { return o.parsed || (o.parsed = o.bytes().then(readXlsx).catch(function (e) { o.parsed = null; throw e; })); };
        o.doc = function () { return o.pdf || (o.pdf = pdfjs().then(function (p) { return o.bytes().then(function (b) { return p.getDocument({ data: b }).promise; }); }).catch(function (e) { o.pdf = null; throw e; })); };
        o.imageUrl = function () { return o.file ? (o.blob || (o.blob = URL.createObjectURL(o.file))) : o.url; };
        return o;
    }
    function pdfCanvas(doc, n, width, q) {
        return doc.getPage(n).then(function (page) {
            var vp = page.getViewport({ scale: width * q / page.getViewport({ scale: 1 }).width }), c = document.createElement('canvas');
            c.width = Math.round(vp.width); c.height = Math.round(vp.height); c.style.width = width + 'px';
            return page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise.then(function () { return c; });
        });
    }

    /* ---------- cards ---------- */
    function preview(card) {
        var f = card.apf, shot = card.querySelector('.apf-shot'), meta = card.querySelector('[data-apf-meta]');
        var note = function (t) { shot.textContent = ''; shot.appendChild(el('span', 'apf-none', t)); };
        var say = function (extra) { meta.textContent = mb(f.size) + ', ' + extra; };
        if (!f.kind) {
            note('No preview. Download to open.');
            card.querySelectorAll('[data-apf-open]').forEach(function (b) { if (b !== shot) b.hidden = true; });
            shot.disabled = true;
            return Promise.resolve();
        }
        var fail = function (e) { console.error(e); note('Preview not available'); };
        if (f.kind === 'img') {
            var img = el('img'); img.alt = ''; img.onerror = function () { note('Preview not available'); };
            img.src = f.imageUrl(); shot.textContent = ''; shot.appendChild(img);
            return Promise.resolve();
        }
        if (f.kind === 'xlsx') return f.sheets().then(function (sheets) {
            var s = sheets[0], w = Math.min(shot.clientWidth || 260, s.width), h = shot.clientHeight || 190;
            var k = w / s.width, last = Math.min(s.rows.length, rowAtY(s, h / k) + 1);
            var c = sheetCanvas(s, 0, last, w, 2, h); c.style.width = '100%'; // follows the box when the window changes size
            shot.textContent = ''; shot.appendChild(c); say(plural(sheets.length, 'sheet'));
        }).catch(fail);
        return f.doc().then(function (doc) {
            return pdfCanvas(doc, 1, Math.round((shot.clientWidth || 260) * 0.72), 2).then(function (c) {
                shot.textContent = ''; shot.appendChild(c); say(plural(doc.numPages, 'page'));
            });
        }).catch(fail);
    }
    function initCard(card, file) {
        card.apf = source({ name: card.getAttribute('data-name'), size: +card.getAttribute('data-size'), url: card.getAttribute('data-url'), file: file || null });
        card.querySelectorAll('[data-apf-open]').forEach(function (b) { b.addEventListener('click', function () { if (card.apf.kind) view(card.apf); }); });
        return preview(card);
    }

    /* ---------- popup viewer ---------- */
    function view(f) {
        var dlg = el('dialog', 'apf-view'), bar = el('div', 'apf-bar'), tools = el('div', 'apf-tools'), tabs = el('div', 'apf-tabs'), stage = el('div', 'apf-stage');
        dlg.setAttribute('aria-label', f.name);
        stage.tabIndex = 0; stage.setAttribute('aria-label', 'Preview. Arrow keys move, plus and minus zoom, 0 fits.');
        var z = 1, x = 16, y = 16, hand = true, natural = { w: 1, h: 1 }, draw = function () {}, queued = false, pts = {}, gap = 0;
        var btn = function (text, fn) { var b = el('button', 'apf-tb', text); b.type = 'button'; b.addEventListener('click', fn); tools.appendChild(b); return b; };
        var pct = el('span', 'apf-pct', '100%');
        var update = function () { if (queued) return; queued = true; requestAnimationFrame(function () { queued = false; pct.textContent = Math.round(z * 100) + '%'; draw(); }); };
        var zoom = function (by, cx, cy) {
            var next = Math.min(4, Math.max(0.15, z * by));
            if (cx == null) { cx = stage.clientWidth / 2; cy = stage.clientHeight / 2; }
            x = cx - (cx - x) * next / z; y = cy - (cy - y) * next / z; z = next; update();
        };
        var fit = function () {
            var w = stage.clientWidth - 32, h = stage.clientHeight - 32;
            z = f.kind === 'img' ? Math.min(1, w / natural.w, h / natural.h) : Math.min(1.5, w / natural.w);
            x = Math.max(16, (stage.clientWidth - natural.w * z) / 2); y = 16; update();
        };
        btn('Zoom out', function () { zoom(1 / 1.2); }); tools.appendChild(pct); btn('Zoom in', function () { zoom(1.2); }); btn('Fit', fit);
        var handBtn = btn('Hand tool: On', function () { hand = !hand; handBtn.textContent = 'Hand tool: ' + (hand ? 'On' : 'Off'); handBtn.setAttribute('aria-pressed', hand); stage.classList.toggle('apf-nohand', !hand); });
        handBtn.setAttribute('aria-pressed', 'true');
        var down = el('a', 'apf-tb', 'Download'); down.href = f.file ? f.imageUrl() : f.url + '&download=1'; if (f.file) down.download = f.name; tools.appendChild(down);
        btn('Close', function () { dlg.close(); });
        bar.appendChild(el('b', 'apf-title', f.name)); bar.appendChild(tools);
        tabs.appendChild(el('span', 'apf-hint', window.matchMedia('(pointer: coarse)').matches ? 'Pinch to zoom, drag to move.' : 'Scroll wheel = zoom. Drag with the hand = move. Esc = close.'));
        dlg.appendChild(bar); dlg.appendChild(stage); dlg.appendChild(tabs);
        document.body.appendChild(dlg);

        stage.addEventListener('wheel', function (e) { e.preventDefault(); var r = stage.getBoundingClientRect(); zoom(e.deltaY < 0 ? 1.1 : 1 / 1.1, e.clientX - r.left, e.clientY - r.top); }, { passive: false });
        stage.addEventListener('pointerdown', function (e) { pts[e.pointerId] = { x: e.clientX, y: e.clientY }; stage.setPointerCapture(e.pointerId); gap = 0; });
        stage.addEventListener('pointermove', function (e) {
            var p = pts[e.pointerId]; if (!p) return;
            var dx = e.clientX - p.x, dy = e.clientY - p.y; p.x = e.clientX; p.y = e.clientY;
            var ids = Object.keys(pts);
            if (ids.length > 1) { // pinch
                var a = pts[ids[0]], b = pts[ids[1]], d = Math.hypot(a.x - b.x, a.y - b.y), r = stage.getBoundingClientRect();
                if (gap) zoom(d / gap, (a.x + b.x) / 2 - r.left, (a.y + b.y) / 2 - r.top);
                gap = d;
            } else if (hand || e.pointerType === 'touch') { x += dx; y += dy; update(); }
        });
        ['pointerup', 'pointercancel'].forEach(function (t) { stage.addEventListener(t, function (e) { delete pts[e.pointerId]; gap = 0; }); });
        stage.addEventListener('keydown', function (e) {
            var step = { ArrowLeft: [60, 0], ArrowRight: [-60, 0], ArrowUp: [0, 60], ArrowDown: [0, -60] }[e.key];
            if (step) { x += step[0]; y += step[1]; update(); } else if (e.key === '+' || e.key === '=') zoom(1.2); else if (e.key === '-') zoom(1 / 1.2); else if (e.key === '0') fit(); else return;
            e.preventDefault();
        });
        var onResize = function () { fit(); };
        window.addEventListener('resize', onResize);
        dlg.addEventListener('close', function () { window.removeEventListener('resize', onResize); dlg.remove(); });
        dlg.showModal();

        var status = el('p', 'apf-status', 'Loading...'); stage.appendChild(status);
        var fail = function (e) { console.error(e); status.textContent = (e && /too large|not a readable|no visible/.test(e.message) ? e.message : 'Preview not available.') + ' Use Download.'; stage.appendChild(status); };
        var box = el('div', 'apf-content');
        var place = function () { box.style.transform = 'translate(' + x + 'px,' + y + 'px) scale(' + z + ')'; };
        if (f.kind === 'xlsx') f.sheets().then(function (sheets) {
            var canvas = el('canvas', 'apf-canvas'), ctx = canvas.getContext('2d'), s = sheets[0];
            status.remove(); stage.appendChild(canvas);
            draw = function () {
                var q = window.devicePixelRatio || 1, W = stage.clientWidth, H = stage.clientHeight;
                if (canvas.width !== Math.round(W * q) || canvas.height !== Math.round(H * q)) { canvas.width = Math.round(W * q); canvas.height = Math.round(H * q); }
                ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, canvas.width, canvas.height);
                ctx.setTransform(z * q, 0, 0, z * q, x * q, y * q);
                var i0 = Math.min(s.rows.length - 1, rowAtY(s, -y / z)), i1 = Math.min(s.rows.length, rowAtY(s, (H - y) / z) + 1);
                paint(ctx, s, Math.max(0, i0), Math.max(i1, i0 + 1), 0);
                if (s.leftOut) { ctx.fillStyle = '#1b2130'; ctx.textAlign = 'left'; ctx.font = '13px ' + FONT; ctx.fillText(plural(s.leftOut, 'more row') + ' not shown. Download the file to see all.', 4, s.height + 20); }
            };
            var choose = function (i) {
                s = sheets[i]; natural = { w: s.width, h: s.height };
                tabs.querySelectorAll('button').forEach(function (b, n) { b.setAttribute('aria-pressed', n === i); });
                fit();
            };
            var hint = tabs.lastChild;
            sheets.forEach(function (sh, i) { var b = el('button', 'apf-tab', sh.name); b.type = 'button'; b.addEventListener('click', function () { choose(i); }); tabs.insertBefore(b, hint); });
            choose(0);
        }).catch(fail);
        else if (f.kind === 'img') {
            var img = el('img'); img.alt = f.name; img.draggable = false;
            img.onload = function () { status.remove(); natural = { w: img.naturalWidth, h: img.naturalHeight }; img.style.width = natural.w + 'px'; fit(); };
            img.onerror = fail;
            box.appendChild(img); stage.appendChild(box); draw = place; img.src = f.imageUrl();
        } else f.doc().then(function (doc) {
            var n = Math.min(doc.numPages, PDF_MAX_PAGES), p = Promise.resolve(), W = 800;
            natural = { w: W, h: 1 }; stage.appendChild(box); draw = place;
            var one = function (i) {
                return p.then(function () { return dlg.isConnected ? pdfCanvas(doc, i, W, 2) : null; }).then(function (c) {
                    if (!c) return;
                    box.appendChild(c);
                    if (i === 1) { status.remove(); fit(); }
                });
            };
            for (var i = 1; i <= n; i++) p = one(i);
            return p.then(function () { if (doc.numPages > n) box.appendChild(el('p', 'apf-status', plural(doc.numPages - n, 'more page') + ' not shown. Download the file to see all.')); });
        }).catch(fail);
    }

    /* ---------- file field: add up to data-max files, remove any ---------- */
    function initField(box) {
        var input = box.querySelector('input[type=file]'), grid = box.querySelector('[data-apf-grid]'), add = box.querySelector('[data-apf-add]'), err = box.querySelector('[data-apf-err]');
        var max = +box.getAttribute('data-max') || 1, need = box.getAttribute('data-required'), form = box.closest('form'), picks = [];
        box.classList.add('apf-js'); input.required = false; add.hidden = false;
        var kept = function () { return Array.prototype.filter.call(grid.querySelectorAll('[data-apf-card]:not([data-new])'), function (c) { return !c.hidden; }); };
        var say = function (t) { err.textContent = t; err.hidden = !t; };
        var sync = function () {
            var dt = new DataTransfer(); picks.forEach(function (p) { dt.items.add(p.file); }); input.files = dt.files;
            add.hidden = max > 1 && kept().length + picks.length >= max;
            add.textContent = max === 1 && (kept().length || picks.length) ? 'Replace file' : 'Add file';
        };
        var drop = function (card) {
            if (card.hasAttribute('data-new')) { picks = picks.filter(function (p) { return p.card !== card; }); card.remove(); }
            else {
                var h = el('input'); h.type = 'hidden'; h.name = 'remove[]'; h.value = card.getAttribute('data-id'); box.appendChild(h);
                card.hidden = true;
            }
            say(''); sync();
        };
        var cardFor = function (file) {
            var card = el('div', 'apf-card'); card.setAttribute('data-apf-card', ''); card.setAttribute('data-new', '');
            card.setAttribute('data-name', file.name); card.setAttribute('data-size', file.size);
            var shot = el('button', 'apf-shot'); shot.type = 'button'; shot.setAttribute('data-apf-open', ''); shot.setAttribute('aria-label', 'Open ' + file.name + ' preview'); shot.appendChild(el('span', 'apf-none', 'Preview'));
            var meta = el('div', 'apf-meta', mb(file.size)); meta.setAttribute('data-apf-meta', '');
            var btns = el('div', 'apf-btns'), v = el('button', 'btn btn-light', 'View'), r = el('button', 'btn btn-light', 'Remove');
            v.type = r.type = 'button'; v.setAttribute('data-apf-open', ''); r.setAttribute('data-apf-remove', '');
            r.addEventListener('click', function () { drop(card); });
            btns.appendChild(v); btns.appendChild(r);
            card.appendChild(shot); card.appendChild(el('div', 'apf-name', file.name)); card.appendChild(meta); card.appendChild(btns);
            return card;
        };
        grid.querySelectorAll('[data-apf-remove]').forEach(function (b) { b.addEventListener('click', function () { drop(b.closest('[data-apf-card]')); }); });
        add.addEventListener('click', function () { input.click(); });
        input.addEventListener('change', function () {
            var chosen = Array.prototype.slice.call(input.files), problem = '';
            chosen.forEach(function (file) {
                if (max === 1) { picks.slice().forEach(function (p) { drop(p.card); }); }
                if (!/\.(pdf|jpe?g|png|docx?|xlsx?|pptx)$/i.test(file.name)) { problem = file.name + ': this file type is not allowed.'; return; }
                if (file.size > MAX_FILE) { problem = file.name + ' is larger than 10 MB.'; return; }
                if (picks.some(function (p) { return p.file.name === file.name && p.file.size === file.size && p.file.lastModified === file.lastModified; })) return;
                if (max > 1 && kept().length + picks.length >= max) { problem = 'Attach at most ' + max + ' files.'; return; }
                var total = picks.reduce(function (a, p) { return a + p.file.size; }, 0) + kept().reduce(function (a, c) { return a + +c.getAttribute('data-size'); }, 0);
                if (max > 1 && total + file.size > MAX_TOTAL) { problem = 'The files are larger than 25 MB in total.'; return; }
                var card = cardFor(file);
                picks.push({ file: file, card: card }); grid.appendChild(card); initCard(card, file);
            });
            sync(); say(problem);
        });
        if (form) form.addEventListener('submit', function (e) {
            if (need && !picks.length && !kept().length) { // runs before the page's "disable on submit" code
                e.preventDefault(); e.stopImmediatePropagation(); say('Attach the supporting file.'); add.focus();
            }
        }, true);
        sync();
    }

    window.ApprFiles = { appendXlsx: appendXlsx, xlsxThumbs: xlsxThumbs, readXlsx: readXlsx };
    var start = function () {
        document.querySelectorAll('[data-apf-field]').forEach(initField);
        var chain = Promise.resolve(); // one preview at a time keeps memory low
        document.querySelectorAll('[data-apf-card]:not([data-new])').forEach(function (c) { chain = chain.then(function () { return initCard(c); }); });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
