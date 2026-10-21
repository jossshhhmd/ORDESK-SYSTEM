const fs=require('fs'),path=require('path'),assert=require('assert');
const {JSDOM,VirtualConsole}=require('./dom/node_modules/jsdom');
const root=path.resolve(__dirname,'../..'),html=fs.readFileSync(path.join(__dirname,'dashboard.html'),'utf8');
const messages=[];const consoleProxy=new VirtualConsole();consoleProxy.on('jsdomError',e=>messages.push(e.message));
const dom=new JSDOM(html,{url:'http://127.0.0.1:8879/audit_directory.php',runScripts:'outside-only',pretendToBeVisual:true,virtualConsole:consoleProxy});
const w=dom.window,store=new Map();w.ORDESKPrefs={getItem:k=>store.get(k)||null,setItem:(k,v)=>store.set(k,v),removeItem:k=>store.delete(k)};
// DOM-only tests: synthetic geometry is solely an API shim, never visual/layout evidence.
w.SVGElement.prototype.getComputedTextLength=function(){return (this.textContent||'').length*7;};
w.SVGElement.prototype.getBBox=function(){return {x:0,y:0,width:100,height:20};};
w.HTMLElement.prototype.scrollIntoView=function(){};
if(w.HTMLDialogElement){w.HTMLDialogElement.prototype.showModal=function(){this.open=true;};w.HTMLDialogElement.prototype.close=function(){this.open=false;};}
for(const f of ['assets/dashboard_table_totals.js','assets/charges_overview.js','assets/dashboard_report_export.js']){Object.defineProperty(w.document,'currentScript',{configurable:true,value:{src:'http://127.0.0.1:8879/'+f}});w.eval(fs.readFileSync(path.join(root,f),'utf8'));}
const panels=[...w.document.querySelectorAll('[data-charges-panel]')];assert.equal(panels.length,2);
for(const panel of panels){
 assert.equal(panel.dataset.chargesMetric,'records');
 const select=panel.querySelector('[data-cov-type]');
 for(const type of ['bar','horizontal','line','gauge','table']){
  select.value=type;select.dispatchEvent(new w.Event('change',{bubbles:true}));
  assert.equal(panel.dataset.covType,type);assert.equal(panel.dataset.chargesMetric,'records');
  if(type==='table'){
   const table=panel.querySelector('table');assert(table&&table.tFoot);assert.equal(table.tFoot.rows.length,1);
   const snap=JSON.parse(table.dataset.ordeskTableSnapshot);assert.equal(snap.rows.at(-1).label,'Total');
   assert.equal(snap.rows.at(-1).v0,2);assert(snap.columns.some(c=>c.label==='Employees'));
  }else assert(panel.querySelector(type==='horizontal'?'.cov-row':'svg'));
 }
 panel.querySelector('[data-cov-sort="ascending"]').click();assert.equal(panel.dataset.dashboardSortOrder,'ascending');
 panel.querySelector('[data-charges-display="both"]').click();assert.equal(panel.dataset.chargesDisplay,'both');
 const input=panel.querySelector('[data-charges-color="records"]');input.value='#127b73';input.dispatchEvent(new w.Event('input',{bubbles:true}));
 assert.equal(JSON.parse(panel.dataset.covAppliedSettings).colors.records,'#127b73');
}
const reportRoot=w.document.querySelector('[data-ordesk-report-root]');
// Same collector used by the live Download Report dialog. Structured output must match current table/footer.
const ids=[...reportRoot.querySelectorAll('[data-report-section-id]')].map(p=>p.dataset.reportSectionId);
const report=w.ORDESKDashboardReports.collectSnapshot(reportRoot,ids);
assert.equal(report.blocks.length,3);assert.equal(report.blocks[0].rows.length,5);
assert.equal(report.blocks[0].rows.find(r=>r.label==='ACTIVE').employees,2);
assert.equal(report.blocks[0].rows.find(r=>r.label==='Active Manpower').employees,2);
assert(!report.blocks[0].rows.some(r=>r.label==='Total'));
for(const block of report.blocks.slice(1)){assert.equal(block.rows.at(-1).label,'Total');assert.equal(block.rows.at(-1).v0,2);}
const sheets=w.ORDESKDashboardReports.workbookSheets(report);assert.equal(sheets.length,4);
assert.equal(messages.length,0,messages.join('\n'));
assert.equal(store.size,2);
fs.writeFileSync(path.join(__dirname,'dom_verification.json'),JSON.stringify({result:'PASS',scope:'Scenario 1 DOM runtime with synthetic geometry; not browser/visual validation',panels:2,chart_types:['bar','horizontal','line','gauge','table'],preferences:store.size,report_blocks:report.blocks.length,manpower:2,active_alias_is_not_summed:true,table_totals:2,structured_export_sheets:sheets.length},null,2));
w.close();console.log('DOM runtime, chart controls, saved-state handoff, table totals and shared export collector PASS');
