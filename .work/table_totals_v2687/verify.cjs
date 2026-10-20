const fs=require('fs'),path=require('path'),assert=require('assert/strict');
const {chromium}=require('C:/Users/John Joshua/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const dir=__dirname,base='http://127.0.0.1:8874/.work/table_totals_v2687/fixture.php';
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 const page=await browser.newPage({viewport:{width:1550,height:1000},acceptDownloads:true});
 page.setDefaultTimeout(180000);
 const errors=[],checks=process.argv[2]?JSON.parse(fs.readFileSync(path.join(dir,'verification.json'),'utf8')).checks.filter(check=>check.scenario!==process.argv[2]):[];
 page.on('pageerror',e=>errors.push(e.message));
 page.on('console',m=>{if(m.type()==='error')errors.push(m.text());});
 await page.route('**/dashboard_report_authorize.php',r=>r.fulfill({contentType:'application/json',body:'{"ok":true}'}));
 try {
 for(const scenario of process.argv[2]?[process.argv[2]]:['a','b','c']){
  await page.goto(base+'?scenario='+scenario);
  await page.waitForFunction(()=>document.querySelector('table[data-ordesk-table-snapshot]')&&!/Loading each year/.test(document.querySelector('[data-aov-legend]').textContent));
  await page.evaluate(()=>{window.tableFitDiagnostics=[];for(const key of ['fit','fitSoft']){const fn=ORDESKReportStage[key];ORDESKReportStage[key]=function(...args){let out;try{return out=fn(...args);}finally{const card=args[2];if(card){const box=card.getBoundingClientRect();tableFitDiagnostics.push({method:key,warning:out?.warning,title:card.querySelector('h2')?.textContent,headers:[...card.querySelectorAll('thead th')].map(cell=>{const range=document.createRange();range.selectNodeContents(cell);const b=range.getBoundingClientRect();return {text:cell.textContent,left:b.left-box.left,right:b.right-box.left,cardWidth:box.width,font:getComputedStyle(cell).fontSize,whiteSpace:getComputedStyle(cell).whiteSpace};})});}}};}});
  const snap=await page.locator('[data-ordesk-table-snapshot]').evaluate(t=>JSON.parse(t.dataset.ordeskTableSnapshot));
  const totals=snap.columns.map((col,index)=>({col,index})).filter(({col})=>/^Total/.test(col.label));
  assert(totals.length>0);assert.equal(snap.rows.length,4);
  const manual=scenario==='a'?[-1651.4,600.6,-.2]:scenario==='b'?[9522.9,751.8,.3]:[6348.6,501.2,.2];
  const qtyTotal=totals.find(({col})=>col.label==='Total'||col.label==='Total QTY');assert(qtyTotal);
  for(let i=0;i<3;i++)assert(Math.abs(snap.rows[i][qtyTotal.col.key]-manual[i])<1e-7,JSON.stringify({scenario,row:i,actual:snap.rows[i][qtyTotal.col.key],manual:manual[i]}));
  assert(Math.abs(snap.rows[3][qtyTotal.col.key]-manual.reduce((a,b)=>a+b,0))<1e-7);
  const numericTotals=await page.locator('tbody .ordesk-table-total').evaluateAll(cells=>cells.map(c=>({value:c.dataset.total,text:c.textContent,color:getComputedStyle(c).backgroundColor,align:getComputedStyle(c).textAlign})));
  assert(numericTotals.every(c=>c.align==='right'));
  // Sort control uses selected-period totals; exercise that existing contract within this scenario.
  await page.locator('section.aov-panel').evaluate(panel=>{panel.dataset.dashboardSortOrder='descending';panel.dispatchEvent(new CustomEvent('charges:sort-change'));});
  const sorted=await page.locator('[data-ordesk-table-snapshot]').evaluate(t=>JSON.parse(t.dataset.ordeskTableSnapshot));
  const sortedValues=sorted.rows.slice(0,3).map(row=>row[qtyTotal.col.key]);assert(sortedValues.every((value,index)=>Math.abs(value-manual.slice().sort((a,b)=>b-a)[index])<1e-7));
  await page.screenshot({path:path.join(dir,'dashboard-'+scenario+'.png'),fullPage:true});
  fs.writeFileSync(path.join(dir,'table-'+scenario+'.json'),JSON.stringify(sorted,null,2));
  checks.push({scenario,manual,footer:manual.reduce((a,b)=>a+b,0),totalColumns:totals.map(t=>t.col.label),sort:'pass',fixture:true});
  console.log('Scenario '+scenario+': manual sums / footer / total sort passed');
  // Same report engine/real dialog, six formats; no extra data scenarios.
  if(scenario==='a'||scenario==='b'||scenario==='c'){
   await page.locator('[data-open-report]').click();
   await page.waitForFunction(()=>!document.querySelector('[data-update-preview]').disabled);
   for(const format of scenario==='a'?['pdf','pptx','jpg','png','xlsx']:['xlsx','png']){
    await page.locator('input[name="report-format"][value="'+format+'"]').check();
    if(await page.locator('[data-download]').isDisabled())await page.locator('[data-update-preview]').click();
    await page.waitForFunction(()=>!document.querySelector('[data-update-preview]').disabled);
    const status=await page.locator('[data-preview-status]').innerText();console.log(scenario+' '+format+' '+status);
    assert(!(await page.locator('[data-download]').isDisabled()),status);
    if(format!=='xlsx'){
     const images=await page.locator('[data-preview-pages] img').evaluateAll(nodes=>nodes.map(n=>n.src));assert(images.length>0);
     for(let i=0;i<images.length;i++){
      const bytes=await page.evaluate(async u=>Array.from(new Uint8Array(await(await fetch(u)).arrayBuffer())),images[i]);
      fs.writeFileSync(path.join(dir,'slide-'+scenario+'-'+(i+1)+'.jpg'),Buffer.from(bytes));
     }
     await page.locator('[data-preview-pages]').screenshot({path:path.join(dir,'preview-'+scenario+'.png')});
     checks[checks.length-1].slides=images.length;
    }
    const pending=page.waitForEvent('download');await page.locator('[data-download]').click();const download=await pending;
    await download.saveAs(path.join(dir,'actual-'+scenario+'-'+format+path.extname(download.suggestedFilename())));
   }
   await page.locator('[data-close-report]').first().click();
   fs.writeFileSync(path.join(dir,'fit-'+scenario+'.json'),JSON.stringify(await page.evaluate(()=>tableFitDiagnostics),null,2));
  }
 }
 assert.deepEqual(errors,[]);
 } catch(error) {console.log(await page.locator('[data-preview-status]').textContent().catch(()=>''));await page.screenshot({path:path.join(dir,'failure.png'),fullPage:true});throw error;} finally {fs.writeFileSync(path.join(dir,'verification.json'),JSON.stringify({checks,errors,authorization:'synthetic authorization response; no authenticated/live verification'},null,2));await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
