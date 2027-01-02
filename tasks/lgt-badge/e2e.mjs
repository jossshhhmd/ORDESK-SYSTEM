// LGT/LOG sidebar badge, real Edge + real JS. Scratch DB, own php server, dropped at the end. ROOT env = tree to serve.
import { chromium, SESSIONS, BASE, PORT, dropDb, sleep } from 'file:///C:/Users/John%20Joshua/Desktop/ORDESK-Vault/tools/tutorial-recorder/lib.mjs';
import { execSync, spawn } from 'child_process';
import fs from 'fs';
const MY = 'C:/xampp/mysql/bin/', TMP = process.env.TEMP, ROOT = process.env.ROOT || 'C:/xampp/htdocs/monitoring_system';
const TOOLS = 'C:/Users/John Joshua/Desktop/ORDESK-Vault/tools/ui-render';
Object.keys(SESSIONS).forEach(k => delete SESSIONS[k]);
const U = { req: [9301, 'MIS', 'STAFF'], mate: [9302, 'MIS', 'STAFF'], mgr: [9303, 'MIS', 'MANAGER'], hrs: [9304, 'HR', 'STAFF'], hrm: [9305, 'HR', 'MANAGER'], bill: [9306, 'BILLING', 'STAFF'], view: [9307, 'ADMIN OFFICE', 'STAFF'], ceo: [9308, 'EXECUTIVE', 'CEO'], adm: [9309, 'MIS', 'ADMIN'] };
for (const [k, [id, department, role]] of Object.entries(U)) SESSIONS[k] = { user_id: id, email: k + '@ui.test', full_name: 'User ' + k, role, department, branch: '' };
const db = 'ordesk_chk_badge_' + Math.random().toString(36).slice(2, 8);
const run = c => execSync(c, { stdio: 'pipe', shell: true });
run(`"${MY}mysql.exe" -uroot -e "CREATE DATABASE ${db} CHARACTER SET utf8mb4"`);
run(`"${MY}mysqldump.exe" -uroot --no-data --skip-comments monitoring_system | "${MY}mysql.exe" -uroot ${db}`);
const users = Object.entries(U).map(([k, [id, d, r]]) => `(${id},'User ${k}','${k}@ui.test','','${r}','${d}','ACTIVE')`).join(',');
const ap = (t, id, by, dept, st) => `INSERT INTO ${t}_approvals (id,approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,description,priority,status,created_at,updated_at,date_needed) VALUES (${id},'${t === 'ceo' ? 'CEO' : 'LOG'}-000${id}',${U[by][0]},'User ${by}','${by}@ui.test','${dept}','${dept}','Test ${id}','NORMAL','${st}',NOW(),NOW(),NOW());`;
fs.writeFileSync(TMP + '/badge_seed.sql', `INSERT INTO users (id,full_name,email,password_hash,role,department,status) VALUES ${users};
${ap('ceo', 1, 'req', 'MIS', 'APPROVED')}${ap('ceo', 2, 'req', 'MIS', 'DECLINED')}${ap('ceo', 3, 'req', 'MIS', 'RETURNED')}${ap('ceo', 4, 'hrs', 'HR', 'RETURNED')}${ap('log', 1, 'req', 'MIS', 'DECLINED')}
INSERT INTO ceo_approval_involved (approval_id,department,sort_no,status) VALUES (1,'MIS',1,'OPEN'),(1,'BILLING',2,'OPEN'),(1,'ADMIN OFFICE',3,'VIEW');`);
run(`"${MY}mysql.exe" -uroot ${db} < "${TMP}/badge_seed.sql"`);
const srv = spawn('C:/xampp/php/php.exe', ['-d', `auto_prepend_file=${TOOLS}/prepend.php`, '-S', `127.0.0.1:${PORT}`, '-t', ROOT, `${TOOLS}/router.php`], { env: { ...process.env, ORDESK_DB_NAME: db, UIR_SESSIONS: JSON.stringify(SESSIONS), UIR_SESSION: JSON.stringify(SESSIONS.req) }, stdio: 'ignore', windowsHide: true });
await sleep(2500);
const res = []; const t = (n, ok, d = '') => { res.push(ok); console.log((ok ? 'PASS  ' : 'FAIL  ') + n + (ok ? '' : '  [' + d + ']')); };
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const errs = [];
async function open(role, url, vp = { width: 1366, height: 900 }) {
  const c = await browser.newContext({ viewport: vp });
  await c.addCookies([{ name: 'uir_as', value: role, url: BASE }]);
  const p = await c.newPage(); p.setDefaultTimeout(20000);
  p.on('pageerror', e => errs.push(role + ': ' + e)); p.on('dialog', d => d.accept());
  await p.goto(BASE + url, { waitUntil: 'load' }); await sleep(4000);
  if (/(Fatal error|Warning|Notice)<\/b>:/.test(await p.content())) errs.push(role + ': php warning on ' + url);
  return { c, p };
}
const read = p => p.evaluate(() => Object.fromEntries(['ceo', 'log'].map(k => {
  const a = document.querySelector(`a[href^="${k}_approvals.php?mode="]`); const b = a && a.querySelector('.nav-badge');
  return [k, { n: b && !b.hidden && b.offsetParent !== null ? b.textContent.trim() : '', mode: a ? a.getAttribute('href').split('mode=')[1] : '' }];
})));
async function check(label, role, url, ceo, mode) {
  const { c, p } = await open(role, url || 'system_support.php'); const r = await read(p); await c.close();
  t(`${label}: ${role} LGT "${ceo || 'none'}"` + (mode ? ` link ${mode}` : ''), r.ceo.n === ceo && (!mode || r.ceo.mode === mode), JSON.stringify(r));
  return r;
}
try {
  const exp = { req: ['3', 'my'], mate: ['', 'my'], mgr: ['1', 'my'], hrs: ['1', 'my'], hrm: ['1', 'my'], bill: ['1', 'involved'], view: ['1', 'my'], ceo: ['', 'queue'], adm: ['', 'queue'] };
  for (const [r, [n, mode]] of Object.entries(exp)) await check('start', r, 'ceo_approvals.php' + (['ceo', 'adm'].includes(r) ? '' : '?mode=my'), n, mode);
  let x = await check('LOG', 'req', 'log_approvals.php?mode=my', '3'); t('LOG: req badge 1, link my', x.log.n === '1' && x.log.mode === 'my', JSON.stringify(x.log));
  x = await check('LOG', 'mate', 'log_approvals.php?mode=my', ''); t('LOG: coworker no badge', x.log.n === '', JSON.stringify(x.log));
  // open from My Requests by clicking the row
  let s = await open('req', 'ceo_approvals.php?mode=my');
  await s.p.locator('td a.ap-tno[href*="id=2"]').first().click(); await s.p.waitForLoadState('load'); await sleep(4000);
  x = await read(s.p); t('click LGT-002 in My Requests: badge 3 -> 2', x.ceo.n === '2', JSON.stringify(x.ceo)); await s.c.close();
  // receiving section presses Done on the real page
  s = await open('bill', 'ceo_approvals.php?mode=view&id=1');
  await s.p.locator('form:has(input[name="action"][value="done"]) button[type="submit"], form:has(input[name="action"][value="done"]) button:not([type])').first().click();
  await sleep(5000);
  x = await read(s.p); t('after Done: doer has no badge', x.ceo.n === '', JSON.stringify(x.ceo)); await s.c.close();
  await check('after Done', 'bill', 'ceo_approvals.php?mode=involved', '');
  await check('after Done', 'req', 'ceo_approvals.php?mode=my', '2');
  await check('after Done', 'mate', 'ceo_approvals.php?mode=my', '');
  await check('after Done', 'mgr', 'ceo_approvals.php?mode=my', '1');
  s = await open('req', 'ceo_approvals.php?mode=view&id=1'); x = await read(s.p); t('requester opens the done request: badge 2 -> 1', x.ceo.n === '1', JSON.stringify(x.ceo)); await s.c.close();
  s = await open('mgr', 'ceo_approvals.php?mode=view&id=3'); x = await read(s.p); t('manager opens the returned request: badge gone', x.ceo.n === '', JSON.stringify(x.ceo)); await s.c.close();
  s = await open('mate', 'ceo_approvals.php?mode=my'); await s.p.screenshot({ path: TMP + '/badge_mate.png' }); await s.c.close();
  s = await open('mgr', 'ceo_approvals.php?mode=my', { width: 390, height: 844 }); await s.p.screenshot({ path: TMP + '/badge_mgr_m.png' }); await s.c.close();
  s = await open('hrm', 'ceo_approvals.php?mode=my'); await s.p.screenshot({ path: TMP + '/badge_hrm.png' }); await s.c.close();
  t('no JS errors / PHP warnings', !errs.length, errs.slice(0, 3).join(' | '));
} catch (e) { t('script ran', false, String(e).slice(0, 300)); }
finally {
  await browser.close(); try { srv.kill(); } catch {} await sleep(500); dropDb(db);
  console.log(res.filter(Boolean).length + ' passed, ' + res.filter(v => !v).length + ' failed');
}
