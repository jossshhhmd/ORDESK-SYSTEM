async page=>{
const base='http://127.0.0.1:8765';let checks=0;const ck=(v,m)=>{checks++;if(!v)throw Error(m)};
await page.goto(base+'/_fixture_session?id=107');await page.goto(base+'/audit_calendar.php');await page.locator('[data-af-list][aria-busy="false"]').waitFor();
ck((await page.locator('[data-af-list]').innerText()).includes('Your Audit account is not yet linked. Please contact your Audit Coordinator or System Administrator.'),'Exact unlinked state');
let r=await page.request.get(base+'/audit_field_api.php?action=list');ck((await r.json()).data.mapping_required,'Unlinked JSON');
await page.goto(base+'/_fixture_session?id=106');r=await page.request.get(base+'/audit_field_api.php?action=list');ck(r.status()===403 && !(await r.json()).ok,'Unauthorized API JSON');
await page.goto(base+'/_fixture_session?id=101&actor=1');r=await page.request.post(base+'/audit_team.php',{headers:{Accept:'application/json'},form:{action:'review_link'}});ck(r.status()===403 && !(await r.json()).ok,'Unauthorized link POST JSON');
await page.goto(base+'/_fixture_session?id=104');await page.goto(base+'/admin_users_control.php');ck(await page.getByRole('link',{name:'Staff Account Linking',exact:true}).count()===1,'Admin User Control discovery');
await page.getByRole('link',{name:'Staff Account Linking',exact:true}).click();await page.setViewportSize({width:390,height:844});
ck((await page.locator('#staff-account-linking').boundingBox()).y<300,'Mobile form near top');
await page.locator('label[for="atlMenu"]').click();ck(await page.locator('.sidebar').isVisible(),'Mobile menu opens');await page.locator('label[for="atlMenu"]').click();
ck(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Final linking overflow');await page.screenshot({path:'output/playwright/audit-link-v2705/link-final-390.png',fullPage:true});
await page.goto(base+'/_fixture_session?id=104&real_acting=102');await page.goto(base+'/audit_calendar.php');await page.locator('[data-af-group="today"]').waitFor();
const menu=await page.locator('.af-mobile-top').boundingBox();ck(menu.y>=46 && menu.height>=44,'Acting banner no longer covers mobile Menu');
await page.screenshot({path:'output/playwright/audit-link-v2705/acting-final-390.png',fullPage:true});
return {result:'PASS',checks,group:'final recovery and mobile corrections'};
}
