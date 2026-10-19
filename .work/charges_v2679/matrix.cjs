const fs=require('fs'),assert=require('assert/strict');
const {chromium}=require('C:/Users/John Joshua/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
const page=await browser.newPage({viewport:{width:1500,height:1000}}),results=[];
const cases=[['default',''],['single','quarters=1'],['multi','quarters=1,3'],['four','quarters=1,2,3,4'],['records','quarters=2,4&metric=records&sort=ascending'],['both','quarters=1,2,3,4&metric=both&years=two'],['line','type=line&size=8'],['horizontal','type=horizontal&size=8'],['table','type=table&size=8'],['large','size=45&quarters=1,2,3,4&years=two'],['empty','size=0'],['long','long=1&size=3'],['monthly','period=monthly&size=4']];
for(const [name,query] of cases){
 await page.goto('http://localhost/monitoring_system/.work/charges_v2679/fixture.html?ordesk_ro=1&'+query);
 await page.waitForFunction(()=>window.ORDESKChargesAuditReports&&document.querySelector('[data-cov-applied-settings]'));
 const result=await page.evaluate(()=>{
  const root=document.querySelector('[data-ordesk-report-root]'),engine=window.ORDESKChargesAuditReports,context=JSON.parse(root.dataset.reportContext);
  const settings=engine.overviewSettings(root),snapshot=engine.snapshot(root,context,settings),s=snapshot.auditParts.find(p=>p.key==='branch'),block=snapshot.blocks.find(b=>b.title.startsWith('All Branch'));
  const panel=root.querySelector('[data-cov-id="branches"]').closest('section'),model=JSON.parse(panel.querySelector('[data-cov-chart]').dataset.covChart);
  const choices=window.ORDESKChargesGraphChoices.resolve(model.graphChoices,settings.branch);
  const sums=Object.fromEntries(s.series.map(series=>[series.id,s.rows.reduce((total,row)=>total+(row.years[series.id]?.amount||0),0)]));
  const workbook=Object.fromEntries(s.series.map(series=>[series.id,block.rows.reduce((total,row)=>total+row['amount_'+series.id],0)]));
  const direct=model.rows.filter(row=>s.rows.some(r=>r.label===row.label));
  const shown=Object.fromEntries(s.series.map(series=>[series.id,direct.reduce((total,row)=>total+(row.years[series.id]?.amount||0),0)]));
  const old=JSON.stringify(settings.branch);const clone=structuredClone(settings.branch);clone.quarterColors['2026__1']='#aa00ee';panel.dispatchEvent(new CustomEvent('cov:report-settings',{detail:clone}));
  const replay=JSON.parse(panel.dataset.covAppliedSettings);
  return {settings:settings.branch,rows:block.rows.length,labels:block.rows.map(r=>r.label),series:s.series.map(s=>s.label),sums,workbook,shown,live:!!snapshot.live.branch?.covSettings,replay:replay.quarterColors['2026__1']==='#aa00ee',snapshotImmutable:JSON.stringify(snapshot.charts.branch)===old};
 });
 assert.deepEqual(result.sums,result.workbook,name+' workbook values');assert.deepEqual(result.sums,result.shown,name+' screen values');assert(result.live&&result.replay&&result.snapshotImmutable,name+' immutable native settings');
 if(name==='line')assert.equal(result.rows,3);if(name==='empty')assert.equal(result.rows,0);if(name==='large')assert.equal(result.rows,45);
 results.push({name,...result});console.log('PASS '+name+' rows='+result.rows+' series='+result.series.join(','));
}
await page.goto('http://localhost/monitoring_system/.work/charges_v2679/fixture.html?ordesk_ro=1&type=table&size=8');
const filtered=await page.evaluate(()=>{const root=document.querySelector('[data-ordesk-report-root]'),panel=root.querySelector('[data-cov-id="branches"]').closest('section'),engine=window.ORDESKChargesAuditReports;panel.dispatchEvent(new CustomEvent('cov:report-settings',{detail:{colFilters:{'amount|p:2026__1':{min:130}},tableSort:{key:'amount|p:2026__1',dir:'asc'}}}));const settings=engine.overviewSettings(root),s=engine.snapshot(root,JSON.parse(root.dataset.reportContext),settings);return {screen:[...panel.querySelectorAll('tbody tr')].map(r=>r.querySelector('.cov-pv-name')?.textContent),export:s.blocks.find(b=>b.title.startsWith('All Branch')).rows.map(r=>r.label),settings:settings.branch};});
assert.deepEqual(filtered.screen,filtered.export,'pivot filters and header sorting');results.push({name:'pivot column filter and header sort',...filtered});
const both=await page.evaluate(()=>{const root=document.querySelector('[data-ordesk-report-root]'),panel=root.querySelector('[data-cov-id="branches"]').closest('section'),engine=window.ORDESKChargesAuditReports;panel.dispatchEvent(new CustomEvent('cov:report-settings',{detail:{metric:'both',colFilters:{'amount|p:2026__1':{min:130}}}}));const s=engine.snapshot(root,JSON.parse(root.dataset.reportContext),engine.overviewSettings(root));return {tables:[...panel.querySelectorAll('.cov-pivot-table')].map(t=>[...t.querySelectorAll('tbody .cov-pv-name')].map(r=>r.textContent)),sheets:s.blocks.filter(b=>b.title.startsWith('All Branch')).map(b=>b.rows.map(r=>r.label))};});
assert.deepEqual(both.tables,both.sheets,'Both metric tables retain independent column filters');results.push({name:'Both table metrics with independent column filters',...both});
fs.writeFileSync(__dirname+'/matrix.json',JSON.stringify(results,null,2));await browser.close();console.log('ALL '+results.length+' passed');
})().catch(e=>{console.error(e);process.exit(1)});
