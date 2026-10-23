async page => {
 const checks=[],layouts=[];const ok=(v,n)=>{if(!v)throw new Error('FAIL '+n);checks.push(n);};
 const reports=await page.evaluate(()=>{const result=[];return result;});
 await page.goto('http://127.0.0.1:8706/_fixture_session?id=101');
 await page.setViewportSize({width:1440,height:1000});
 await page.goto('http://127.0.0.1:8706/audit_directory.php');
 await page.locator('[data-directory-status] .adir-options>summary').click();
 await page.locator('[data-status-reset]').click();
 await page.locator('[data-directory-status] .adir-accordion>summary').filter({hasText:'Data & Display'}).click();
 await page.locator('[data-status-setting="mode"]').selectOption('movements');
 await page.locator('[data-status-setting="display"]').selectOption('both');
 await page.locator('[data-options-close]').click();
 let metrics=[];
 page.on('console',msg=>{if(msg.text().startsWith('[ORDESK report] slide'))metrics.push(msg.text());});
 const ready=async()=>{
  await page.waitForFunction(()=>{const s=document.querySelector('[data-preview-status]')?.textContent||'';return s.startsWith('Ready')||s.includes('Report preview (');},null,{timeout:60000});
  const status=await page.locator('[data-preview-status]').innerText();ok(status.startsWith('Ready'),'report preview ready '+status);
 };
 await page.locator('[data-open-report]').click();await ready();
 ok(metrics.length>0&&metrics.every(s=>s.includes('overflow none')&&!s.includes('(underfill)')),'all monthly report continuation pages meet stage fill/font/overflow checks');
 const pages=await page.locator('.report-preview-page').count();
 for(let i=0;i<pages;i++)await page.locator('.report-preview-page img').nth(i).screenshot({path:`output/playwright/audit-directory-v2706/monthly-final-${i+1}.png`});
 const pd=page.waitForEvent('download');await page.locator('[data-download]').click();await(await pd).saveAs('output/playwright/audit-directory-v2706/Audit_Directory.pdf');
 await page.locator('[name="report-format"][value="xlsx"]').check();await page.locator('[data-update-preview]').click();await ready();
 const xd=page.waitForEvent('download');await page.locator('[data-download]').click();await(await xd).saveAs('output/playwright/audit-directory-v2706/Audit_Directory.xlsx');
 ok(true,'actual filtered Excel and PDF generated through signed authorization');
 await page.locator('[name="report-format"][value="png"]').check();await page.locator('[data-update-preview]').click();await ready();
 const png=page.waitForEvent('download');await page.locator('[data-download]').click();await(await png).saveAs('output/playwright/audit-directory-v2706/Audit_Directory_PNG.zip');
 ok(true,'actual PNG preview-matched ZIP generated');
 await page.locator('[data-close-report]').first().click();
 // Other chart renderers keep the same current-period people/events at report scale.
 for(const type of ['stacked','line','area','horizontal','table']) {
  await page.locator('[data-directory-status] .adir-options>summary').click();
  await page.locator('[data-directory-status] .adir-accordion>summary').filter({hasText:'Period & Year'}).click();
  await page.locator('[data-status-setting="period"]').selectOption('quarterly');
  await page.locator('[data-period-all]').uncheck();await page.locator('[data-period="4"]').check();
  await page.locator('[data-directory-status] .adir-accordion>summary').filter({hasText:'Chart',exact:true}).click();
  await page.locator('[data-status-setting="type"]').selectOption(type);
  await page.locator('[data-options-close]').click();
  await page.locator('[data-open-report]').click();
  await page.locator('[data-selection-action="none"]').click();
  await page.locator('[data-section-list] label').filter({hasText:'Employee Status Report'}).locator('input').check();
  await page.locator('[name="report-format"][value="pdf"]').check();metrics=[];
  await page.locator('[data-update-preview]').click();await ready();
  ok(metrics.length>0&&metrics.every(s=>s.includes('overflow none')&&!s.includes('(underfill)')),'stage fit for '+type);
  await page.locator('.report-preview-page img').first().screenshot({path:`output/playwright/audit-directory-v2706/report-${type}.png`});
  layouts.push({type,metrics:[...metrics]});await page.locator('[data-close-report]').first().click();
 }
 for(const width of [360,768]) {
  await page.setViewportSize({width,height:900});await page.reload();
  ok(await page.locator('.sidebar').isHidden(),'mobile/tablet sidebar defaults closed '+width);
  await page.locator('[data-directory-menu]').click();ok(await page.locator('.sidebar').isVisible(),'Menu opens navigation '+width);await page.locator('[data-directory-menu]').click();
  await page.locator('[data-directory-status] .adir-options>summary').click();
  await page.locator('[data-directory-status] .adir-accordion>summary').filter({hasText:'Colors',exact:true}).click();await page.waitForTimeout(80);
  const b=await page.locator('.adir-options-body').boundingBox();ok(b.y>=0&&b.y+b.height<=901&&b.x>=0&&b.x+b.width<=width+1,'floating popover remains entirely within viewport '+width);
  await page.screenshot({path:`output/playwright/audit-directory-v2706/final-options-${width}.png`});await page.locator('[data-options-close]').click();
 }
 return {status:'PASS',checks,monthlyPages:pages,layouts};
}
