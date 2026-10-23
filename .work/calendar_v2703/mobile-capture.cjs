async page => {
  await page.setViewportSize({width:390,height:844});
  await page.goto('http://127.0.0.1:8763/fixture');
  await page.locator('#calBody [data-i="1000"]').first().click();
  await page.screenshot({path:'output/playwright/calendar-v2703/mobile-details-fixture.png',fullPage:false,animations:'disabled'});
  return {drawerBackground:await page.locator('#drawer').evaluate(e=>getComputedStyle(e).backgroundColor),detailsVisible:await page.locator('#drawer .dl').isVisible(),pageWidth:await page.evaluate(()=>({viewport:innerWidth,width:document.documentElement.scrollWidth}))};
}
