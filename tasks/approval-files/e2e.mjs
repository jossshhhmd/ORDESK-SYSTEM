// V2.1104 LOG + LGT multi attachments, Excel preview/PDF, Inventory Manager Team Requests.
// Own scratch DB + php server; uploaded test files and the DB are removed at the end.
//   node tasks/approval-files/e2e.mjs [shotsDir]
import { chromium, SESSIONS, BASE, PORT, dropDb, sleep } from 'file:///C:/Users/John%20Joshua/Desktop/ORDESK-Vault/tools/tutorial-recorder/lib.mjs';
import { createRequire } from 'module';
import { execSync, spawn } from 'child_process';
import fs from 'fs';
const require = createRequire(import.meta.url);
const root = 'C:/xampp/htdocs/monitoring_system/';
const JSZip = require(root + 'assets/vendor/report/jszip-3.10.1.min.js');
const PDFLib = require(root + 'assets/vendor/report/pdf-lib-1.17.1.min.js');
const MY = 'C:/xampp/mysql/bin/', TMP = fs.realpathSync.native(process.env.TEMP).replace(/\\/g, '/'), SHOTS = process.argv[2] || '';

/* ---------- sessions + scratch DB ---------- */
Object.keys(SESSIONS).forEach(k => delete SESSIONS[k]);
const U = {
  mp: [9601, 'MANPOWER PLANNING', 'MANAGER'], psw: [9602, 'PRODUCTION SW', 'STAFF'], imm: [9603, 'INVENTORY MANAGEMENT', 'MANAGER'],
  imtc: [9604, 'INVENTORY MANAGEMENT', 'TC'], ims: [9605, 'INVENTORY MANAGEMENT', 'STAFF'], log: [9606, 'EXECUTIVE', 'MANAGER'],
  ceo: [9607, 'EXECUTIVE', 'CEO'], adm: [9608, 'ADMIN', 'ADMIN'],
};
for (const [k, [id, dep, role]] of Object.entries(U)) SESSIONS[k] = { user_id: id, email: k === 'log' ? 'log@2log.ordesk' : k + '@ui.test', full_name: 'User ' + k, role, department: dep, branch: '' };
SESSIONS.acting = { ...SESSIONS.imm, ordesk_admin_mode: 'ACCESS', ordesk_admin_actor: { user_id: 9608, id: 9608, email: 'adm@ui.test', full_name: 'User adm', role: 'ADMIN', department: 'ADMIN' } };
const db = 'ordesk_chk_apf_' + Math.random().toString(36).slice(2, 8);
const run = c => execSync(c, { stdio: 'pipe', shell: true });
run(`"${MY}mysql.exe" -uroot -e "CREATE DATABASE ${db} CHARACTER SET utf8mb4"`);
run(`"${MY}mysqldump.exe" -uroot --no-data --skip-comments monitoring_system | "${MY}mysql.exe" -uroot ${db}`);
const users = Object.entries(U).map(([k, [id, dep, role]]) => `(${id},'User ${k}','${SESSIONS[k].email}','','${role}','${dep}','ACTIVE')`).join(',');
fs.writeFileSync(TMP + '/apf_seed.sql', `INSERT INTO users (id,full_name,email,password_hash,role,department,status) VALUES ${users}; INSERT IGNORE INTO log_approval_seq (id,last_no) VALUES (1,0); INSERT IGNORE INTO ceo_approval_seq (id,last_no) VALUES (1,0);`);
run(`"${MY}mysql.exe" -uroot ${db} < "${TMP}/apf_seed.sql"`);
const q = s => execSync(`"${MY}mysql.exe" -uroot -N -B ${db} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();

/* ---------- fixtures ---------- */
const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
async function xlsx() {
  const z = new JSZip();
  const col = i => String.fromCharCode(65 + i);
  const cell = (r, i, v, s = 0) => typeof v === 'number' ? `<c r="${col(i)}${r}" s="${s}"><v>${v}</v></c>` : `<c r="${col(i)}${r}" s="${s}" t="inlineStr"><is><t>${esc(v)}</t></is></c>`;
  const row = (r, cells) => `<row r="${r}">${cells.map(([v, s], i) => cell(r, i, v, s)).join('')}</row>`;
  const rows1 = [row(1, [['SUPPLIER PAYMENT LIST', 1], ['', 1], ['', 1], ['', 1], ['', 1]]), row(2, ['Supplier', 'Bank', 'Account no.', 'Amount', 'Date'].map(v => [v, 2]))];
  for (let i = 1; i <= 12; i++) rows1.push(row(i + 2, [[i === 1 ? 'Peña Trading ₱' : 'Sample Supplier ' + i, 3], ['Sample Bank', 3], [i === 2 ? 123456789012 : '000-123-' + String(i).padStart(4, '0'), 3], [1250 * i, 4], [46020 + i, 5]]));
  rows1.push(row(15, [['TOTAL', 6], ['', 6], [7, 7], [97500, 6], ['', 6]]));
  const sheet = (rows, extra = '') => `<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="1" width="30" customWidth="1"/><col min="2" max="5" width="16" customWidth="1"/></cols><sheetData>${rows}</sheetData>${extra}</worksheet>`;
  const rows2 = []; for (let i = 1; i <= 1101; i++) rows2.push(row(i, [['Line item ' + i, 0]]));
  z.file('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>');
  z.file('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
  z.file('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Payments" sheetId="1" r:id="rId1"/><sheet name="Long list" sheetId="2" r:id="rId2"/></sheets></workbook>');
  z.file('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="x" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="x" Target="worksheets/sheet2.xml"/></Relationships>');
  z.file('xl/styles.xml', `<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts><numFmt numFmtId="164" formatCode="00000000"/></numFmts>
<fonts><font><sz val="11"/></font><font><b/><sz val="13"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/></font></fonts>
<fills><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F6F43"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE2F0D9"/></patternFill></fill></fills>
<borders><border/><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border></borders>
<cellXfs><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf numFmtId="0" fontId="1" fillId="1" borderId="1"><alignment horizontal="center"/></xf><xf numFmtId="0" fontId="2" fillId="2" borderId="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="1"/><xf numFmtId="15" fontId="0" fillId="0" borderId="1"/><xf numFmtId="4" fontId="1" fillId="3" borderId="1"/><xf numFmtId="164" fontId="0" fillId="3" borderId="1"/></cellXfs></styleSheet>`);
  z.file('xl/worksheets/sheet1.xml', sheet(rows1.join(''), '<mergeCells count="1"><mergeCell ref="A1:E1"/></mergeCells>'));
  z.file('xl/worksheets/sheet2.xml', sheet(rows2.join('')));
  return z.generateAsync({ type: 'nodebuffer' });
}
const pdfDoc = await PDFLib.PDFDocument.create();
const bold = await pdfDoc.embedFont(PDFLib.StandardFonts.HelveticaBold);
for (let i = 1; i <= 2; i++) pdfDoc.addPage([595, 842]).drawText('QUOTATION page ' + i, { x: 60, y: 760, size: 28, font: bold });
// The shared ui-render prepend starts with a BOM, which would corrupt file downloads: serve with a clean copy.
const UIR = 'C:/Users/John Joshua/Desktop/ORDESK-Vault/tools/ui-render/';
fs.writeFileSync(TMP + '/apf_prepend.php', fs.readFileSync(UIR + 'prepend.php', 'utf8').replace(/^\uFEFF/, ''));
const srv = spawn('C:/xampp/php/php.exe', ['-d', `auto_prepend_file=${TMP}/apf_prepend.php`, '-d', 'upload_max_filesize=40M', '-d', 'post_max_size=40M', '-S', `127.0.0.1:${PORT}`, '-t', root, UIR + 'router.php'], {
  env: { ...process.env, ORDESK_DB_NAME: db, UIR_SESSIONS: JSON.stringify(SESSIONS), UIR_SESSION: JSON.stringify(SESSIONS.mp) }, stdio: 'ignore', windowsHide: true,
});
await sleep(2500);
const res = []; const t = (n, ok, d = '') => { res.push(!!ok); console.log((ok ? 'PASS  ' : 'FAIL  ') + n + (ok ? '' : '  [' + d + ']')); };
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const stored = new Set();
const first = {};
const remember = () => { for (const tb of ['log_approval_files', 'ceo_approval_files']) try { q(`SELECT stored_path FROM ${tb}`).split('\n').filter(Boolean).forEach(p => stored.add(p.trim())); } catch { } };
async function open(role, page, opt = {}) {
  const c = await browser.newContext({ viewport: opt.vp || { width: 1366, height: 1000 }, acceptDownloads: true, javaScriptEnabled: opt.js !== false, hasTouch: !!opt.touch });
  await c.addCookies([{ name: 'uir_as', value: role, url: BASE }]);
  await c.route('**/live_notifications.php*', r => r.abort());
  const p = await c.newPage(); p.setDefaultTimeout(30000); p.errs = [];
  p.on('pageerror', e => p.errs.push(String(e)));
  p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource|ERR_FAILED/.test(m.text())) p.errs.push(m.text()); });
  p.status = (await p.goto(BASE + page, { waitUntil: 'load' })).status();
  return p;
}
const shot = async (p, name, full = true) => { if (SHOTS) await p.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: full }); };
const png = await (async () => { const c = await browser.newContext(); const p = await c.newPage(); await p.setViewportSize({ width: 600, height: 420 }); await p.setContent('<body style="margin:0;height:420px;background:linear-gradient(#dbe7f7,#4a6fb3)"><h1 style="padding:40px;font:40px sans-serif">RECEIPT</h1>'); const b = await p.screenshot(); await c.close(); return b; })();
const XL = await xlsx();
const F = {
  xlsx: { name: 'supplier-list.xlsx', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', buffer: XL },
  pdf: { name: 'quotation.pdf', mimeType: 'application/pdf', buffer: Buffer.from(await pdfDoc.save()) },
  png: { name: 'receipt.png', mimeType: 'image/png', buffer: png },
};

async function fillRequest(p, desc) {
  await p.locator('label.cea-tpill', { hasText: 'Expenses Approval' }).first().click();
  await p.locator('label.cea-tpill', { hasText: /^\s*Cash Advance\s*$/ }).click();
  await p.locator('input[name="company[]"]').first().check({ force: true });

  if (await p.locator('input[name=payee]').count()) await p.locator('input[name=payee]').first().fill('Test Payee');
  await p.fill('#cea-date', new Date(Date.now() + 20 * 864e5).toISOString().slice(0, 10));
  if (!(await p.locator('[data-rcv=requesting] .cea-rcv-chip').count()) && (await p.locator('[data-rcv=requesting] [data-rcv-open]').count())) {
    await p.locator('[data-rcv=requesting] [data-rcv-open]').click(); await p.locator('[data-rcv-panel=requesting] label').first().click(); await p.locator('[data-rcv-panel=requesting] [data-rcv-done]').click();
  }
  const pr = p.locator('input[name=request_priority][value=NORMAL]'); if (await pr.isEnabled()) await pr.check({ force: true });
  await p.fill('#cea-desc', desc);
}
const send = async p => { await Promise.all([p.waitForNavigation({ timeout: 15000 }).catch(() => {}), p.locator('form.cea-form button[data-once]').first().click()]); await p.waitForLoadState('load'); };
const alerts = async p => (await p.locator('[role=alert]:visible, .ap-err').allInnerTexts()).join(' | ');
const fileRows = (tb, id) => q(`SELECT original_name FROM ${tb} WHERE approval_id=${id} ORDER BY sort_no,id`).split('\n').map(s => s.trim()).filter(Boolean);

try {
  for (const M of [
    { k: 'loa', who: 'mp', page: 'log_approvals.php', tb: 'log_approvals', files: 'log_approval_files', form: 'log_approval_form.php', batch: 'log_approved_forms.php', ep: 'log_approval_file.php' },
    { k: 'ca', who: 'mp', page: 'ceo_approvals.php', tb: 'ceo_approvals', files: 'ceo_approval_files', form: 'ceo_approval_form.php', batch: 'ceo_approved_forms.php', ep: 'ceo_approval_file.php' },
  ]) {
    const n = s => `${M.k}: ${s}`;
    let p = await open(M.who, M.page + '?mode=new');
    t(n('new form label + placeholder'), (await p.locator('label[for=cea-desc]').innerText()).includes('(Purpose, Bank Details, etc.)') && (await p.getAttribute('#cea-desc', 'placeholder')) === 'Purpose:\nBank Details:');
    await fillRequest(p, 'Purpose: monthly supplier payment\nBank Details: Sample Bank');
    await send(p);
    t(n('no file blocks the send'), q(`SELECT COUNT(*) FROM ${M.tb}`) === '0' && (await p.locator('[data-apf-err]').innerText()).includes('Attach'), await alerts(p));
    await p.setInputFiles('#cea-file', [F.xlsx]);
    await p.setInputFiles('#cea-file', [F.pdf, F.png]); // second pick adds, does not replace
    await p.locator('.apf-card[data-new] canvas').nth(1).waitFor();
    t(n('3 picked files make 3 cards'), (await p.locator('.apf-card[data-new]').count()) === 3);
    await p.locator('.apf-card[data-new] [data-apf-remove]').nth(2).click();
    t(n('Remove drops a picked file'), (await p.locator('.apf-card[data-new]').count()) === 2 && (await p.evaluate(() => document.getElementById('cea-file').files.length)) === 2);
    await p.setInputFiles('#cea-file', [F.png]);
    await p.locator('.apf-card[data-new] img').waitFor();
    await sleep(800); await shot(p, M.k + '-1-new');
    await p.setInputFiles('#cea-file', [{ name: 'big.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(10 * 1048576 + 1, 32) }]);
    t(n('file over 10 MB refused'), (await p.locator('[data-apf-err]').innerText()).includes('larger than 10 MB') && (await p.locator('.apf-card[data-new]').count()) === 3);
    await send(p); remember();
    const id = q(`SELECT MAX(id) FROM ${M.tb}`); first[M.k] = id;
    t(n('saved with 3 files'), fileRows(M.files, id).join() === 'supplier-list.xlsx,quotation.pdf,receipt.png', fileRows(M.files, id).join() + ' ' + await alerts(p));
    t(n('old columns mirror the first file'), q(`SELECT file_name FROM ${M.tb} WHERE id=${id}`) === 'supplier-list.xlsx');
    await p.locator('.apf-card canvas').nth(1).waitFor(); await sleep(800);
    const meta = await p.locator('.card:not(:has(form)) .apf-meta').allInnerTexts();
    t(n('ticket shows 3 cards with sheet/page counts'), meta.length >= 3 && /2 sheets/.test(meta[0]) && /2 pages/.test(meta[1]), meta.join(' / '));
    await p.waitForFunction(() => !document.querySelector('.apf-shot .apf-none'), null, { timeout: 20000 }).catch(() => {});
    t(n('every card draws its preview, edit form too'), (await p.locator('.apf-shot .apf-none').count()) === 0);
    t(n('a tall preview starts at the top of its box'), await p.evaluate(() => [...document.querySelectorAll('.apf-shot canvas')].every(c => c.getBoundingClientRect().top - c.parentElement.getBoundingClientRect().top < 3)));
    await shot(p, M.k + '-2-ticket');
    await p.locator('.apf-card .apf-shot').first().click();
    await p.locator('dialog.apf-view canvas.apf-canvas').waitFor(); await sleep(500);
    const z0 = await p.locator('.apf-pct').innerText();
    await p.locator('dialog.apf-view .apf-stage').hover(); await p.mouse.wheel(0, -300); await sleep(300);
    t(n('popup: sheet tabs + wheel zoom'), (await p.locator('.apf-tab').count()) === 2 && (await p.locator('.apf-pct').innerText()) !== z0);
    await p.locator('.apf-tb', { hasText: 'Fit' }).click();
    const before = await p.locator('canvas.apf-canvas').evaluate(c => c.toDataURL());
    const box = await p.locator('.apf-stage').boundingBox();
    await p.mouse.move(box.x + 300, box.y + 300); await p.mouse.down(); await p.mouse.move(box.x + 200, box.y + 180, { steps: 4 }); await p.mouse.up(); await sleep(300);
    t(n('popup: hand tool drags'), (await p.locator('canvas.apf-canvas').evaluate(c => c.toDataURL())) !== before);
    await p.locator('.apf-tb', { hasText: 'Fit' }).click(); await sleep(300); await shot(p, M.k + '-3-viewer', false);
    await p.keyboard.press('Escape'); await p.locator('dialog.apf-view').waitFor({ state: 'detached', timeout: 5000 }).catch(() => {});
    t(n('popup: Esc closes'), (await p.locator('dialog.apf-view').count()) === 0);
    await p.locator('.apf-card .apf-shot').nth(1).click(); await p.locator('dialog.apf-view .apf-content canvas').nth(1).waitFor();
    t(n('popup: PDF shows both pages'), true); await p.locator('.apf-tb', { hasText: 'Close' }).click();
    await p.locator('.apf-card .apf-shot').nth(2).click(); await p.locator('dialog.apf-view .apf-content img').waitFor(); await p.locator('.apf-tb', { hasText: 'Close' }).click();
    t(n('no page errors (new + ticket)'), !p.errs.length, p.errs.join(';'));

    // endpoint
    const fid = q(`SELECT MIN(id) FROM ${M.files} WHERE approval_id=${id}`);
    let r = await p.request.get(BASE + `${M.ep}?id=${id}&f=${fid}`);
    t(n('file endpoint sends the chosen file'), r.status() === 200 && (await r.body()).length === XL.length, r.status());
    r = await p.request.get(BASE + `${M.ep}?id=${id}`);
    t(n('no ?f sends the first file (old links)'), r.status() === 200 && (await r.body()).length === XL.length);
    r = await p.request.get(BASE + `${M.ep}?id=${id}&f=999999`);
    t(n('foreign file id refused'), r.status() === 404, r.status());

    // resubmit: remove one, add one (the request is PENDING)
    const gone = q(`SELECT stored_path FROM ${M.files} WHERE approval_id=${id} AND original_name='quotation.pdf'`);
    p = await open(M.who, M.page + `?mode=view&id=${id}`);
    await p.locator('form.cea-form .apf-card', { hasText: 'quotation.pdf' }).locator('[data-apf-remove]').click();
    await p.setInputFiles('#cea-file', [{ ...F.pdf, name: 'new-quote.pdf' }]);
    await send(p); remember();
    t(n('edit: remove one + add one'), fileRows(M.files, id).join() === 'supplier-list.xlsx,receipt.png,new-quote.pdf', fileRows(M.files, id).join() + ' ' + await alerts(p));
    t(n('removed file deleted from disk'), !fs.existsSync(root + gone), gone);
    // remove everything with nothing new
    p = await open(M.who, M.page + `?mode=view&id=${id}`);
    for (let i = 0; i < 3; i++) await p.locator('form.cea-form .apf-card:not([hidden]) [data-apf-remove]').first().click();
    await send(p);
    t(n('removing every file is blocked'), fileRows(M.files, id).length === 3, fileRows(M.files, id).join());

    // server limits without JavaScript
    p = await open(M.who, M.page + `?mode=view&id=${id}`, { js: false });
    await p.setInputFiles('#cea-file', [1, 2, 3].map(i => ({ ...F.pdf, name: `extra${i}.pdf` })));
    await send(p); remember();
    t(n('server refuses a 6th file'), fileRows(M.files, id).length === 3 && (await alerts(p)).includes('at most 5'), await alerts(p));
    p = await open(M.who, M.page + `?mode=view&id=${id}`, { js: false });
    const nine = Buffer.concat([F.pdf.buffer, Buffer.alloc(9 * 1048576, 32)]);
    await p.setInputFiles('#cea-file', [1, 2].map(i => ({ ...F.pdf, name: `heavy${i}.pdf`, buffer: nine })));
    await send(p); remember();
    t(n('18 MB more is fine'), fileRows(M.files, id).length === 5, await alerts(p));
    p = await open(M.who, M.page + `?mode=view&id=${id}`);
    for (const nm of ['receipt.png', 'new-quote.pdf']) await p.locator('form.cea-form .apf-card', { hasText: nm }).locator('[data-apf-remove]').click();
    await p.locator('form.cea-form').first().evaluate(f => f.noValidate = true);
    await send(p);
    await p.locator('form.cea-form').first().waitFor();
    p = await open(M.who, M.page + `?mode=view&id=${id}`, { js: false });
    await p.setInputFiles('#cea-file', [{ ...F.pdf, name: 'heavy3.pdf', buffer: nine }]);
    await send(p); remember();
    t(n('server refuses more than 25 MB in total'), !fileRows(M.files, id).includes('heavy3.pdf') && (await alerts(p)).includes('25 MB'), await alerts(p));
    q(`DELETE FROM ${M.files} WHERE approval_id=${id} AND original_name LIKE 'heavy%'`);

    // legacy request: only the old columns
    const legacyPath = q(`SELECT stored_path FROM ${M.files} WHERE approval_id=${id} AND original_name='supplier-list.xlsx'`);
    const legacyCopy = legacyPath.replace(/[^/]+\.xlsx$/, 'legacy_' + M.k + '.xlsx'); fs.copyFileSync(root + legacyPath, root + legacyCopy); stored.add(legacyCopy);
    p = await open(M.who, M.page + '?mode=new'); await fillRequest(p, 'Legacy one'); await p.setInputFiles('#cea-file', [F.pdf]); await send(p); remember();
    const lid = q(`SELECT MAX(id) FROM ${M.tb}`);
    q(`DELETE FROM ${M.files} WHERE approval_id=${lid}; UPDATE ${M.tb} SET file_path='${legacyCopy}', file_name='old.xlsx', file_mime='application/zip', file_size=${XL.length} WHERE id=${lid}`);
    p = await open(M.who, M.page + `?mode=view&id=${lid}`);
    t(n('old single-file ticket still shows its file'), (await p.locator('.card:not(:has(form)) .apf-card').count()) === 1 && (await p.request.get(BASE + `${M.ep}?id=${lid}`)).status() === 200);
    await p.setInputFiles('#cea-file', [F.png]); await send(p); remember();
    t(n('adding to an old ticket keeps the old file'), fileRows(M.files, lid).join() === 'old.xlsx,receipt.png' && fs.existsSync(root + legacyCopy), fileRows(M.files, lid).join());

    // approval PDF
    q(`UPDATE ${M.tb} SET status='APPROVED', priority='NORMAL', decided_at=NOW(), decided_by=9606 WHERE id IN (${id},${lid})`);
    q(`DELETE FROM ${M.files} WHERE approval_id=${id}; INSERT INTO ${M.files} (approval_id,stored_path,original_name,mime,size,sort_no) SELECT ${id}, '${legacyPath}', 'supplier-list.xlsx', 'application/zip', ${XL.length}, 1`);
    const extra = async (name, f) => { const path = legacyPath.replace(/[^/]+\.xlsx$/, `${M.k}_${name}`); fs.writeFileSync(root + path, f.buffer); stored.add(path); q(`INSERT INTO ${M.files} (approval_id,stored_path,original_name,mime,size,sort_no) VALUES (${id},'${path}','${name}','${f.mimeType}',${f.buffer.length},2)`); };
    await extra('quotation.pdf', F.pdf); await extra('receipt.png', F.png);
    const download = async (page, name) => { const [d] = await Promise.all([page.waitForEvent('download', { timeout: 90000 }), page.locator('[data-adt-dl=pdf]').click()]); const file = `${SHOTS || TMP}/${name}.pdf`; await d.saveAs(file); return { file, pages: (await PDFLib.PDFDocument.load(fs.readFileSync(file))).getPageCount() }; };
    p = await open(M.who, `${M.form}?id=${id}`);
    await p.locator('#ceaf-thumbs canvas').nth(1).waitFor(); await sleep(1500);
    t(n('form card: 3 tiles, no "not available"'), (await p.locator('#ceaf-thumbs [data-ceaf-file]').count()) === 3 && !(await p.locator('#ceaf-thumbs').innerText()).includes('not available'), await p.locator('#ceaf-thumbs').innerText());
    await shot(p, M.k + '-4-form');
    const multi = await download(p, M.k + '-multi');
    t(n('PDF has form + Excel pages (30 max) + 2 PDF pages + image'), multi.pages === 1 + 30 + 2 + 1 || (multi.pages > 6 && multi.pages <= 34), multi.pages);
    console.log('      pages in PDF:', multi.pages);
    p = await open(M.who, `${M.form}?id=${lid}`); await p.locator('#ceaf-thumbs canvas').first().waitFor();
    q(`DELETE FROM ${M.files} WHERE approval_id=${lid} AND original_name='receipt.png'`);
    p = await open(M.who, `${M.form}?id=${lid}`); await p.locator('#ceaf-thumbs canvas').nth(2).waitFor();
    t(n('one Excel file: up to 3 page thumbnails + "+N more"'), (await p.locator('#ceaf-thumbs canvas').count()) === 3 && /\+\d+ more page/.test(await p.locator('#ceaf-thumbs').innerText()));
    p = await open(M.who, `${M.batch}?ids=${id},${lid}&layout=separate&att=1`);
    const b = await download(p, M.k + '-batch');
    t(n('batch PDF keeps each request with its own files'), b.pages > multi.pages + 2, `${b.pages} vs ${multi.pages}`);
    t(n('no page errors (approval PDF)'), !p.errs.length, p.errs.join(';'));
  }

  /* ---------- Team Requests (LOG, then LGT) ---------- */
  let p;
  for (const T of [{ k: 'loa', page: 'log_approvals.php', file: 'log_approval_file.php', tb: 'log_approvals', shot: 'loa-5-team' }, { k: 'ca', page: 'ceo_approvals.php', file: 'ceo_approval_file.php', tb: 'ceo_approvals', shot: 'ca-5-team' }]) {
  p = await open('psw', T.page + '?mode=new');
  await fillRequest(p, 'Purpose: packaging supplies'); await p.setInputFiles('#cea-file', [F.png]); await send(p); remember();
  const tid = q(`SELECT MAX(id) FROM ${T.tb}`);
  t(T.k + ' team: Production SW staff can send', q(`SELECT requester_department FROM ${T.tb} WHERE id=${tid}`) === 'PRODUCTION SW', await alerts(p));
  for (const who of ['imm', 'acting']) {
    p = await open(who, T.page + '?mode=team');
    const body = await p.locator('.apf-team').innerText().catch(() => '');
    t(`${T.k} team ${who}: tab + staff request listed`, body.includes('User psw') && /Team Requests \(1\)/.test(await p.locator('.ap-tabs').innerText()), body.slice(0, 200));
    t(`${T.k} team ${who}: MP requests not listed`, !body.includes('User mp'));
    if (who === 'imm') { await p.locator('.os-select').first().waitFor(); await shot(p, T.shot); }
    await p.goto(BASE + `${T.page}?mode=view&id=${tid}`);
    const txt = await p.locator('.main').innerText();
    t(`${T.k} team ${who}: view only (no edit, cancel, decide)`, txt.includes('packaging supplies') && txt.includes('Back to team requests') && !(await p.locator('form input[name=action][value=resubmit], form input[name=action][value=cancel], button[name=decision]').count()), txt.slice(0, 120));
    t(`${T.k} team ${who}: may open the attachment`, (await p.request.get(BASE + `${T.file}?id=${tid}`)).status() === 200);
  }
  for (const who of ['imtc', 'ims', 'mp']) {
    p = await open(who, T.page + '?mode=team');
    t(`${T.k} team ${who}: no tab, no list`, !(await p.locator('.apf-team').count()) && !(await p.locator('.ap-tabs', { hasText: 'Team Requests' }).count()));
    const s = (await p.request.get(BASE + `${T.file}?id=${tid}`)).status();
    t(`${T.k} team ${who}: attachment refused`, s === 403, s);
  }
  }
  // phone
  p = await open('imm', 'ceo_approvals.php?mode=team', { vp: { width: 390, height: 844 }, touch: true });
  t('phone: LGT team list has no sideways scroll', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  p = await open('imm', 'log_approvals.php?mode=team', { vp: { width: 390, height: 844 }, touch: true });
  t('phone: team list has no sideways scroll', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  t('phone: status does not cover the request number, card stays inside', await p.evaluate(() => { const r = document.querySelector('.apf-team-table tbody tr'), a = r.querySelector('.ap-tno').getBoundingClientRect(), s = r.querySelector('[data-label=Status]').getBoundingClientRect(), c = document.querySelector('.apf-team').getBoundingClientRect(), b = r.getBoundingClientRect(); return s.left > a.right && b.left >= c.left && b.right <= c.right; }));
  await shot(p, 'm-team');
  p = await open('mp', `log_approvals.php?mode=view&id=${first.loa}`, { vp: { width: 390, height: 844 }, touch: true });
  await p.locator('.apf-card canvas').first().waitFor(); await sleep(800);
  t('phone: ticket has no sideways scroll', await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  await shot(p, 'm-ticket');
  await p.locator('.apf-card .apf-shot').first().click(); await p.locator('dialog.apf-view canvas.apf-canvas').waitFor(); await sleep(800);
  t('phone: popup opens', true); await shot(p, 'm-viewer', false);

  /* ---------- table not imported yet ---------- */
  q('RENAME TABLE log_approval_files TO log_approval_files_off');
  p = await open('mp', 'log_approvals.php?mode=new');
  t('no table: one file only', (await p.getAttribute('[data-apf-field]', 'data-max')) === '1' && (await p.getAttribute('#cea-file', 'multiple')) === null);
  await fillRequest(p, 'No table yet'); await p.setInputFiles('#cea-file', [F.pdf]); await send(p);
  const nid = q('SELECT MAX(id) FROM log_approvals');
  t('no table: request saves in the old columns', q(`SELECT file_name FROM log_approvals WHERE id=${nid}`) === 'quotation.pdf', await alerts(p));
  stored.add(q(`SELECT file_path FROM log_approvals WHERE id=${nid}`));
  q('RENAME TABLE log_approval_files_off TO log_approval_files');

  /* ---------- System Admin delete ---------- */
  for (const M of [['log_approvals.php', 'log_approvals', 'log_approval_files'], ['ceo_approvals.php', 'ceo_approvals', 'ceo_approval_files']]) {
    remember();
    const paths = q(`SELECT stored_path FROM ${M[2]}`).split('\n').map(s => s.trim()).filter(Boolean);
    p = await open('adm', M[0] + '?mode=queue&status=');
    await p.locator('input[data-all]').check().catch(async () => { for (const c of await p.locator('input[name="ids[]"]').all()) await c.check(); });
    await p.locator('#cea-bulk [data-ask]').click();
    await p.fill('#cea-bulk input[name=confirm_text]', 'DELETE');
    await Promise.all([p.waitForNavigation().catch(() => {}), p.locator('#cea-bulk [data-go]').click()]);
    t(`delete ${M[1]}: rows and files gone`, q(`SELECT COUNT(*) FROM ${M[2]}`) === '0' && paths.every(x => !fs.existsSync(root + x)), q(`SELECT COUNT(*) FROM ${M[2]}`) + ' left, ' + paths.filter(x => fs.existsSync(root + x)).length + ' on disk');
  }
} catch (e) { t('script error', false, e.stack); }
finally {
  remember();
  for (const x of stored) if (x.startsWith('private_storage/')) fs.rmSync(root + x, { force: true });
  await browser.close(); srv.kill(); dropDb(db);
  console.log(`\n${res.filter(Boolean).length}/${res.length} passed`);
  process.exit(res.every(Boolean) ? 0 : 1);
}
