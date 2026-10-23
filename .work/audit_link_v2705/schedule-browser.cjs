async page => {
 const base='http://127.0.0.1:8765';let checks=0;const ck=(v,m)=>{checks++;if(!v)throw Error(m)};const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(base+'/_fixture_session?id=104&real_acting=102');await page.setViewportSize({width:390,height:844});
 await page.goto(base+'/audit_calendar.php');await page.locator('[data-af-group="today"]').waitFor();
 ck((await page.locator('[data-af-list]').innerText()).includes('Test Field Auditor Two'),'Actual acting-as resolves effective account');
 ck(await page.locator('[data-af-open="301"]').count()===1,'Linked employee assigned schedule');
 await page.locator('[data-af-open="301"]').click();await page.locator('[data-af-detail][aria-busy="false"]').waitFor();
 const mine=page.locator('[data-af-member="202"]'),peer=page.locator('[data-af-member="201"]');
 ck((await page.locator('[data-af-detail]').innerText()).includes('TEST-A'),'Actual fixture branch/date detail');
 ck((await peer.innerText()).includes('Test Field Auditor One'),'Accompanying staff');
 ck(await peer.locator('[data-af-update]').count()===0,'Peer activity protected');
 await mine.getByRole('button',{name:'Mark On the Way',exact:true}).click();await page.locator('.af-success').waitFor();
 ck((await mine.locator('.af-status').innerText())==='On the Way','Field update preserved');
 ck((await mine.locator('[data-af-history]').innerText()).includes('Test System Administrator acting as Test Field Auditor Two'),'Real actor and effective employee history');
 ck((await peer.locator('.af-status').innerText())==='Scheduled','Peer remains independent');
 await page.reload();await page.locator('[data-af-detail][aria-busy="false"]').waitFor();ck((await mine.locator('.af-status').innerText())==='On the Way','Saved update persisted');
 for(const width of [360,430]){await page.setViewportSize({width,height:844});ck(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Schedule mobile no overflow '+width);await page.screenshot({path:'output/playwright/audit-link-v2705/schedule-'+width+'.png',fullPage:true});}
 const r=await page.request.get(base+'/audit_field_api.php?action=list');const data=await r.json();ck(r.status()===200 && data.ok && data.data.person.id==='202','Valid JSON list and effective ID');
 ck(await page.locator('a[href="audit_team.php#staff-account-linking"]').count()===0,'No coordinator link for acting Staff');
 await page.goto(base+'/_fixture_session?id=105');await page.goto(base+'/audit_calendar.php');await page.locator('[data-af-group="today"]').waitFor();ck((await page.locator('[data-af-list]').innerText()).includes('No today assignments.'),'Linked account with no assignments empty state');
 ck(errors.length===0,'No JS exceptions');return {group:'schedule and actual acting-as transition',checks,result:'PASS'};
}
