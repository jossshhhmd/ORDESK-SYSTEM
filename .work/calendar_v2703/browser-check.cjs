async (page) => {
  await page.setViewportSize({width:1440,height:1000});
  await page.goto('http://127.0.0.1:8763/fixture');
  let checks=0;
  const results=[];
  const ck=(ok,label)=>{checks++;if(!ok)throw new Error(label);};
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const out='output/playwright/calendar-v2703/';
  const clickView=async view=>{await page.locator('#viewSeg [data-view="'+view+'"]').click();};
  const close=async()=>{await page.locator('#drawer [data-close]').click();};
  const geometry=async label=>{
    const bad=await page.locator('#calBody .ev .b, #calBody .wcard b, #calBody .chip').evaluateAll(els=>els.filter(e=>e.scrollWidth>e.clientWidth+1||e.scrollHeight>e.clientHeight+1).map(e=>e.textContent));
    ck(!bad.length,label+' clipped event labels: '+JSON.stringify(bad));
  };
  const payload=await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent));
  const by=new Map(payload.rows.map(r=>[r.id,r]));
  ck((await page.locator('#calBody .more').first().textContent())==='+4 more','Month event overflow indicator');
  for(const day of ['05','06','08','12','13','15','24']){
    const date='2026-10-'+day;
    await page.locator('#calBody .day2[data-d="'+date+'"] .dnum').click();
    const target=payload.rows.find(r=>r.ds===date&&r.id<1100);
    ck(await page.locator('#drawer [data-i="'+target.id+'"]').count()===1,'Opened-day has correct schedule ID '+date);
    ck((await page.locator('#drawer [data-i="'+target.id+'"]').textContent()).includes(target.names.join(' / ')),'All full names in day list '+date);
    await page.locator('#drawer [data-i="'+target.id+'"]').click();
    const dl=await page.locator('#drawer .dl').innerText();
    ck(dl.includes(target.b)&&dl.includes('Test Accompanying Full Name')&&dl.includes('Test Reporting Full Name')&&dl.includes('Test Company')&&dl.includes('Test schedule remarks'),'Correct branch/team/company/remarks '+date);
    ck(!await page.locator('#drawer [data-edit],#drawer [data-closereport]').count(),'View-only action permissions '+date);
    if(day==='05') await page.screenshot({path:out+'details-fixture.png',fullPage:true});
    await close();
  }
  await geometry('Month');
  await page.locator('#mini [data-mini="2026-10-05"]').click();
  ck((await page.locator('#calTitle').textContent()).includes('Week of Oct 4'),'Week navigation');
  for(const id of [1000,1100]){
    const r=by.get(id);
    ck((await page.locator('#calBody [data-i="'+id+'"] b').first().textContent()).startsWith(r.names[0]),'Week primary full name '+id);
    await page.locator('#calBody [data-i="'+id+'"]').first().click();
    ck((await page.locator('#drawer .dl').innerText()).includes(r.b),'Same auditor/day opens distinct branch '+id);
    await close();
  }
  await geometry('Week');
  await page.screenshot({path:out+'week-fixture.png',fullPage:true});
  await clickView('agenda');
  ck((await page.locator('#calBody [data-i="1000"]').first().textContent()).includes(by.get(1000).title),'Agenda all full names');
  ck((await page.locator('#calBody [data-i="1103"]').first().textContent()).startsWith('Unassigned Auditor'),'Unassigned fallback');
  ck(await page.locator('#calBody markup').count()===0,'Names safely escaped');
  await geometry('Agenda desktop');
  await page.screenshot({path:out+'agenda-fixture.png',fullPage:true});
  await clickView('year');
  ck((await page.locator('#calBody [data-d="2026-10-05"]').getAttribute('title')).includes('Test Primary Full Name'),'Year hover full names');
  await page.locator('#calBody [data-d="2026-10-05"]').click();
  ck((await page.locator('#drawer').innerText()).includes('Test Primary Full Name'),'Year day drilldown full names');
  await close();
  await page.screenshot({path:out+'year-fixture.png',fullPage:true});
  await page.setViewportSize({width:390,height:844});
  await page.reload();
  ck(await page.locator('#viewSeg [data-view="agenda"]').getAttribute('aria-pressed')==='true','Mobile default Agenda');
  await geometry('Mobile agenda');
  ck(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile page width');
  await page.locator('#calBody [data-i="1000"]').first().click();
  ck((await page.locator('#drawer .dl').innerText()).includes('Test Accompanying Full Name'),'Mobile complete team');
  await page.screenshot({path:out+'mobile-details-fixture.png',fullPage:true});
  await close();
  await page.locator('#aud [data-aud="101"]').click();
  ck(await page.locator('#calBody [data-i="1103"]').count()===0,'Exact employee-ID auditor filter');
  await page.locator('#aud [data-audclear]').click();
  await page.screenshot({path:out+'mobile-agenda-fixture.png',fullPage:true});
  await clickView('month');await geometry('Mobile month');
  await page.screenshot({path:out+'mobile-month-fixture.png',fullPage:true});
  await page.setViewportSize({width:1440,height:1000});
  await page.goto('http://127.0.0.1:8763/real?m=1');
  const real=await page.locator('#acalCalData').evaluate(e=>JSON.parse(e.textContent));
  const visible=await page.locator('#calBody [data-i]').evaluateAll(els=>els.map(e=>({id:Number(e.dataset.i),text:e.querySelector('.b').textContent})));
  ck(visible.length>0,'Existing real January events rendered');
  for(const e of visible){const r=real.rows.find(r=>r.id===e.id);ck(e.text.startsWith(r.names[0]||'Unassigned Auditor'),'Actual saved assigned name is primary '+e.id);}
  const first=visible[0];await page.locator('#calBody [data-i="'+first.id+'"]').first().click();
  ck((await page.locator('#drawer .dl').innerText()).includes(real.rows.find(r=>r.id===first.id).b),'Existing schedule click correct branch');
  await close();await geometry('Real January');
  await page.screenshot({path:out+'real-january.png',fullPage:true});
  await page.goto('http://127.0.0.1:8763/real?m=10');
  ck(await page.locator('#calBody [data-i]').count()===0,'Real October dates absent, no invented events');
  ck((await page.locator('#tray').innerText()).includes('Unassigned Auditor'),'Real October undated rows use explicit unassigned label');
  await page.screenshot({path:out+'real-october.png',fullPage:true});
  ck(errors.length===0,'No JavaScript page errors');
  return {scenario:3,result:'PASS',checks,browser:'Chrome headed, actual Calendar markup/CSS/JS and real read-only payload plus explicitly synthetic fixtures',views:['Month','Week','Agenda','Year/day drilldown','Mobile'],real_target_dates:'UNAVAILABLE in local data',authenticated_page:'Login redirect; no login/session impersonation attempted',screenshots:out};
}
