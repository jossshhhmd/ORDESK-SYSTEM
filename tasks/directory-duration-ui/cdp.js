// CDP driver for check_render.php. args: portAud portMis portAo portAct outDir
const [pa, pm, po, pc, out] = process.argv.slice(2);
const fs = require('fs'); let pass = 0, fail = 0;
const ok = (c, l) => { c ? pass++ : fail++; console.log((c ? 'PASS  ' : 'FAIL  ') + l); };
const sleep = ms => new Promise(r => setTimeout(r, ms));
setTimeout(() => { console.log('FAIL  hard timeout'); process.exit(2); }, 150000);
async function open(url, w, h) {
  const t = await (await fetch('http://127.0.0.1:9333/json/new?about:blank', { method: 'PUT' })).json();
  const ws = new WebSocket(t.webSocketDebuggerUrl); await new Promise(r => ws.onopen = r);
  let id = 0; const pend = {}, errs = [];
  ws.onmessage = m => { const d = JSON.parse(m.data);
    if (d.id && pend[d.id]) pend[d.id](d.result || d.error);
    else if (d.method === 'Runtime.exceptionThrown') errs.push('EXC ' + (d.params.exceptionDetails.exception?.description || d.params.exceptionDetails.text));
    else if (d.method === 'Runtime.consoleAPICalled' && d.params.type === 'error') errs.push('CONSOLE ' + d.params.args.map(a => a.value || a.description).join(' '));
    else if (d.method === 'Log.entryAdded' && d.params.entry.level === 'error') errs.push('LOG ' + d.params.entry.text + ' ' + (d.params.entry.url || '')); };
  const send = (method, params = {}) => new Promise(r => { const i = ++id; pend[i] = r; ws.send(JSON.stringify({ id: i, method, params })); });
  await send('Runtime.enable'); await send('Log.enable'); await send('Page.enable');
  await send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: w < 600 });
  await send('Page.navigate', { url }); for (let k = 0; k < 20; k++) { await sleep(500); const r = await send('Runtime.evaluate', { expression: "!!document.querySelector('[data-directory-tenure] [data-tenure-list] table')", returnByValue: true }); if (r.result && r.result.value) break; }
  const ev = async e => { const r = await send('Runtime.evaluate', { expression: e, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) return 'EVALERR ' + (r.exceptionDetails.exception?.description || r.exceptionDetails.text); return r.result?.value; };
  const shot = async (name, clip) => { const r = await send('Page.captureScreenshot', { format: 'png', ...(clip ? { clip: { ...clip, scale: 1 }, captureBeyondViewport: true } : {}) }); fs.writeFileSync(out + '/' + name, Buffer.from(r.data, 'base64')); };
  return { ev, shot, errs, send, close: async () => { ws.close(); await fetch('http://127.0.0.1:9333/json/close/' + t.id); } };
}
const P = '[data-directory-tenure]';
const q = s => `document.querySelector(${JSON.stringify(P + ' ' + s)})`;
const clickText = (txt, scope = P) => `(()=>{const b=[...document.querySelector(${JSON.stringify(scope)}).querySelectorAll('button,summary,label')].find(x=>x.textContent.trim().startsWith(${JSON.stringify(txt)})&&x.offsetParent!==null);if(!b)return false;b.click();return true;})()`;
const metrics = `(()=>{const p=document.querySelector('${P}'),r=p.getBoundingClientRect();let worst=0,bad=[];p.querySelectorAll('*').forEach(e=>{if(e.closest('[hidden]')||e.closest('details:not([open]) > :not(summary)')||!e.offsetParent&&getComputedStyle(e).position!=='fixed')return;const b=e.getBoundingClientRect();if(b.width&&b.right>r.right+1&&!e.closest('svg')){worst=Math.max(worst,b.right-r.right);if(bad.length<4)bad.push(e.tagName+'.'+String(e.className).slice(0,30)+' '+Math.round(b.right-r.right));}});
 return {docOverflow:document.documentElement.scrollWidth-innerWidth,cardRight:Math.round(r.right),worst:Math.round(worst),bad,hscrollInCard:[...p.querySelectorAll('*')].filter(e=>!e.closest('details:not([open]) > :not(summary)')&&e.scrollWidth>e.clientWidth+1&&['auto','scroll'].includes(getComputedStyle(e).overflowX)).map(e=>e.className).slice(0,3)}})()`;
(async () => {
  // ===== Scenario 1: desktop 1280, Audit TC =====
  const d = await open(`http://127.0.0.1:${pa}/audit_directory.php`, 1280, 900);
  console.log('== S1 desktop 1280 audit ==');
  ok(await d.ev(`!!${q('[data-tenure-list] table')}`) === true, 'details table rendered');
  const base = await d.ev(`(()=>{const hs=[...document.querySelectorAll('${P} .panel-head .cov-head-actions > *')].map(e=>{const s=e.querySelector('summary')||e;const b=s.getBoundingClientRect();return [s.textContent.trim(),Math.round(b.width),Math.round(b.height)]});
    return {hs,ths:[...document.querySelectorAll('${P} [data-tenure-list] th')].map(t=>t.textContent.trim()),chips:${q('.adir-tenure-tools')}?.hidden,caption:${q('[data-tenure-caption]')}.textContent,tiles:[...document.querySelectorAll('${P} .adir-ti-tile')].map(t=>t.innerText.replace(/\\n/g,' | ')),tilesW:[...document.querySelectorAll('${P} .adir-ti-tile')].map(t=>Math.round(t.getBoundingClientRect().width)),
    bar:[...document.querySelectorAll('${P} .adir-tenure-strip button, ${P} .adir-tenure-strip select, ${P} .adir-tenure-strip input, ${P} [data-tenure-periods] button,${P} [data-tenure-periods] select')].filter(e=>e.offsetParent).map(e=>(e.textContent||e.value||e.placeholder).trim().slice(0,26)),
    labelFloat:!!document.querySelector('${P} [data-tenure-bar-end] label'), pagesize:${q('[data-tenure-pagesize]')}.value}})()`);
  console.log('INFO ' + JSON.stringify(base));
  ok(base.hs.length === 2 && base.hs[0][1] === base.hs[1][1] && base.hs[0][2] === base.hs[1][2], 'header buttons same size ' + JSON.stringify(base.hs));
  ok(JSON.stringify(base.ths) === JSON.stringify(['Employee', 'Position', 'Date hired', 'Employment duration', 'Status']), '5 detail columns: ' + base.ths.join(','));
  ok(base.chips === true, 'chips row hidden by default');
  ok(/^\d+ employees \u00b7 Monthly/.test(base.caption), 'caption: ' + base.caption);
  ok(base.tilesW.length === 3 && Math.max(...base.tilesW) - Math.min(...base.tilesW) <= 2, '3 equal KPI tiles ' + base.tilesW);
  ok(base.tiles.slice(0, 2).every(t => /\u2248/.test(t)), 'avg/median tiles have \u2248 line');
  console.log('INFO control bar items: ' + JSON.stringify(base.bar));
  let m = await d.ev(metrics); console.log('INFO metrics ' + JSON.stringify(m));
  ok(m.docOverflow <= 0 && m.worst <= 1 && !m.hscrollInCard.length, 'no horizontal overflow, last column inside card');
  ok(await d.ev(`document.querySelectorAll('${P} th').length>0 && [...document.querySelectorAll('${P} [data-tenure-list] th')].every(t=>!/Periods|As-of/i.test(t.textContent))`), 'no Periods/As-of columns on screen');
  await d.ev("document.querySelector('[data-tenure-list]').scrollIntoView({block:'center'})"); await sleep(400); await d.shot('desktop.png');
  // chart types
  for (const t of ['bar', 'line', 'horizontal', 'table']) {
    await d.ev(`(()=>{const o=document.querySelector('${P} .adir-tenure-options');o.open=true;const s=o.querySelector('[data-tsel="type"]');s.value=${JSON.stringify(t)};s.dispatchEvent(new Event('change',{bubbles:true}));})()`); await sleep(500);
    const r = await d.ev(`(()=>{const c=${q('[data-tenure-chart]')};return {svg:!!c.querySelector('svg'),rows:c.querySelectorAll('.cov-row').length,tbl:!!c.querySelector('table'),h:Math.round(c.getBoundingClientRect().height),ov:document.documentElement.scrollWidth-innerWidth}})()`);
    ok((t === 'table' ? r.tbl : t === 'horizontal' ? r.rows > 0 : r.svg) && r.h > 40 && r.ov <= 0, `chart type ${t} renders ` + JSON.stringify(r));
  }
  await d.ev(`(()=>{const o=document.querySelector('${P} .adir-tenure-options');const s=o.querySelector('[data-tsel="type"]');s.value='bar';s.dispatchEvent(new Event('change',{bubbles:true}));o.open=false;})()`);
  // quarterly / yearly
  for (const mode of ['Quarterly', 'Yearly', 'Monthly']) {
    const c = await d.ev(clickText(mode, P + ' [data-tenure-periods]')); await sleep(500);
    const cap = await d.ev(`${q('[data-tenure-caption]')}.textContent`);
    ok(c && new RegExp(mode).test(cap), `${mode} switch -> caption "${cap}"`);
  }
  // periods
  await d.ev(clickText('Periods', P)); await sleep(300);
  const pp = await d.ev(`(()=>{const x=document.getElementById('adirTenurePeriods');return {hidden:x.hidden,boxes:x.querySelectorAll('input[type=checkbox]').length,btns:[...x.querySelectorAll('button')].map(b=>b.textContent.trim()),btn:document.querySelector('[data-tenure-periods-toggle]')?.textContent.trim()}})()`);
  console.log('INFO periods panel ' + JSON.stringify(pp));
  ok(pp.hidden === false && pp.boxes > 3 && pp.btns.some(b => /All/.test(b)) && pp.btns.some(b => /Clear/.test(b)), 'Periods panel opens inline with All/Clear + checklist');
  const before = pp.btn;
  await d.ev(`(()=>{const x=document.getElementById('adirTenurePeriods');const b=[...x.querySelectorAll('input[type=checkbox]')];b.slice(0,3).forEach(i=>i.click());})()`); await sleep(500);
  const after = await d.ev(`({btn:document.querySelector('[data-tenure-periods-toggle]')?.textContent.trim(),cap:${q('[data-tenure-dcaption]')}.textContent,chip:!!${q('.adir-tn-chip')},list:!!${q('[data-tenure-list] table')}})`);
  ok(/of/.test(after.btn) && after.btn !== before && after.chip, `fewer periods -> "${after.btn}" + caption chip: ${after.cap}`);
  await d.shot('panels.png');
  await d.ev(clickText('All', '#adirTenurePeriods')); await sleep(300); await d.ev(clickText('Periods', P));
  // filters
  await d.ev(clickText('Filters', P)); await sleep(200);
  ok(await d.ev(`!document.getElementById('adirTenureFilters').hidden`), 'Filters panel opens inline');
  await d.ev(`(()=>{const s=${q('[data-tenure-filters] [data-tenure-setting="status"]')};s.value='LEFT';s.dispatchEvent(new Event('input',{bubbles:true}));})()`); await sleep(600);
  let f = await d.ev(`({badge:${q('[data-tenure-filter-count]')}.hidden?'':${q('[data-tenure-filter-count]')}.textContent,chips:[...document.querySelectorAll('${P} [data-tenure-chip]')].map(c=>c.textContent.trim()),vis:!${q('.adir-tenure-tools')}.hidden,rows:document.querySelectorAll('${P} [data-tenure-list] tbody tr').length,pills:[...document.querySelectorAll('${P} .adir-tn-pill')].map(p=>p.textContent),ended:[...document.querySelectorAll('${P} .adir-tn-table small')].filter(s=>/Ended/.test(s.textContent)).length,cap:${q('[data-tenure-caption]')}.textContent})`);
  console.log('INFO status=LEFT ' + JSON.stringify(f));
  ok(f.badge === '1' && f.chips.length === 1 && f.vis && f.pills.every(p => /Resigned|AWOL|Terminated/.test(p)) && f.rows > 0, 'Status=Left -> badge 1 + chip + only left rows');
  ok(f.ended >= f.rows, 'Left rows show end date ("Ended ..."): ' + f.ended + '/' + f.rows);
  await d.ev(`${q('[data-tenure-chip]')}.click()`); await sleep(500);
  f = await d.ev(`({vis:!${q('.adir-tenure-tools')}.hidden,badge:${q('[data-tenure-filter-count]')}.hidden})`);
  ok(f.vis === false && f.badge === true, 'chip removes filter, chips row hidden again');
  await d.ev(`(()=>{const s=${q('[data-tenure-filters] [data-tenure-setting="status"]')};s.value='LEFT';s.dispatchEvent(new Event('input',{bubbles:true}));})()`); await sleep(500);
  await d.ev(clickText('Clear all', P)); await sleep(500);
  f = await d.ev(`({vis:!${q('.adir-tenure-tools')}.hidden,val:${q('[data-tenure-filters] [data-tenure-setting="status"]')}.value})`);
  ok(f.vis === false && f.val === 'ALL', 'Clear all resets');
  // search
  const typeSearch = v => d.ev(`(()=>{const i=${q('[data-tenure-setting="search"]')};i.value=${JSON.stringify(v)};i.dispatchEvent(new Event('input',{bubbles:true}));})()`);
  await typeSearch('zzzznomatch'); await sleep(900);
  f = await d.ev(`({empty:!!${q('.adir-tn-empty')},reset:!!${q('.adir-tn-empty [data-tenure-reset-filters]')},chip:[...document.querySelectorAll('${P} [data-tenure-chip]')].map(c=>c.textContent.trim()),badge:${q('[data-tenure-filter-count]')}.hidden})`);
  ok(f.empty && f.reset && f.chip.length === 1 && f.badge === true, 'search no-match -> empty state + Reset filters, search chip (badge excludes search): ' + JSON.stringify(f));
  await d.ev(`${q('.adir-tn-empty [data-tenure-reset-filters]')}.click()`); await sleep(500);
  f = await d.ev(`({v:${q('[data-tenure-setting="search"]')}.value,rows:document.querySelectorAll('${P} [data-tenure-list] tbody tr').length})`);
  ok(f.v === '' && f.rows === 10, 'Reset filters clears search input, 10 rows back ' + JSON.stringify(f));
  // paging
  f = await d.ev(`({pager:${q('.adir-tn-pager')}?.textContent.replace(/\\s+/g,' ')})`); console.log('INFO pager ' + f.pager);
  await d.ev(`${q('[data-tenure-page="1"]')}.click()`); await sleep(300);
  f = await d.ev(`({rows:document.querySelectorAll('${P} [data-tenure-list] tbody tr').length,pager:${q('.adir-tn-pager')}?.textContent.replace(/\\s+/g,' ')})`);
  ok(f.rows === 2, 'page 2 of 12 employees shows 2 rows: ' + JSON.stringify(f));
  await d.ev(`(()=>{const s=${q('[data-tenure-pagesize]')};s.value='25';s.dispatchEvent(new Event('change',{bubbles:true}));})()`); await sleep(300);
  f = await d.ev(`({rows:document.querySelectorAll('${P} [data-tenure-list] tbody tr').length,pager:!!${q('.adir-tn-pager')}})`);
  ok(f.rows === 12 && !f.pager, 'Show 25 -> 12 rows, no pager');
  await d.ev(`(()=>{const s=${q('[data-tenure-pagesize]')};s.value='10';s.dispatchEvent(new Event('change',{bubbles:true}));})()`); await sleep(300);
  // drawer
  const url0 = await d.ev('location.href');
  await d.ev(`${q('[data-tenure-list] tbody tr td:nth-child(3)')}.click()`); await sleep(1500);
  f = await d.ev(`({url:location.href,dr:[...document.querySelectorAll('[class*=drawer],[data-profile-drawer],dialog')].filter(e=>e.offsetParent!==null||getComputedStyle(e).position==='fixed').map(e=>e.tagName+'.'+String(e.className).slice(0,40)+' '+Math.round(e.getBoundingClientRect().width)+'x'+Math.round(e.getBoundingClientRect().height)).slice(0,4),txt:(document.querySelector('[data-profile-drawer] , .adir-profile-drawer, [class*=drawer]')||{}).innerText?.slice(0,80)})`);
  console.log('INFO drawer(row click) ' + JSON.stringify(f));
  ok(f.url === url0 && f.dr.length > 0, 'row click opens Employee Profile drawer (no navigation)');
  await d.ev(`document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))`); await sleep(500);
  await d.ev(`${q('[data-tenure-list] a[data-profile-open]')}.click()`); await sleep(1500);
  f = await d.ev(`({url:location.href,dr:[...document.querySelectorAll('[class*=drawer],[data-profile-drawer],dialog')].filter(e=>e.offsetParent!==null||getComputedStyle(e).position==='fixed').length})`);
  ok(f.url === url0 && f.dr > 0, 'name click opens drawer');
  // long-name wrap check
  m = await d.ev(metrics); ok(m.docOverflow <= 0 && m.worst <= 1, 'still no overflow after interactions ' + JSON.stringify(m));
  ok(d.errs.length === 0, 'desktop: no JS/console errors ' + JSON.stringify(d.errs.slice(0, 4)));
  // ===== Scenario 3 parts: CSV + report mode =====
  console.log('== S3 CSV / report mode ==');
  const csvInfo = await d.ev(`(()=>{const t=${q('[data-tenure-table] table')};return {cols:[...t.querySelectorAll('thead th')].map(x=>x.textContent.trim()),snap:JSON.parse(t.dataset.ordeskTableSnapshot).columns.map(c=>c.label),scope:${q('[data-tenure-summary]')}.textContent,visScope:getComputedStyle(${q('[data-tenure-summary]')}).display,visTable:getComputedStyle(${q('[data-tenure-table]')}).display,tfoot:!!t.querySelector('tfoot')}})()`);
  console.log('INFO ' + JSON.stringify(csvInfo));
  const expect = ['Employee Code', 'Employee Name', 'Position', 'Periods', 'As-of Date', 'Date Hired', 'Employment End Date', 'Employment Duration', 'Employment Status'];
  ok(JSON.stringify(csvInfo.snap) === JSON.stringify(expect) || JSON.stringify(csvInfo.snap) === JSON.stringify([...expect.slice(0, 6), 'Service Period Start', ...expect.slice(6)]), 'CSV snapshot columns = old set (+Filters appended by builder): ' + csvInfo.snap.join(','));
  ok(csvInfo.visScope === 'none' && csvInfo.visTable === 'none', 'screen hides scope text + full table (display ' + csvInfo.visScope + '/' + csvInfo.visTable + ')');
  d.close();
  // ===== Scenario 2: mobile 390 =====
  console.log('== S2 mobile 390 audit ==');
  const mo = await open(`http://127.0.0.1:${pa}/audit_directory.php`, 390, 844);
  m = await mo.ev(metrics); console.log('INFO ' + JSON.stringify(m));
  ok(m.docOverflow <= 0 && m.worst <= 1 && !m.hscrollInCard.length, 'mobile: no horizontal overflow');
  await mo.ev(clickText('Filters', P)); await mo.ev(clickText('Periods', P)); await sleep(300);
  const tg = await mo.ev(`(()=>{const small=[];document.querySelectorAll('${P} button,${P} summary,${P} select,${P} input[type=search],${P} a[data-profile-open],${P} input[type=checkbox]').forEach(e=>{if(e.closest('[hidden]')||e.closest('details:not([open]) > :not(summary)')||!e.offsetParent)return;const b=(e.closest('label')&&e.type==='checkbox'?e.closest('label'):e).getBoundingClientRect();if(b.height<43.5||b.width<43.5)small.push((e.textContent||e.dataset.tenureSetting||e.type||'').trim().slice(0,22)+' '+Math.round(b.width)+'x'+Math.round(b.height))});
    const ths=[...document.querySelectorAll('${P} [data-tenure-list] thead')].map(t=>getComputedStyle(t).display);const tr=document.querySelector('${P} [data-tenure-list] tbody tr');return {small:small.slice(0,14),n:small.length,thead:ths,trDisplay:tr&&getComputedStyle(tr).display,labels:tr&&tr.querySelectorAll('td[data-label]').length,tiles:[...document.querySelectorAll('${P} .adir-ti-tile')].map(t=>Math.round(t.getBoundingClientRect().width))}})()`);
  console.log('INFO ' + JSON.stringify(tg));
  ok(tg.n === 0, 'mobile: all targets >=44px (' + tg.n + ' small: ' + tg.small.join('; ') + ')');
  ok(tg.thead[0] === 'none' || tg.trDisplay !== 'table-row', 'mobile: rows rendered as cards (thead ' + tg.thead + ', tr ' + tg.trDisplay + ')');
  m = await mo.ev(metrics); ok(m.docOverflow <= 0 && m.worst <= 1, 'mobile overflow with panels open ' + JSON.stringify(m));
  await mo.ev("document.querySelector('[data-directory-tenure] .panel-head').scrollIntoView()"); await sleep(400); await mo.shot('mobile.png');
  ok(mo.errs.length === 0, 'mobile: no JS/console errors ' + JSON.stringify(mo.errs.slice(0, 3)));
  mo.close();
  // ===== MIS / AO / acting render =====
  for (const [n, port, page] of [['MIS', pm, 'mis_directory.php'], ['AdminOffice', po, 'admin_office_directory.php'], ['Acting-as-Audit-TC', pc, 'audit_directory.php']]) {
    const x = await open(`http://127.0.0.1:${port}/${page}`, 1280, 900);
    const r = await x.ev(`({rows:document.querySelectorAll('${P} [data-tenure-list] tbody tr').length,cap:${q('[data-tenure-caption]')}?.textContent,tiles:document.querySelectorAll('${P} .adir-ti-tile').length,ov:document.documentElement.scrollWidth-innerWidth})`);
    ok(r.rows === 10 && r.tiles === 3 && r.ov <= 0 && x.errs.length === 0, `${n}: card renders (${JSON.stringify(r)}) errs ${JSON.stringify(x.errs.slice(0, 2))}`);
    x.close();
  }
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(0);
})().catch(e => { console.log('FAIL  driver exception ' + e.stack); process.exit(1); });

