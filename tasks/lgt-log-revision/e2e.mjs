// V2.1048 browser flow for the New Request revision (LGT + LOG pages). Own scratch DB + php server; dropped at the end.
import { chromium, SESSIONS, BASE, startServer, dropDb, sleep } from 'file:///C:/Users/John%20Joshua/Desktop/ORDESK-Vault/tools/tutorial-recorder/lib.mjs';
import { execSync } from 'child_process';
import fs from 'fs';
const MY = 'C:/xampp/mysql/bin/', TMP = process.env.TEMP, SHOTS = process.env.SHOTS || TMP + '/rev-shots';
fs.mkdirSync(SHOTS, { recursive: true });
Object.keys(SESSIONS).forEach(k => delete SESSIONS[k]);
const U = { mp: [9401, 'MANPOWER PLANNING', 'MANAGER'], retail: [9402, 'RETAIL', 'STAFF'], lgt: [9403, 'EXECUTIVE', 'CEO'] };
for (const [k, [id, dep, role]] of Object.entries(U)) SESSIONS[k] = { user_id: id, email: k + '@ui.test', full_name: 'User ' + k, role, department: dep, branch: k === 'retail' ? 'OMOA' : '' };
const db = 'ordesk_chk_rev_e2e_' + Math.random().toString(36).slice(2, 8);
const run = c => execSync(c, { stdio: 'pipe', shell: true });
run(`"${MY}mysql.exe" -uroot -e "CREATE DATABASE ${db} CHARACTER SET utf8mb4"`);
run(`"${MY}mysqldump.exe" -uroot --no-data --skip-comments monitoring_system | "${MY}mysql.exe" -uroot ${db}`);
const root = 'C:/xampp/htdocs/monitoring_system/';
run(`"${MY}mysql.exe" -uroot ${db} < "${root}migrations/V2_1047_log_approvals.sql"`);
run(`"${MY}mysql.exe" -uroot --force ${db} < "${root}migrations/V2_1048_lgt_log_request_revision.sql"`);
const users = Object.entries(U).map(([k, [id, dep, role]]) => `(${id},'User ${k}','${k}@ui.test','','${role}','${dep}','ACTIVE')`).join(',');
fs.writeFileSync(TMP + '/rev_seed.sql', `INSERT INTO users (id,full_name,email,password_hash,role,department,status) VALUES ${users}; INSERT IGNORE INTO ceo_approval_seq (id,last_no) VALUES (1,0);`);
run(`"${MY}mysql.exe" -uroot ${db} < "${TMP}/rev_seed.sql"`);
const q = s => execSync(`"${MY}mysql.exe" -uroot -N -B ${db} -e "${s.replace(/"/g, '\\"')}"`).toString().trim();
const srv = startServer(db); await sleep(2500);
const res = []; const t = (n, ok, d = '') => { res.push(ok); console.log((ok ? 'PASS  ' : 'FAIL  ') + n + (ok ? '' : '  [' + d + ']')); };
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const vis = (p, sel) => p.locator(sel).filter({ visible: true }).count();
async function open(role, page, vp = { width: 1280, height: 1500 }) {
  const c = await browser.newContext({ viewport: vp });
  await c.addCookies([{ name: 'uir_as', value: role, url: BASE }]);
  const p = await c.newPage(); p.setDefaultTimeout(15000);
  p.errs = []; p.on('pageerror', e => p.errs.push(String(e)));
  await p.goto(BASE + page + '?mode=new', { waitUntil: 'load' });
  return p;
}
try {
  for (const [pg, T, TI, who] of [['ceo_approvals.php', 'ceo_approvals', 'ceo_approval_involved', 'LGT'], ['log_approvals.php', 'log_approvals', 'log_approval_involved', 'LOG']]) {
    console.log('--- ' + pg);
    // ---- manager: type steps, company, scope, primary/secondary, submit
    let p = await open('mp', pg);
    t(`${who}: starts with no type list shown`, await vis(p, '[data-type-sub]') === 0);
    await p.locator('label.cea-tpill', { hasText: 'Expenses Approval' }).click();
    t(`${who}: Expenses shows its 6 types`, (await p.locator('[data-type-sub=EXPENSES] label').count()) === 6 && await p.locator('[data-type-sub=EXPENSES]').isVisible() && !(await p.locator('[data-type-sub=MANAGEMENT]').isVisible()));
    await p.locator('label.cea-tpill', { hasText: 'Management Approval' }).click();
    t(`${who}: Management shows its 3 types, Expenses hidden`, (await p.locator('[data-type-sub=MANAGEMENT] label').count()) === 3 && await p.locator('[data-type-sub=MANAGEMENT]').isVisible() && !(await p.locator('[data-type-sub=EXPENSES]').isVisible()));
    await p.locator('label.cea-tpill', { hasText: 'Expenses Approval' }).click();
    await p.locator('label.cea-tpill', { hasText: 'Flight Booking' }).click();
    await p.selectOption('#cea-company', 'OTHERS');
    t(`${who}: Others company shows the text box`, await p.locator('#cea-company-other').isVisible());
    await p.selectOption('#cea-company', 'ALMANDITE VENTURES INC');
    t(`${who}: picking a company hides the text box`, !(await p.locator('#cea-company-other').isVisible()));
    await p.fill('#cea-payee', 'Cebu Pacific');
    await p.fill('#cea-date', new Date(Date.now() + 5 * 864e5).toISOString().slice(0, 10));
    await p.locator('.cea-pill-urgent').click();
    await p.locator('[data-rcv=requesting] [data-rcv-open]').click();
    const groups = await p.locator('[data-rcv-panel=requesting] .cea-rgh').allInnerTexts();
    t(`${who}: manager sees only his own group when requesting`, groups.length === 1 && /manpower planning/i.test(groups[0]), groups.join('|'));
    await p.locator('[data-rcv-panel=requesting] label', { hasText: /^MIS$/ }).click();
    await p.locator('[data-rcv-panel=requesting] [data-rcv-done]').click();
    await p.locator('[data-rcv=receiving] [data-rcv-open]').click();
    const rg = await p.locator('[data-rcv-panel=receiving] .cea-rgh').allInnerTexts();
    t(`${who}: receiving groups include Inventory Management`, rg.some(x => /inventory management/i.test(x)), rg.join('|'));
    const pillsTxt = (await p.locator('[data-rcv-panel=receiving] .cea-pill').allInnerTexts()).join('|');
    t(`${who}: receiving names (Treasury, Ocampos Stock Management, SW Stock Management, Production SW/Ocampos)`, ['Treasury', 'Ocampos Stock Management', 'SW Stock Management', 'Production SW', 'Production Ocampos'].every(x => pillsTxt.includes(x)) && !/Cash Management|Finance Manager|Stock Control/.test(pillsTxt), pillsTxt);
    await p.locator('[data-rcv-panel=receiving] label', { hasText: /^Accounting$/ }).click();
    await p.locator('[data-rcv-panel=receiving] label', { hasText: /^Billing$/ }).click();
    await p.locator('[data-rcv-panel=receiving] label', { hasText: /^Treasury$/ }).click();
    await p.locator('[data-rcv-panel=receiving] [data-rcv-done]').click();
    let chips = await p.locator('[data-rcv=receiving] .cea-rcv-chip').allInnerTexts();
    t(`${who}: first pick Accounting = Primary, others Secondary`, /Accounting\s*Primary/.test(chips[0]) && /Billing\s*Secondary/.test(chips[1]) && /Treasury\s*Secondary/.test(chips[2]), chips.join('|'));
    await p.screenshot({ path: `${SHOTS}/${who}_form_desktop.png`, fullPage: true });
    await p.locator('[data-rcv=receiving] .cea-rcv-chip', { hasText: 'Billing' }).locator('.cea-role-s').click();
    chips = await p.locator('[data-rcv=receiving] .cea-rcv-chip').allInnerTexts();
    t(`${who}: tapping Secondary makes Billing Primary`, /Billing\s*Primary/.test(chips[0]) && /Accounting\s*Secondary/.test(chips.join('|')), chips.join('|'));
    t(`${who}: hidden rcv_primary follows`, (await p.inputValue('[name=rcv_primary]')) === 'BILLING');
    await p.fill('#cea-desc', 'Flight for the audit team.');
    // required file: sending without it is blocked by the browser
    await p.locator('button[data-once]').click(); await sleep(400);
    t(`${who}: attachment is required (no row yet)`, q(`SELECT COUNT(*) FROM ${T}`) === '0' && p.url().includes('mode=new'));
    await p.setInputFiles('#cea-file', { name: 'plan.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF') });
    await Promise.all([p.waitForNavigation(), p.locator('button[data-once]').click()]);
    const row = q(`SELECT company,request_priority,request_type FROM ${T} ORDER BY id DESC LIMIT 1`);
    t(`${who}: saved company / requested priority / type`, row === 'ALMANDITE VENTURES INC\tURGENT\tFLIGHT_TICKET', row);
    const inv = q(`SELECT GROUP_CONCAT(CONCAT(department,':',sort_no,':',status) ORDER BY sort_no SEPARATOR ',') FROM ${TI} WHERE approval_id=(SELECT MAX(id) FROM ${T})`);
    t(`${who}: involved rows = Billing primary OPEN, others VIEW`, inv === 'MIS:1:OPEN,BILLING:2:OPEN,ACCOUNTING:3:VIEW,CASH MANAGEMENT:4:VIEW', inv);
    await p.screenshot({ path: `${SHOTS}/${who}_view.png`, fullPage: true });
    t(`${who}: no page errors (manager)`, p.errs.length === 0, p.errs.join(';'));
    await p.context().close();
    // ---- retail: SW / Ocampos / branches, mobile shot
    p = await open('retail', pg, { width: 390, height: 2000 });
    await p.locator('label.cea-tpill', { hasText: 'Management Approval' }).click();
    await p.locator('label.cea-tpill', { hasText: 'System Access Request' }).click();
    await p.locator('[data-rcv=requesting] [data-rcv-open]').click();
    t(`${who}: Retail starts closed`, !(await p.locator('[data-retail]').isVisible()));
    await p.locator('[data-rcv-panel=requesting] label[data-name=retail]').click();
    t(`${who}: Retail opens the SW / Ocampos choice`, await p.locator('[data-retail]').isVisible() && !(await p.locator('[data-retail-list=SW]').isVisible()));
    await p.locator('[data-retail] label.cea-tpill', { hasText: 'SW' }).click();
    t(`${who}: SW lists 56 branches`, (await p.locator('[data-retail-list=SW] input').count()) === 56 && await p.locator('[data-retail-list=SW]').isVisible() && !(await p.locator('[data-retail-list=OCAMPOS]').isVisible()));
    await p.locator('[data-retail-list=SW] label', { hasText: /^SM MEGAMALL$/ }).click();
    await p.locator('[data-retail] label.cea-tpill', { hasText: 'Ocampos' }).click();
    t(`${who}: Ocampos lists 6 branches`, (await p.locator('[data-retail-list=OCAMPOS] input').count()) === 6 && await p.locator('[data-retail-list=OCAMPOS]').isVisible());
    await p.locator('[data-retail-list=OCAMPOS] label', { hasText: /^OMOA$/ }).click();
    chips = await p.locator('[data-rcv=requesting] .cea-rcv-chip').allInnerTexts();
    t(`${who}: chips read Retail - branch`, chips.length === 2 && /Retail - SM MEGAMALL/.test(chips[0]) && /Retail - OMOA/.test(chips[1]), chips.join('|'));
    await p.screenshot({ path: `${SHOTS}/${who}_retail_mobile.png`, fullPage: true });
    t(`${who}: no page errors (retail)`, p.errs.length === 0, p.errs.join(';'));
    await p.context().close();
  }
} finally {
  await browser.close(); try { srv.kill(); } catch {} await sleep(500); dropDb(db);
  console.log(res.filter(Boolean).length + ' passed, ' + res.filter(x => !x).length + ' failed');
}
