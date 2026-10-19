const fs=require('fs'),assert=require('assert/strict');
const {chromium}=require('C:/Users/John Joshua/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const base='http://localhost/monitoring_system/';
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 const page=await browser.newPage({viewport:{width:1500,height:1000}});
 await page.goto(base+'.work/charges_v2678/fixture.html?quarters=1,2&years=one');
 await page.addScriptTag({url:base+'assets/dashboard_report_export.js'});
 const results=await page.evaluate(()=>{
  const root=document.querySelector('.dashboard-content');root.dataset.workspace='overview';
  const keys=['kpi','trend','category','company_kpi','business','summary','branch','area'];
  const chart=JSON.parse(root.querySelector('[data-cov-chart]').dataset.covChart);
  const context={version:1,module:'charges',accountId:0,workspace:'overview',workspaceName:'Overview',reportTitle:'Charges Report',generatedBy:'Synthetic Audit verification',filters:[],sections:keys.map(key=>({id:key,name:key}))};
  root.dataset.reportContext=JSON.stringify(context);
  for(const key of keys){const panel=document.createElement('section');panel.dataset.auditPart=key;panel.dataset.reportSectionId=key;panel.hidden=true;panel.dataset.auditModel=JSON.stringify({key,title:key,series:chart.series,rows:chart.rows,graphChoices:['branch','area'].includes(key)?chart.graphChoices:null});root.append(panel);}
  const engine=window.ORDESKChargesAuditReports,settings=engine.overviewSettings(root);
  settings.branch.sort='ascending';settings.area.sort='ascending';
  const snapshot=engine.snapshot(root,context,settings);
  return {branchRows:snapshot.blocks.find(b=>b.title.startsWith('branch')).rows.map(r=>r.label),branchLive:snapshot.live.branch,areaLive:snapshot.live.area,branchWorkspace:engine.snapshot(root,context).live.branch?.workspace,settings:settings.branch,firstValues:snapshot.blocks.find(b=>b.title.startsWith('branch')).rows.map(r=>r.amount_2026__1)};
 });
 fs.writeFileSync(__dirname+'/before.json',JSON.stringify(results,null,2));console.log(JSON.stringify(results,null,2));
 await page.screenshot({path:__dirname+'/before-dashboard.png',fullPage:true});await browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
