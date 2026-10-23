async page => {
 const base='http://127.0.0.1:8765';let checks=0;const ck=(v,m)=>{checks++;if(!v)throw Error(m)};
 await page.goto(base+'/_fixture_session?id=102');
 for(const body of ['<html>login or PHP error</html>',JSON.stringify({ok:false,message:'Setup unavailable. Contact your administrator.'})]){
   await page.route('**/audit_field_api.php?*',r=>r.fulfill({status:503,contentType:body[0]==='<'?'text/html':'application/json',body}));
   await page.goto(base+'/audit_calendar.php');await page.getByRole('button',{name:'Retry',exact:true}).waitFor();
   ck((await page.locator('[data-af-list]').getAttribute('aria-busy'))==='false','API failure ends loading');ck(!((await page.locator('[data-af-list]').innerText()).includes('Loading your assignments')),'No stranded loading copy');
   await page.unroute('**/audit_field_api.php?*');await page.getByRole('button',{name:'Retry',exact:true}).click();await page.locator('[data-af-group="today"]').waitFor();ck(await page.locator('[data-af-open="301"]').count()===1,'Retry recovers schedules');
 }
 await page.route('**/audit_field_operations.js?*',r=>r.abort());await page.goto(base+'/audit_calendar.php');
 ck(await page.locator('[data-af-open="301"]').count()===1,'Missing deployed JS leaves actual server-rendered schedule');
 ck(await page.locator('[data-af-list]').getAttribute('aria-busy')==='false','Missing JS never strands loading');await page.unroute('**/audit_field_operations.js?*');
 await page.route('**/audit_field_api.php?*',r=>r.abort());await page.goto(base+'/audit_calendar.php');await page.getByRole('button',{name:'Retry',exact:true}).waitFor();ck((await page.locator('[data-af-message]').innerText()).includes('Connection interrupted'),'Network error displayed');await page.unroute('**/audit_field_api.php?*');
 await page.route('**/audit_calendar.php',async route=>{const response=await route.fetch();await route.fulfill({response,body:(await response.text()).replace(/(<script type="application\/json" id="afConfig">)[\s\S]*?(<\/script>)/,'$1{broken$2')});});
 await page.goto(base+'/audit_calendar.php');await page.locator('[data-af-message] a').waitFor();ck((await page.locator('[data-af-message]').innerText()).includes('could not start'),'Invalid config has explicit recovery');await page.unroute('**/audit_calendar.php');
 // Timeout is accelerated in the browser only; runtime still uses 20 seconds.
 await page.addInitScript(()=>{const native=window.setTimeout;window.setTimeout=(fn,ms,...args)=>native(fn,ms===20000?100:ms,...args);});
 await page.route('**/audit_field_api.php?*',async route=>{await new Promise(r=>setTimeout(r,500));await route.fulfill({status:200,contentType:'application/json',body:'{}'}).catch(()=>{});});
 await page.goto(base+'/audit_calendar.php');await page.getByRole('button',{name:'Retry',exact:true}).waitFor();ck((await page.locator('[data-af-message]').innerText()).includes('Connection interrupted'),'Timeout ends loading with Retry');await page.unroute('**/audit_field_api.php?*');
 return {group:'asset API JSON network and timeout recovery',checks,result:'PASS'};
}
