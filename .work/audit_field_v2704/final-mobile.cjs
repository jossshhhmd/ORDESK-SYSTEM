async (page)=>{
  const base='http://127.0.0.1:8764';await page.goto(base+'/_fixture_session?id=101');
  for(const width of [360,390,430]){
    await page.setViewportSize({width,height:860});await page.goto(base+'/audit_calendar.php?view=mine');
    await page.locator('[data-af-list][aria-busy="false"]').waitFor();
    if(!(await page.locator('[data-af-open="306"]').innerText()).includes('cancelled'))throw Error('Missing cancellation notice');
    if(!(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)))throw Error('Overflow '+width);
    await page.screenshot({path:'output/playwright/audit-field-v2704/schedule-'+width+'.png',fullPage:true});
  }
  await page.goto(base+'/audit_calendar.php?view=mine&assignment=305');await page.locator('[data-af-detail][aria-busy="false"]').waitFor();
  if(!await page.locator('[data-af-back]').isVisible())throw Error('Missing back on unauthorized details');
  await page.locator('[data-af-back]').click();if(!await page.locator('[data-af-list]').isVisible())throw Error('No recovery from error');
  return {scenario:3,corrective_recheck:'PASS',checks:8,scope:'cancelled/future card notices and unauthorized-detail recovery; 360/390/430 screenshots refreshed'};
}
