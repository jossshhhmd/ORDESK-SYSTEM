async (page) => {
  const base='http://127.0.0.1:8764';let checks=0;const ck=(v,m)=>{checks++;if(!v)throw Error(m);};
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base+'/_fixture_session?id=101');await page.setViewportSize({width:360,height:800});
  await page.goto(base+'/audit_calendar.php');await page.locator('[data-af-list][aria-busy="false"]').waitFor();
  ck(await page.locator('[data-af-open="301"]').count()===1,'One card despite physical+reporting assignments');
  ck(await page.locator('[data-af-open="302"]').count()===1,'Multiple same-day assignments');
  ck(await page.locator('[data-af-open="305"]').count()===0,'Other staff schedule hidden');
  ck(await page.locator('[data-af-group="upcoming"] [data-af-open="303"]').count()===1,'Upcoming group');
  ck(await page.locator('[data-af-group="previous"] [data-af-open="304"]').count()===1,'Previous group');
  await page.locator('[data-af-open="301"]').click();await page.locator('[data-af-detail][aria-busy="false"]').waitFor();
  const own=page.locator('[data-af-detail] [data-af-member="201"]');const peer=page.locator('[data-af-detail] [data-af-member="202"]');
  ck((await page.locator('[data-af-detail]').innerText()).includes('TEST-A'),'Correct branch detail');
  ck(await peer.locator('[data-af-update]').count()===0,'No peer update action');
  for(const width of [360,390,430]){
    await page.setViewportSize({width,height:860});
    ck(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No page overflow '+width);
    ck(await own.locator('h3').evaluate(e=>e.scrollWidth<=e.clientWidth),'Unclipped full staff name '+width);
    const box=await own.locator('button[type="submit"]').boundingBox();ck(box.height>=44,'Touch target '+width);
    await page.screenshot({path:'output/playwright/audit-field-v2704/staff-'+width+'.png',fullPage:true});
  }
  // Slow response and repeated submit event: one in-flight POST and no optimistic success.
  let posts=0;await page.route('**/audit_field_api.php',async route=>{
    if(route.request().method()==='POST'){posts++;await new Promise(r=>setTimeout(r,650));}await route.continue();
  });
  const button=own.getByRole('button',{name:'Mark On the Way',exact:true});await button.click();
  ck(await button.isDisabled(),'Saving disables double submission');
  ck((await own.locator('[data-af-save-message]').innerText()).includes('Saving'),'Visible loading state');
  ck(await page.locator('.af-success').count()===0,'No optimistic success');
  await own.locator('form').evaluate(f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
  await page.locator('[data-af-detail] > .af-success').waitFor();ck(posts===1,'Double-submit suppressed');
  await page.unroute('**/audit_field_api.php');
  ck((await own.locator('.af-status').innerText())==='On the Way','Backend-confirmed progress');
  ck((await peer.locator('.af-status').innerText())==='Scheduled','Peer remains independent');
  await page.reload();await page.locator('[data-af-detail][aria-busy="false"]').waitFor();
  ck((await own.locator('.af-status').innerText())==='On the Way','Persistence after refresh');
  for(const label of ['Arrived at Branch','Counting in Progress','Count Completed']){
    await own.getByRole('button',{name:'Mark '+label,exact:true}).click();await page.locator('[data-af-detail] > .af-success').waitFor();
    ck((await own.locator('.af-status').innerText())===label,'Transition '+label);
  }
  ck(await own.locator('.af-timeline li').count()===4,'Four retained activity events');
  ck((await peer.locator('.af-status').innerText())==='Scheduled','Completion does not advance peer');
  const response=await page.request.get(base+'/audit_field_api.php?action=detail&id=301');const data=(await response.json()).data;
  ck(data.schedule.report_status==='Planned','Count Completed does not close report');
  ck(/^2026-10-23 \d{2}:\d{2}:\d{2}$/.test(data.team[0].updated_at),'Server timestamp in Manila day');
  ck(data.team[0].history.every(e=>e.actor_user_id===101&&e.effective_user_id===101),'Real user attribution');
  // A deliberately interrupted POST response may have committed: retry exact payload once.
  await page.locator('[data-af-open="302"]').click();await page.locator('[data-af-detail][aria-busy="false"]').waitFor();
  let savedPayload;await page.route('**/audit_field_api.php',async route=>{
    if(route.request().method()==='POST'){savedPayload=route.request().postData();await route.fetch();await route.abort('failed');}
    else await route.continue();
  });
  const second=page.locator('[data-af-detail] [data-af-member="201"]');await second.getByRole('button',{name:'Mark On the Way',exact:true}).click();
  await second.locator('.af-error').waitFor();ck(!(await page.locator('[data-af-detail] > .af-success').count()),'Interrupted response never shows false success');
  await page.unroute('**/audit_field_api.php');
  let retryPayload;await page.route('**/audit_field_api.php',async route=>{if(route.request().method()==='POST')retryPayload=route.request().postData();await route.continue();});
  await second.getByRole('button',{name:'Mark On the Way',exact:true}).click();await page.locator('[data-af-detail] > .af-success').waitFor();
  ck(savedPayload===retryPayload,'Retry reuses exact idempotency payload');
  ck(await second.locator('.af-timeline li').count()===1,'Retry creates no duplicate history');
  await page.unroute('**/audit_field_api.php');ck(!errors.length,'No JavaScript runtime errors');
  console.log(JSON.stringify({scenario:1,status:'PASS',checks,widths:[360,390,430],screenshots:3,network:'slow,double-submit,interrupted-response,retry'}));
}
