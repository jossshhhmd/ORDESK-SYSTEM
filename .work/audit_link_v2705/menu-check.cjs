async page=>{
await page.setViewportSize({width:390,height:844});
const state=()=>page.evaluate(()=>({checked:document.getElementById('atlMenu').checked,display:getComputedStyle(document.querySelector('.sidebar')).display,formY:document.getElementById('staff-account-linking').getBoundingClientRect().y}));
const before=await state();await page.locator('label[for="atlMenu"]').click();const open=await state();await page.locator('label[for="atlMenu"]').click();const closed=await state();
await page.screenshot({path:'output/playwright/audit-link-v2705/link-final-390.png',fullPage:true});
return {before,open,closed};
}
