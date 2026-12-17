// 2026-12-17 LOG per-department request types: Inventory Management (+ SW Stock Management) -> LOG approver -> Accounting. Own scratch DB + php server; dropped at the end.
import { chromium, SESSIONS, BASE, startServer, dropDb, sleep } from 'file:///C:/Users/John%20Joshua/Desktop/ORDESK-Vault/tools/tutorial-recorder/lib.mjs';
import { execSync } from 'child_process';
import fs from 'fs';
const MY = 'C:/xampp/mysql/bin/', TMP = process.env.TEMP;
Object.keys(SESSIONS).forEach(k => delete SESSIONS[k]);
const U = { inv: [9501, 'INVENTORY MANAGEMENT', 'STAFF'], invm: [9502, 'INVENTORY MANAGEMENT', 'MANAGER'], sw: [9503, 'SW STOCK MANAGEMENT', 'MANAGER'], acct: [9504, 'ACCOUNTING', 'STAFF'], mp: [9505, 'MANPOWER PLANNING', 'MANAGER'], log: [9506, 'EXECUTIVE', 'MANAGER'] };
for (const [k, [id, dep, role]] of Object.entries(U)) SESSIONS[k] = { user_id: id, email: k === 'log' ? 'log@2log.ordesk' : k + '@ui.test', full_name: 'User ' + k, role, department: dep, branch: '' };
const db = 'ordesk_chk_ldt_' + Math.random().toString(36).slice(2, 8);
const run = c => execSync(c, { stdio: 'pipe', shell: true });
run(`"${MY}mysql.exe" -uroot -e "CREATE DATABASE ${db} CHARACTER SET utf8mb4"`);
run(`"${MY}mysqldump.exe" -uroot --no-data --skip-comments monitoring_system | "${MY}mysql.exe" -uroot ${db}`);
const root = 'C:/xampp/htdocs/monitoring_system/';
run(`"${MY}mysql.exe" -uroot ${db} < "${root}migrations/V2_1047_log_approvals.sql"`);
run(`"${MY}mysql.exe" -uroot --force ${db} < "${root}migrations/V2_1048_lgt_log_request_revision.sql"`);
const users = Object.entries(U).map(([k, [id, dep, role]]) => `(${id},'User ${k}','${SESSIONS[k].email}','','${role}','${dep}','ACTIVE')`).join(',');
fs.writeFileSync(TMP + '/ldt_seed.sql', `INSERT INTO users (id,full_name,email,password_hash,role,department,status) VALUES ${users}; INSERT IGNORE INTO ceo_approval_seq (id,last_no) VALUES (1,0);`);
run(`"${MY}mysql.exe" -uroot ${db} < "${TMP}/ldt_seed.sql"`);
const q = s => execSync(`"${MY}mysql.exe" -uroot -N -B ${db} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const srv = startServer(db); await sleep(2500);
const res = []; const t = (n, ok, d = '') => { res.push(ok); console.log((ok ? 'PASS  ' : 'FAIL  ') + n + (ok ? '' : '  [' + d + ']')); };
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
async function open(role, page, vp = { width: 1280, height: 1500 }) {
  const c = await browser.newContext({ viewport: vp });
  await c.addCookies([{ name: 'uir_as', value: role, url: BASE }]);
  await c.route('**/live_notifications.php*', r => r.abort()); const p = await c.newPage(); p.setDefaultTimeout(30000);
  p.errs = []; p.on('pageerror', e => p.errs.push(String(e))); const st = new Map(); p.on('request', r => st.set(r, Date.now())); p.on('requestfinished', r => { const d = Date.now() - (st.get(r) || 0); if (d > 2500) console.log('  SLOW', d, 'ms', r.method(), r.url().replace(BASE, '')); });
  await p.goto(BASE + page, { waitUntil: 'load' });
  return p;
}
const pdf = { name: 'plan.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF') };
const pills = (p, g) => p.locator(`[data-type-sub=${g}] label`).allInnerTexts().then(a => a.map(x => x.trim()));
const BASEEXP = ['P.O Approval', 'Cash Advance', 'Flight Booking', 'Refund', 'Incentives', 'Event', 'Allowance'];
try {
  // ---- other department unchanged
  let p = await open('mp', 'log_approvals.php?mode=new');
  t('MP: Expenses unchanged (has Flight Booking, no Supplier/Forwarder)', JSON.stringify(await pills(p, 'EXPENSES')) === JSON.stringify(BASEEXP), (await pills(p, 'EXPENSES')).join('|'));
  t('MP: Management has no Pricing', !(await pills(p, 'MANAGEMENT')).includes('Pricing'));
  await p.context().close();
  // ---- each Inventory-family requester x each type
  const cases = [['inv', 'SUPPLIER_PAYMENT', 'Expenses Approval', 'Supplier Payment'], ['invm', 'FORWARDER_PAYMENT', 'Expenses Approval', 'Forwarder Payment'], ['inv', 'MGMT_PRICING', 'Management Approval', 'Pricing'], ['sw', 'SUPPLIER_PAYMENT', 'Expenses Approval', 'Supplier Payment'], ['sw', 'MGMT_PRICING', 'Management Approval', 'Pricing'], ['invm', 'CASH_ADVANCE', 'Expenses Approval', 'Cash Advance']];
  for (const [who, code, grp, label] of cases) {
    p = await open(who, 'log_approvals.php?mode=new');
    const e = await pills(p, 'EXPENSES'), m = await pills(p, 'MANAGEMENT');
    t(`${who}: Expenses = base minus Flight + Supplier + Forwarder`, JSON.stringify(e) === JSON.stringify(['P.O Approval', 'Cash Advance', 'Refund', 'Incentives', 'Event', 'Allowance', 'Supplier Payment', 'Forwarder Payment']), e.join('|'));
    t(`${who}: Management = 3 + Pricing`, JSON.stringify(m) === JSON.stringify(['Documentation (Report & Memo)', 'Administrative (Approval of Official Letters)', 'System Access Request', 'Pricing']), m.join('|'));
    await p.locator('label.cea-tpill', { hasText: grp }).first().click();
    await p.locator('label.cea-tpill', { hasText: new RegExp('^\\s*' + label.replace(/[.()]/g, '\\$&') + '\\s*$') }).click();
    await p.selectOption('#cea-company', 'ALMANDITE VENTURES INC');
    await p.fill('#cea-payee', 'Test Payee');
    await p.fill('#cea-date', new Date(Date.now() + 20 * 864e5).toISOString().slice(0, 10));
    const chips0 = await p.locator('[data-rcv=requesting] .cea-rcv-chip').allInnerTexts();
    if (!chips0.length) { await p.locator('[data-rcv=requesting] [data-rcv-open]').click(); const g = await p.locator('[data-rcv-panel=requesting] label').allInnerTexts(); console.log('  requesting options', who, g.join('|')); await p.locator('[data-rcv-panel=requesting] label').first().click(); await p.locator('[data-rcv-panel=requesting] [data-rcv-done]').click(); }
    if (grp.startsWith('Management')) { await p.locator('[data-rcv=receiving] [data-rcv-open]').click(); await p.locator('[data-rcv-panel=receiving] label', { hasText: /^MIS$/ }).click(); await p.locator('[data-rcv-panel=receiving] [data-rcv-done]').click(); }
    await p.fill('#cea-desc', `${label} from ${who}`);
    await p.setInputFiles('#cea-file', pdf);
    const before = q('SELECT COUNT(*) FROM log_approvals');
    const T0 = Date.now(); await p.locator('button[data-once]').click(); await sleep(1500); console.log('  submit took', Date.now() - T0, 'ms');
    if (p.url().includes('mode=new')) console.log('  STAYED ON FORM', who, code, (await p.locator('.cea-flash,.alert,[role=alert],.cea-err,.invalid-feedback').allInnerTexts()).join('|'), '| chips:', (await p.locator('[data-rcv] .cea-rcv-chip').allInnerTexts()).join('/'), '| native:', await p.evaluate(() => [...document.querySelectorAll('form :invalid')].map(e => e.name || e.id).join(',')));
    const row = q(`SELECT approval_no,request_type,status,requester_department,requester_group FROM log_approvals ORDER BY id DESC LIMIT 1`);
    t(`${who}/${code}: saved`, q('SELECT COUNT(*) FROM log_approvals') === String(+before + 1) && row.split('\t')[1] === code && row.split('\t')[2] === 'PENDING', row + ' url=' + p.url() + ' ' + (await p.locator('.cea-flash,.alert,[role=alert]').allInnerTexts()).join('|'));
    const id = q('SELECT MAX(id) FROM log_approvals');
    const inv = q(`SELECT GROUP_CONCAT(CONCAT(department,':',sort_no,':',status) ORDER BY sort_no SEPARATOR ',') FROM log_approval_involved WHERE approval_id=${id}`);
    console.log('  involved', who, code, inv);
    t(`${who}/${code}: has a receiving section`, /:2:|:1:/.test(inv) && inv !== '', inv);
    t(`${who}/${code}: no page errors`, p.errs.length === 0, p.errs.join(';'));
    await p.context().close();
    // LOG sees it in the queue and the view, label correct
    let l = await open('log', 'log_approvals.php?mode=queue');
    const no = row.split('\t')[0].replace(/\D/g, '').replace(/^0+/, '').padStart(3, '0');
    const qt = await l.locator('body').innerText();
    t(`${who}/${code}: LOG queue shows LOG-${no}`, qt.includes('LOG-' + no), qt.slice(0, 200));
    t(`${who}/${code}: LOG queue shows type label`, qt.includes(label), '');
    await l.goto(BASE + `log_approvals.php?mode=view&id=${id}`, { waitUntil: 'load' });
    t(`${who}/${code}: LOG view opens with decision form`, (await l.locator('button[value=APPROVE]').count()) === 1 && (await l.locator('body').innerText()).includes(label), '');
    await l.locator('.cea-pill-normal').first().click().catch(async () => { await l.locator('input[name=priority]').first().check({ force: true }); });
    await Promise.all([l.waitForNavigation(), l.locator('button[value=APPROVE]').click()]);
    t(`${who}/${code}: LOG approve -> APPROVED`, q(`SELECT status FROM log_approvals WHERE id=${id}`) === 'APPROVED', q(`SELECT status FROM log_approvals WHERE id=${id}`) + ' ' + (await l.locator('.cea-flash,.alert,[role=alert]').allInnerTexts()).join('|'));
    t(`${who}/${code}: no page errors (LOG)`, l.errs.length === 0, l.errs.join(';'));
    await l.context().close();
    // requester sees it as Approved
    const r = await open(who, `log_approvals.php?mode=view&id=${id}`);
    t(`${who}/${code}: requester view shows Approved + label`, /approved/i.test(await r.locator('body').innerText()) && (await r.locator('body').innerText()).includes(label), '');
    await r.context().close();
    // primary receiver acts (Accounting for expenses, MIS for pricing)
    const rcv = inv.split(',')[0].split(':')[0];
    if (rcv === 'ACCOUNTING') { const a = await open('acct', 'log_approvals.php?mode=involved'); t(`${who}/${code}: Accounting Received lists it`, (await a.locator('body').innerText()).includes('LOG-' + no), ''); await a.context().close(); }
  }
  // ---- direct tamper: Inventory cannot post Flight Booking
  p = await open('inv', 'log_approvals.php?mode=new');
  await p.locator('label.cea-tpill', { hasText: 'Expenses Approval' }).first().click();
  await p.locator('label.cea-tpill', { hasText: /^\s*Cash Advance\s*$/ }).click();
  await p.evaluate(() => { const r = document.querySelector('input[name=request_type]:checked'); r.value = 'FLIGHT_TICKET'; });
  await p.selectOption('#cea-company', 'ALMANDITE VENTURES INC');
  await p.fill('#cea-date', new Date(Date.now() + 20 * 864e5).toISOString().slice(0, 10));
  await p.fill('#cea-desc', 'tamper'); await p.setInputFiles('#cea-file', pdf);
  const n0 = q('SELECT COUNT(*) FROM log_approvals');
  await p.locator('button[data-once]').click(); await sleep(1200);
  t('inv: tampered Flight Booking is rejected', q('SELECT COUNT(*) FROM log_approvals') === n0, 'count ' + q('SELECT COUNT(*) FROM log_approvals'));
  await p.context().close();
} finally {
  await browser.close(); try { srv.kill(); } catch {} await sleep(500); dropDb(db);
  console.log(res.filter(Boolean).length + ' passed, ' + res.filter(x => !x).length + ' failed');
}
