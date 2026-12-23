// My Calendar click-through on a throwaway DB (real pages, fake login). Run: node tasks/my-calendar/e2e.mjs <screenshot dir>
import { chromium, SESSIONS, BASE, startServer, dropDb, sql, sleep, setupDb } from 'file:///C:/Users/John%20Joshua/Desktop/ORDESK-Vault/tools/tutorial-recorder/lib.mjs';
import { execSync } from 'child_process';
import fs from 'fs';

const shots = process.argv[2];
const REPO = 'C:/xampp/htdocs/monitoring_system';
const her = { user_id: 9101, email: 'mp@ui.test', full_name: 'Demo Manager', role: 'MANAGER', department: 'MANPOWER PLANNING', branch: '' };
Object.keys(SESSIONS).forEach((k) => delete SESSIONS[k]);
Object.assign(SESSIONS, {
  mp: her,
  acting: { ...her, ordesk_admin_actor: { user_id: 1, full_name: 'System Admin', email: 'admin@ui.test', role: 'ADMIN' }, ordesk_admin_mode: 'ACCESS' },
  other: { ...her, user_id: 9102, email: 'mp2@ui.test', full_name: 'Second Manager' },
  audit: { user_id: 9103, email: 'audit@ui.test', full_name: 'Audit Staff', role: 'STAFF', department: 'AUDIT', branch: '' },
});
const users = Object.values(SESSIONS).filter((s, i, a) => a.findIndex((x) => x.user_id === s.user_id) === i)
  .map((s) => `(${s.user_id},'${s.full_name}','${s.email}','','${s.role}','${s.department}','ACTIVE','')`).join(',');
const ev = (title, date, start, end, place, rule = 'NONE', remind = 'NULL', uid = 9101) =>
  `(${uid},'${title}','${date}','${start}','${end}','${place}','${rule}',${remind},'2026-12-01 08:00:00')`;
const db = setupDb(fs.readFileSync(REPO + '/migrations/V2_1080_my_calendar.sql', 'utf8') +
  `\nINSERT INTO users (id,full_name,email,password_hash,role,department,status,branch) VALUES ${users},(1,'System Admin','admin@ui.test','','ADMIN','ADMIN','ACTIVE','');
INSERT INTO my_calendar_events (user_id,title,event_date,start_time,end_time,location,repeat_rule,remind_minutes,created_at) VALUES
${[ev('Weekly sync', '2026-12-07', '09:00', '10:00', 'Meeting Room A', 'WEEKLY', 10), ev('Budget talk', '2026-12-09', '14:00', '15:00', 'Office'),
    ev('Interviews', '2026-12-16', '10:00', '12:00', 'Meeting Room A', 'NONE', 1440), ev('Manpower weekly sync', '2026-12-22', '09:00', '10:00', 'Meeting Room A'), ev('Section heads check-in', '2026-12-22', '13:30', '14:00', 'Online', 'NONE', 10),
    ev('Hiring plan review', '2026-12-22', '16:00', '17:00', 'Office', 'NONE', 30), ev('Year-end plan', '2026-12-29', '15:00', '16:00', 'Office')].join(',\n')};`);

const results = [];
// The Home / Today checks seed the real today (Manila), so this file keeps passing on later days.
const TODAY = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila' }).format(new Date());
const t = (n, ok, d = '') => { results.push(ok); console.log((ok ? 'PASS  ' : 'FAIL  ') + n + (ok ? '' : '  [' + d + ']')); };
const q = (s) => sql(db, s).trim();
const srv = startServer(db);
let browser;
const errors = [];
try {
  await sleep(2000);
  browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
  const open = async (role, vp = { width: 1440, height: 1100 }) => {
    const c = await browser.newContext({ viewport: vp });
    await c.addCookies([{ name: 'uir_as', value: role, url: BASE }]);
    // php -S is single threaded: the bell's 28 s live stream would block every other request.
    await c.route(/live_notifications\.php\?.*stream=1/, (r) => r.abort());
    const p = await c.newPage();
    p.on('pageerror', (e) => errors.push(role + ': ' + e.message));
    return p;
  };
  const go = async (p, url) => {
    const r = await p.goto(BASE + url, { waitUntil: 'load' });
    const html = await p.content();
    if (/<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>|Uncaught /.test(html)) errors.push(url + ': PHP message');
    return r.status();
  };
  const submit = (p, sel) => Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click(sel)]);
  const text = (p, sel) => p.locator(sel).allInnerTexts().then((a) => a.join(' | '));
  const day = (d) => `.month2 a[aria-label^="${d},"]`;
  const fill = async (p, o) => {
    for (const [k, v] of Object.entries(o)) {
      const el = p.locator(`#mcForm [name="${k}"]`);
      if (k === 'repeat_rule' || k === 'remind_minutes') await el.selectOption(v); else await el.fill(v);
    }
  };

  const p = await open('mp');
  t('page opens for her', (await go(p, 'my_calendar.php?m=2026-12&d=2026-12-16')) === 200);
  const nav = await text(p, '.sidebar a .nav-text');
  t('sidebar: My Calendar right under Home', /Home \| My Calendar \|/.test(nav), nav.slice(0, 120));
  t('day panel shows Dec 16 with Edit/Delete', /Interviews[\s\S]*Reminder 1 day/.test(await text(p, '#mcDay')) && (await p.locator('#mcDay .mc-actions > .btn, #mcDay .mc-actions summary').count()) === 2);
  t('two chips then "+1 more" on the 22nd', /\+1 more/.test(await text(p, day('December 22'))));
  await p.screenshot({ path: shots + '/desktop-month.png' });

  // add
  await submit(p, '.mc-add');
  t('form replaces Today and day panels, mini stays', (await p.locator('#mcForm').count()) === 1 && (await p.locator('#mcDay').count()) === 0 && (await p.locator('.mini').count()) === 1);
  t('date prefilled from the selected day', (await p.inputValue('#mcForm [name=event_date]')) === '2026-12-16');
  await p.screenshot({ path: shots + '/desktop-form.png' });
  await fill(p, { title: 'Onboarding <b>x</b>', start_time: '15:00', end_time: '14:00', location: 'Room B' });
  await submit(p, '#mcForm button[type=submit]');
  t('bad end time: message, typed values kept', /end time must be after/.test(await text(p, '.alert.error')) && (await p.inputValue('#mcForm [name=title]')) === 'Onboarding <b>x</b>' && (await p.inputValue('#mcForm [name=location]')) === 'Room B');
  await fill(p, { end_time: '16:00' });
  await submit(p, '#mcForm button[type=submit]');
  t('saved, flash, shown escaped on its day', /Event saved/.test(await text(p, '.alert.success')) && (await text(p, '#mcDay')).includes('Onboarding <b>x</b>'), await text(p, '#mcDay'));

  // edit
  const card = p.locator('#mcDay .mc-card', { hasText: 'Onboarding' });
  await Promise.all([p.waitForNavigation(), card.locator('a', { hasText: 'Edit' }).click()]);
  t('edit form prefilled', (await p.inputValue('#mcForm [name=start_time]')) === '15:00' && (await p.inputValue('#mcForm [name=remind_minutes]')) === '10');
  await fill(p, { title: 'Onboarding day', remind_minutes: '' });
  await submit(p, '#mcForm button[type=submit]');
  t('edit saved', q("SELECT title, IFNULL(remind_minutes,'none') FROM my_calendar_events WHERE title LIKE 'Onboarding%'") === 'Onboarding day\tnone');
  await submit(p, '#mcDay a:has-text("+ Add event")');
  await submit(p, '#mcForm a:has-text("Cancel")');
  t('cancel returns to the day', (await p.locator('#mcForm').count()) === 0 && (await p.locator('#mcDay').count()) === 1);

  // delete: open and close first, then confirm
  const del = p.locator('#mcDay .mc-card', { hasText: 'Onboarding' });
  await del.locator('summary').click();
  await del.locator('summary').click();
  t('closing the confirm deletes nothing', q("SELECT COUNT(*) FROM my_calendar_events WHERE title='Onboarding day'") === '1');
  await del.locator('summary').click();
  await Promise.all([p.waitForNavigation(), del.locator('button.mc-danger').click()]);
  t('delete is permanent', /Event deleted/.test(await text(p, '.alert.success')) && q("SELECT COUNT(*) FROM my_calendar_events WHERE title='Onboarding day'") === '0');

  // edit from a later occurrence keeps the series start
  await go(p, 'my_calendar.php?m=2026-12&d=2026-12-28');
  await Promise.all([p.waitForNavigation(), p.locator('#mcDay a', { hasText: 'Edit' }).click()]);
  t('series edit shows the first date + note', (await p.inputValue('#mcForm [name=event_date]')) === '2026-12-07' && /every date in this series/.test(await text(p, '#mcForm')));
  await submit(p, '#mcForm button[type=submit]');
  t('series still starts Dec 7 after saving', q("SELECT event_date FROM my_calendar_events WHERE title='Weekly sync'") === '2026-12-07');

  // year crossing, week, agenda
  await go(p, 'my_calendar.php?m=2026-12');
  await submit(p, '.toolbar a[aria-label=Next]');
  t('January 2027 shows the weekly series', /January 2027/.test(await text(p, '.toolbar h2')) && /Weekly sync/.test(await text(p, day('January 4'))));
  await submit(p, '.toolbar a[aria-label=Previous]');
  await submit(p, '.seg a:has-text("Week")');
  await go(p, 'my_calendar.php?view=week&m=2026-12&d=2026-12-30');
  t('week crosses the year', /Week of Dec 27, 2026/.test(await text(p, '.toolbar h2')) && (await p.locator('.week .wcol').count()) === 7);
  await go(p, 'my_calendar.php?view=week&m=2026-12&d=2026-12-22');
  await p.screenshot({ path: shots + '/desktop-week.png' });
  q("INSERT INTO my_calendar_events (user_id,title,event_date,start_time,end_time,repeat_rule) VALUES (9101,'Standup','2027-02-01','08:00','08:15','DAILY')");
  await go(p, 'my_calendar.php?view=agenda&m=2027-02');
  t('agenda: 20 per page', (await p.locator('.agenda .mc-card').count()) === 20 && /Page 1 of 2/.test(await text(p, '.mc-pages')));
  await submit(p, '.mc-pages a:has-text("Next")');
  t('agenda page 2', (await p.locator('.agenda .mc-card').count()) > 0 && /Page 2 of 2/.test(await text(p, '.mc-pages')));
  await p.screenshot({ path: shots + '/desktop-agenda.png' });
  q("DELETE FROM my_calendar_events WHERE title='Standup'");

  // Home
  t('Home loads', (await go(p, 'dashboard.php')) === 200);
  q("DELETE FROM my_calendar_events WHERE event_date='" + TODAY + "' AND repeat_rule='NONE'");
  for (const [n, a, b, c] of [['Manpower weekly sync', '09:00', '10:00', 'Meeting Room A'], ['Section heads check-in', '13:30', '14:00', 'Online'], ['Hiring plan review', '16:00', '17:00', 'Office']]) q(`INSERT INTO my_calendar_events (user_id,title,event_date,start_time,end_time,location,created_at) VALUES (9101,'${n}','${TODAY}','${a}','${b}','${c}','2026-12-01 08:00:00')`);
  await go(p, 'dashboard.php');
  t("Home card: today's three meetings", /3 meetings/.test(await text(p, '.mc-home')) && (await p.locator('.mc-home li').count()) === 3, await text(p, '.mc-home'));
  await p.screenshot({ path: shots + '/desktop-home.png' });

  // acting admin and other accounts
  const a = await open('acting');
  await go(a, 'my_calendar.php?m=2026-12&d=2026-12-22');
  t('System Admin acting as her sees her events', /Hiring plan review/.test(await text(a, '#mcDay')));
  const o = await open('other');
  await go(o, 'my_calendar.php?m=2026-12&d=2026-12-22');
  t('another manager sees none of them', !/Hiring|Weekly sync/.test(await text(o, '.mk')));
  const theirs = q("SELECT id FROM my_calendar_events WHERE title='Hiring plan review'");
  const token = await o.evaluate(() => document.querySelector('#ordeskLiveNotifications').dataset.csrf);
  await o.request.post(BASE + 'my_calendar.php', { form: { csrf_token: token, action: 'delete', id: theirs } });
  t('cannot delete her event by id', q(`SELECT COUNT(*) FROM my_calendar_events WHERE id=${theirs}`) === '1');
  t('POST without token is 403', (await p.request.post(BASE + 'my_calendar.php', { form: { action: 'delete', id: theirs } })).status() === 403);
  const s = await open('audit');
  t('audit staff: page is 403', (await go(s, 'my_calendar.php')) === 403);
  await go(s, 'dashboard.php');
  t('audit staff: no card, no link', (await s.locator('.mc-home').count()) === 0 && (await s.locator('a[href^="my_calendar.php"]').count()) === 0);

  // bell: a meeting starting in 5 minutes
  q("INSERT INTO my_calendar_events (user_id,title,event_date,start_time,end_time,location,remind_minutes) VALUES (9101,'Bell test',DATE(NOW() + INTERVAL 5 MINUTE),TIME(NOW() + INTERVAL 5 MINUTE),'23:59:59','Online',10)");
  const bell = async (page) => (await (await page.request.get(BASE + 'live_notifications.php')).json()).snapshot.items.filter((i) => i.module === 'MY_CALENDAR');
  let items = await bell(p);
  t('bell has the reminder', items.some((i) => /Bell test · in [45] minutes/.test(i.title) && i.actionable), JSON.stringify(items.map((i) => i.title)));
  t('other manager gets no reminder', (await bell(o)).length === 0);
  q("INSERT INTO ordesk_user_module_permissions (user_id,module_key,access_level) VALUES (9101,'BILLING','NONE')");
  t('still there with custom module access', (await bell(p)).some((i) => i.kind === 'MYCAL_REMIND'));
  q('DELETE FROM ordesk_user_module_permissions WHERE user_id=9101');

  // bell open: agenda (one line per meeting) + reminder; reading the agenda lowers the number
  await go(p, 'dashboard.php');
  await p.click('[data-live-bell]');
  await sleep(2500);
  const agendaMsg = p.locator('.ordesk-live-card', { hasText: "Today's agenda" }).locator('.ordesk-live-card-message');
  t('bell panel: agenda on separate lines', (await agendaMsg.count()) === 1 && (await agendaMsg.innerText()).split('\n').length >= 2);
  t('bell panel: chip reads My Calendar', (await p.locator('.ordesk-live-module', { hasText: 'My Calendar' }).count()) === 2);
  await p.screenshot({ path: shots + '/bell-open.png' });
  const count = () => p.evaluate(() => { const b = document.querySelector('#ordeskLiveNotifications span[data-live-badge]'); return b.hidden ? 0 : Number(b.textContent); });
  const before = await count();
  const agenda = (await bell(p)).find((i) => i.kind === 'MYCAL_AGENDA');
  await p.request.post(BASE + 'live_notifications.php', { form: { csrf_token: await p.evaluate(() => document.querySelector('#ordeskLiveNotifications').dataset.csrf), action: 'mark_read', 'event_keys[]': agenda.event_key } });
  await go(p, 'dashboard.php');
  await sleep(2500);
  t('bell number drops after the agenda is read', (await count()) === before - 1, before + ' -> ' + (await count()));

  // push worker: same include chain as push_worker.php, fake sender
  const tick = `<?php putenv('ORDESK_DB_NAME=${db}'); require '${REPO}/helpers/push_notifications.php'; require '${REPO}/config/database.php'; require '${REPO}/helpers/live_notifications.php';
ordesk_push_ensure_schema($conn);
mysqli_query($conn, "INSERT INTO ordesk_push_subscriptions (user_id,endpoint,endpoint_hash,p256dh,auth_key) VALUES (9101,'https://x.test/1',SHA2('1',256),'p','a')");
mysqli_query($conn, "INSERT INTO ordesk_push_outbox (user_id,event_key,title,body,url,silent) VALUES (9101,'BASELINE','','','',1)");
$sent = 0; $send = function () use (&$sent) { $sent++; return 201; };
ordesk_push_tick($conn, $send); ordesk_push_tick($conn, $send);
$r = mysqli_query($conn, "SELECT title,body,url FROM ordesk_push_outbox WHERE url LIKE 'my_calendar.php%event=%'");
echo json_encode(['sent' => $sent, 'rows' => mysqli_fetch_all($r, MYSQLI_ASSOC)]);`;
  fs.writeFileSync(shots + '/tick.php', tick);
  const out = execSync(`C:/xampp/php/php.exe "${shots}/tick.php"`).toString();
  const push = JSON.parse(out.slice(out.indexOf('{')));
  t('push: one notice, sent once over two ticks', push.sent === 1 && push.rows.length === 1 && /Bell test · in \d+ minutes?/.test(push.rows[0].title) && /· Online$/.test(push.rows[0].body), out);

  // phone
  const m = await open('mp', { width: 390, height: 844 });
  await go(m, 'my_calendar.php?m=2026-12');
  t('phone: no sideways scroll', await m.evaluate(() => document.documentElement.scrollWidth <= 390 && [...document.querySelectorAll('.month2 > *')].every((e) => e.getBoundingClientRect().right <= 390)));
  t('phone: counts instead of chips', (await m.locator(day('December 22') + ' .mc-count').isVisible()) && !(await m.locator(day('December 22') + ' .ev').first().isVisible()));
  await m.screenshot({ path: shots + '/phone-month.png', fullPage: true });
  await Promise.all([m.waitForNavigation(), m.locator(day('December 16')).click()]);
  await sleep(400);
  t('phone: tapping a day brings its panel into view', await m.evaluate(() => { const r = document.querySelector('#mcDay').getBoundingClientRect(); return r.top < 844 && r.bottom > 0; }));
  await submit(m, '.mc-add');
  await sleep(400);
  t('phone: + Add event lands on the form, title focused', await m.evaluate(() => document.activeElement.name === 'title' && document.querySelector('#mcForm').getBoundingClientRect().top < 844));
  await m.screenshot({ path: shots + '/phone-form.png' });
  await fill(m, { title: 'Bad', start_time: '15:00', end_time: '14:00' });
  await submit(m, '#mcForm button[type=submit]');
  await sleep(400);
  t('phone: save error is on screen', await m.evaluate(() => { const r = document.querySelector('.alert.error').getBoundingClientRect(); return r.top >= 0 && r.bottom <= 844; }));
  await go(m, 'my_calendar.php?view=week&m=2026-12&d=2026-12-22');
  await submit(m, '.toolbar a[aria-label=Next]');
  await sleep(400);
  t('phone: week Next stays on the week', await m.evaluate(() => window.scrollY < 100));
  await go(m, 'dashboard.php');
  await m.locator('.mc-home').scrollIntoViewIfNeeded();
  await m.screenshot({ path: shots + '/phone-home.png' });
  t('phone Home: no sideways scroll', await m.evaluate(() => document.documentElement.scrollWidth <= 390));
  t('no JS errors or PHP messages', errors.length === 0, errors.join(' ; '));
} finally {
  if (browser) await browser.close();
  srv.kill();
  dropDb(db);
  try { fs.unlinkSync(shots + '/tick.php'); } catch {}
}
console.log(`my-calendar e2e: ${results.filter(Boolean).length} passed, ${results.filter((x) => !x).length} failed`);
process.exit(results.every(Boolean) ? 0 : 1);
