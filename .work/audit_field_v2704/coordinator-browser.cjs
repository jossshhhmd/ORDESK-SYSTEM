async (page) => {
  const base='http://127.0.0.1:8764';let checks=0;const ck=(v,m)=>{checks++;if(!v)throw Error(m);};
  await page.goto(base+'/_fixture_session?id=103');await page.setViewportSize({width:1440,height:1000});
  await page.goto(base+'/audit_calendar.php?workspace=calendar&year=2026&m=10');
  await page.locator('#acalCal').waitFor();
  const payload=await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent));
  ck(payload.canManage===true&&payload.rows.length===8,'Coordinator calendar preserved');
  for(const view of ['month','week','agenda','year']){
    await page.locator('#viewSeg [data-view="'+view+'"]').click();ck((await page.locator('#calBody').innerText()).length>0,'Calendar view '+view);
  }
  await page.locator('#viewSeg [data-view="month"]').click();
  await page.locator('#calBody [data-i="301"]').first().click();
  await page.locator('[data-af-monitor="301"][aria-busy="false"]').waitFor();
  const monitor=page.locator('[data-af-monitor="301"]');
  ck((await monitor.locator('[data-af-member="201"] .af-status').innerText())==='Count Completed','Coordinator sees completed employee');
  ck((await monitor.locator('[data-af-member="202"] .af-status').innerText())==='Arrived at Branch','Coordinator sees independent peer correction');
  ck(await monitor.locator('[data-af-member="202"] .af-timeline li').count()===1,'Coordinator sees reason and history');
  await page.screenshot({path:'output/playwright/audit-field-v2704/coordinator-monitor.png',fullPage:true});
  await page.goto(base+'/audit_calendar.php?workspace=calendar&year=2026&areas[]=TEST&auditors[]=201');
  const filtered=await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent));
  ck(!filtered.rows.some(r=>r.id===305)&&filtered.rows.length===7,'Area and auditor filters preserved');
  const values={action:'save_entry',entry_id:'0',year:'2026',branch_code:'TEST-NEW',inventory_date:'2026-10-23',inventory_end_date:'2026-10-23',month_no:'10',area:'TEST',company:'TEST COMPANY',inventory_type:'REGULAR',replace_physical:'1',replace_reporting:'1','physical_ids[]':'201','reporting_ids[]':'202',csrf_token:'a'.repeat(64)};
  let result=await page.request.post(base+'/audit_calendar.php',{form:values});ck(result.status()===200,'Add Schedule HTTP completed');
  await page.goto(base+'/audit_calendar.php?workspace=calendar&year=2026');
  let added=(await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent))).rows.find(r=>r.b==='TEST-NEW');
  ck(!!added&&added.pids.includes('201')&&added.rids.includes('202'),'Add Schedule persisted IDs');
  result=await page.request.post(base+'/audit_calendar.php',{form:{...values,entry_id:String(added.id),remarks:'Edited regression remark'}});
  await page.goto(base+'/audit_calendar.php?workspace=calendar&year=2026');
  added=(await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent))).rows.find(r=>r.id===added.id);
  ck(added.rm==='Edited regression remark','Schedule editing preserved');
  await page.goto(base+'/audit_calendar.php?workspace=report&year=2026');
  ck(await page.locator('#acalRepData').count()===1,'Report data still renders');
  const report=await page.locator('#acalRepData').evaluate(e=>JSON.parse(e.textContent));ck(!!report,'Existing report JSON valid');
  // The XLSX bytes below contain only one explicitly synthetic row.
  const file=Buffer.from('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','base64');
  result=await page.request.post(base+'/audit_calendar.php?view=import',{multipart:{action:'upload_import',schedule_year:'2026',csrf_token:'a'.repeat(64),import_file:{name:'FIELD-V2704-SYNTHETIC.xlsx',mimeType:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',buffer:file}}});
  let html=await result.text();ck(result.status()===200&&html.includes('TEST-XLSX'),'Actual XLSX upload and preview');
  const batch=html.match(/name="batch_id" value="(\d+)"/);ck(!!batch,'Preview has commit batch');
  result=await page.request.post(base+'/audit_calendar.php',{form:{action:'commit_import',batch_id:batch[1],csrf_token:'a'.repeat(64)}});
  await page.goto(base+'/audit_calendar.php?workspace=calendar&year=2026');
  ck((await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent))).rows.some(r=>r.b==='TEST-XLSX'),'Import commit visible');
  await page.request.post(base+'/audit_calendar.php',{form:{action:'undo_import',batch_id:batch[1],csrf_token:'a'.repeat(64)}});
  await page.goto(base+'/audit_calendar.php?workspace=calendar&year=2026');
  ck(!(await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent))).rows.some(r=>r.b==='TEST-XLSX'),'Import undo preserved');
  const d=await (await page.request.get(base+'/audit_field_api.php?action=detail&id=301')).json();
  ck(d.data.team.find(m=>m.employee_id===201).activity==='COMPLETED','Import/add/edit retain independent field history');
  // Review the revised mobile navigation/details layout at all three requested widths.
  await page.goto(base+'/_fixture_session?id=101');
  for(const width of [360,390,430]){
    await page.setViewportSize({width,height:860});await page.goto(base+'/audit_calendar.php?view=mine&assignment=301');
    await page.locator('[data-af-detail][aria-busy="false"]').waitFor();
    ck(await page.locator('.sidebar').isHidden(),'Mobile sidebar starts collapsed '+width);
    ck(await page.locator('[data-af-list]').isHidden(),'Assignment details is a dedicated screen '+width);
    ck(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No overflow '+width);
    await page.locator('[data-af-menu]').click();ck(await page.locator('.sidebar').isVisible(),'Mobile menu opens '+width);
    await page.locator('[data-af-menu]').click();
    await page.screenshot({path:'output/playwright/audit-field-v2704/staff-'+width+'.png',fullPage:true});
    await page.locator('[data-af-back]').click();ck(await page.locator('[data-af-list]').isVisible(),'Back to assignments '+width);
    await page.screenshot({path:'output/playwright/audit-field-v2704/schedule-'+width+'.png',fullPage:true});
  }
  await page.goto(base+'/_fixture_session?id=105');await page.goto(base+'/audit_calendar.php');
  await page.locator('[data-af-list][aria-busy="false"]').waitFor();ck((await page.locator('[data-af-list]').innerText()).includes('no verified active'),'Mapping empty state shown');
  return {scenario:3,result:'PASS',checks,regression:['Calendar Month/Week/Agenda/Year','area/auditor filters','Add Schedule','edit','Report JSON','XLSX upload/preview/commit/undo','field history preservation'],mobile:[360,390,430]};
}
