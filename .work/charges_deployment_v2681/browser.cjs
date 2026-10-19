const fs=require('fs'),path=require('path'),assert=require('assert/strict');
const {chromium}=require('C:/Users/John Joshua/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const base='http://localhost/monitoring_system/.work/charges_deployment_v2681/baseline/',dir=process.env.OUT?path.join(__dirname,process.env.OUT):__dirname;fs.mkdirSync(dir,{recursive:true});
let activeBrowser,activePage;
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
 const page=await browser.newPage({viewport:{width:1500,height:1000},acceptDownloads:true});
 activeBrowser=browser;activePage=page;
 const timeout=Number(process.env.QA_TIMEOUT || 240000);page.setDefaultTimeout(timeout);
 const errors=[],requests=[];page.on('pageerror',e=>{errors.push(e.message);console.log('PAGE ERROR '+e.message)});page.on('console',m=>{if(m.type()==='error'){errors.push(m.text());console.log('CONSOLE ERROR '+m.text().split('\n')[0])}else if(m.text().startsWith('[QA]'))console.log(m.text());});page.on('response',r=>{if(r.status()>=400)requests.push({url:r.url(),status:r.status()});});
 await page.route('**/dashboard_report_authorize.php',r=>r.fulfill({contentType:'application/json',body:'{"ok":true}'}));
 const query=process.argv[2]||'quarters=1,2&size=3';
 await page.goto(base+'qa/fixture.html?'+query);await page.waitForFunction(()=>window.ORDESKChargesAuditReports && document.querySelector('[data-cov-applied-settings]'));
 await page.screenshot({path:dir+'/dashboard.png',fullPage:!new URLSearchParams(query).has('size')||Number(new URLSearchParams(query).get('size'))<10});
 await page.evaluate(()=>{window.fitDiagnostics=[];const original=window.ORDESKReportStage.fitSoft;window.ORDESKReportStage.fitSoft=function(page,content,card,...args){const result=original(page,content,card,...args);window.fitDiagnostics.push({title:card.querySelector('h2')?.textContent,warning:result.warning,images:[...card.querySelectorAll('img[data-ar-svg-font]')].map(img=>({font:img.dataset.arSvgFont,sourceWidth:img.dataset.arSvgWidth,actualWidth:img.getBoundingClientRect().width,actualHeight:img.getBoundingClientRect().height,minFont:Number(img.dataset.arSvgFont)*img.getBoundingClientRect().width/Number(img.dataset.arSvgWidth)}))});if(window.fitDiagnostics.length%5===0)console.info('[QA] '+window.fitDiagnostics.length+' slides measured');return result;}});
 const data=await page.evaluate(()=>{const root=document.querySelector('[data-ordesk-report-root]'),engine=window.ORDESKChargesAuditReports,context=JSON.parse(root.dataset.reportContext),settings=engine.overviewSettings(root),s=engine.snapshot(root,context,settings);return {settings:s.charts,blocks:s.blocks,live:s.live};});
 fs.writeFileSync(dir+'/snapshot.json',JSON.stringify(data,null,2));
 const chosen=process.env.FORMATS?process.env.FORMATS.split(','):['pdf','jpg','pptx','xlsx'];
 await page.locator('[data-open-report]').click();
 console.log('Dialog opened');
 await page.waitForFunction(()=>!document.querySelector('[data-update-preview]').disabled,{},{timeout});
 for(const format of chosen){
  await page.locator('input[name="report-format"][value="'+format+'"]').check();
  if(await page.locator('[data-download]').isDisabled())await page.locator('[data-update-preview]').click();
  await page.waitForFunction(()=>!document.querySelector('[data-update-preview]').disabled,{},{timeout});
  const status=await page.locator('[data-preview-status]').innerText();console.log(format+' '+status);
  if(await page.locator('[data-download]').isDisabled())throw new Error('Preview failed: '+status);
  if(format!=='xlsx'){
   const imgs=await page.locator('[data-preview-pages] img').evaluateAll(nodes=>nodes.map(n=>({src:n.src,width:n.naturalWidth,height:n.naturalHeight})));
   fs.writeFileSync(dir+'/'+format+'-preview.json',JSON.stringify(imgs.map(({width,height})=>({width,height})),null,2));
   for(let i=0;i<imgs.length;i++){
    const bytes=await page.evaluate(async url=>Array.from(new Uint8Array(await(await fetch(url)).arrayBuffer())),imgs[i].src);fs.writeFileSync(dir+'/'+format+'-page-'+(i+1)+'.jpg',Buffer.from(bytes));
   }
  }
  const downloadEvent=page.waitForEvent('download');await page.locator('[data-download]').click();const download=await downloadEvent;
  await download.saveAs(dir+'/actual-'+format+path.extname(download.suggestedFilename()));console.log('saved '+download.suggestedFilename());
 }
 fs.writeFileSync(dir+'/runtime.json',JSON.stringify({errors,requests,fixture:true,authorization:'stubbed; no authenticated Audit verification'},null,2));
 fs.writeFileSync(dir+'/fit-diagnostics.json',JSON.stringify(await page.evaluate(()=>window.fitDiagnostics),null,2));
 await browser.close();if(errors.length||requests.length)process.exitCode=1;
})().catch(async e=>{fs.writeFileSync(dir+'/failed.json',JSON.stringify({message:e.message,incomplete:true},null,2));if(activePage)try{const data=await Promise.race([activePage.evaluate(()=>({fits:window.fitDiagnostics,pages:document.querySelectorAll('[data-preview-pages] img').length,status:document.querySelector('[data-preview-status]')?.textContent})),new Promise(resolve=>setTimeout(()=>resolve({unresponsive:true}),3000))]);fs.writeFileSync(dir+'/partial.json',JSON.stringify(data,null,2));}catch(_){}if(activeBrowser)await activeBrowser.close();console.error(e.message);process.exitCode=1;});
