async(page)=>{
 const base='http://127.0.0.1:8764';await page.goto(base+'/_fixture_session?id=103');await page.setViewportSize({width:1440,height:1000});
 await page.goto(base+'/audit_calendar.php?workspace=calendar&year=2026&m=10');await page.locator('#acalCal').waitFor();
 const before=await page.evaluate(()=>({viewport:innerWidth,scroll:document.documentElement.scrollWidth,wide:Array.from(document.querySelectorAll('body *')).filter(e=>{const r=e.getBoundingClientRect();return r.right>innerWidth+3&&r.width>0&&getComputedStyle(e).display!=='none';}).slice(0,7).map(e=>({tag:e.tagName,cls:e.className,id:e.id,x:e.getBoundingClientRect().x,width:e.getBoundingClientRect().width}))}));
 await page.locator('#calBody [data-i="301"]').first().click();await page.locator('[data-af-monitor="301"][aria-busy="false"]').waitFor();
 await page.locator('[data-af-monitor="301"] [data-af-member="202"]').scrollIntoViewIfNeeded();
 await page.screenshot({path:'output/playwright/audit-field-v2704/coordinator-monitor-viewport.png'});
 return {scenario:3,drawer_review:before};
}
