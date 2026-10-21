const fs=require('fs'),path=require('path'),assert=require('assert');
const {JSDOM,VirtualConsole}=require('../directory_v2689/dom/node_modules/jsdom');
const root=path.resolve(__dirname,'../..'),html=fs.readFileSync(path.join(__dirname,'dashboard.html'),'utf8');
const messages=[],vc=new VirtualConsole();vc.on('jsdomError',e=>messages.push(e.message));
const dom=new JSDOM(html,{url:'http://127.0.0.1:8894/audit_directory.php',runScripts:'outside-only',pretendToBeVisual:true,virtualConsole:vc});
const w=dom.window;w.ORDESKPrefs={getItem:()=>null,setItem:()=>{},removeItem:()=>{}};
w.SVGElement.prototype.getComputedTextLength=function(){return (this.textContent||'').length*7};w.SVGElement.prototype.getBBox=function(){return {x:0,y:0,width:100,height:20}};w.HTMLElement.prototype.scrollIntoView=function(){};
if(w.HTMLDialogElement){w.HTMLDialogElement.prototype.showModal=function(){this.open=true};w.HTMLDialogElement.prototype.close=function(){this.open=false}}
for(const f of ['assets/dashboard_table_totals.js','assets/charges_overview.js','assets/dashboard_report_export.js']){Object.defineProperty(w.document,'currentScript',{configurable:true,value:{src:'http://127.0.0.1:8894/'+f}});w.eval(fs.readFileSync(path.join(root,f),'utf8'))}
const panels=[...w.document.querySelectorAll('[data-charges-panel]')];assert.equal(panels.length,2);
for(const p of panels){const select=p.querySelector('[data-cov-type]');select.value='table';select.dispatchEvent(new w.Event('change',{bubbles:true}));assert(p.querySelector('tfoot'))}
const reportRoot=w.document.querySelector('[data-ordesk-report-root]'),ids=[...reportRoot.querySelectorAll('[data-report-section-id]')].map(p=>p.dataset.reportSectionId);
const context=JSON.parse(reportRoot.dataset.reportContext);w.sessionStorage.setItem('ordesk-report-v518:'+context.accountId+':'+context.module+':'+context.workspace,JSON.stringify(ids));
const report=w.ORDESKDashboardReports.collectSnapshot(reportRoot);
assert.equal(report.blocks.length,4);const kpi=report.blocks[0];assert.equal(kpi.rows.length,4);assert(!kpi.rows.some(r=>r.label==='Total'||r.label==='Active Manpower'));
const duration=report.blocks[3],table=JSON.parse(w.document.querySelector('.directory-duration-summary table').dataset.ordeskTableSnapshot);assert.deepEqual(JSON.parse(JSON.stringify(duration.rows)),table.rows);assert.equal(duration.rows.length,5);assert(!duration.rows.some(r=>r.label==='Total'));assert.equal(duration.columns[2].label,'Average Elapsed Days');
assert.equal(kpi.rows.find(r=>r.label==='ACTIVE').employees,58);assert.equal(kpi.rows.find(r=>r.label==='TRANSFER').employees,3);
for(const p of w.document.querySelectorAll('.ordesk-kpi-card a')){const url=new URL(p.href);assert.equal(url.searchParams.get('status'),p.textContent);assert.equal(url.searchParams.get('q'),'')}
const sheets=w.ORDESKDashboardReports.workbookSheets(report);assert.equal(sheets.length,5);assert.equal(messages.length,0,messages.join('\n'));
for(const file of ['list.html','form.html']){const d=new JSDOM(fs.readFileSync(path.join(__dirname,file),'utf8'));const doc=d.window.document;assert(doc.querySelector('link[href="assets/audit_directory.css?v=2.694"]'));for(const label of doc.querySelectorAll('label[for]'))assert(doc.getElementById(label.htmlFor));d.window.close()}
fs.writeFileSync(path.join(__dirname,'dom_verification.json'),JSON.stringify({result:'PASS',scope:'DOM data and runtime only; synthetic geometry is not desktop/mobile visual evidence',sections:4,kpis:4,duration_rows:5,shared_export_matches_dashboard:true,structured_sheets:5},null,2));w.close();console.log('Shared dashboard collector, structured export and DOM checks PASS');
