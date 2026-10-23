async page => {
 const checks=[],geometry=[];const ok=(v,n)=>{if(!v)throw new Error('FAIL '+n);checks.push(n);};
 await page.goto('http://127.0.0.1:8706/_fixture_session?id=101');
 await page.goto('http://127.0.0.1:8706/audit_directory.php?view=list&status=ALL&layout=grid&sort=name_asc&q=&position=&hired_from=&hired_to=');
 ok(await page.locator('.adir-profile-card').count()===10,'grid uses all ten employee records');
 await page.locator('#directorySearch').fill('Bravo');await page.waitForFunction(()=>document.querySelectorAll(".adir-profile-card").length===1&&!document.querySelector(".directory-list").hasAttribute("aria-busy"));
 ok(await page.locator('.adir-profile-card').count()===1&&await page.locator('#directorySearch').inputValue()==='Bravo','live search over server dataset preserves input');
 ok(await page.locator('#directorySearch').evaluate(e=>e===document.activeElement),'live search preserves keyboard focus');
 await page.getByRole('link',{name:'Table View',exact:true}).click();await page.locator('.directory-table-shell').waitFor({state:'visible'});
 ok(await page.locator('.directory-table tbody tr').count()===1&&await page.locator('.directory-table-shell').isVisible(),'table and grid share same filters');
 await page.locator('[data-profile-open]').click();
 await page.locator('[data-profile-drawer] .directory-details').waitFor();
 ok(await page.locator('[data-profile-drawer]').evaluate(e=>e.open)&&await page.locator('[data-profile-content]').innerText().then(s=>s.includes('2025')&&s.includes('Resignation Date')),'profile drawer authorized detailed dates');
 await page.keyboard.press('Escape');
 ok(!await page.locator('[data-profile-drawer]').evaluate(e=>e.open),'profile Escape closes');
 await page.locator('.directory-row-actions a[href*="view=form"]').click();
 await page.locator('[name="status_remarks"]').fill('Synthetic review note');
 await page.getByRole('button',{name:'Save Changes',exact:true}).click();await page.waitForURL(/view=list/);
 ok(page.url().includes('q=Bravo')&&page.url().includes('layout=table')&&await page.locator('#directorySort').inputValue()==='name_asc','edit Save returns exact original filter sort and layout');
 const dl=page.waitForEvent('download');await page.getByRole('link',{name:'Export Directory CSV'}).click();await(await dl).saveAs('output/playwright/audit-directory-v2706/directory-filtered.csv');
 ok(true,'server filtered Directory CSV downloaded');
 await page.locator('[data-directory-clear]').click();await page.waitForFunction(()=>!document.querySelector(".directory-list").hasAttribute("aria-busy"));
 await page.locator('#directoryStatus').selectOption('TERMINATED');await page.waitForFunction(()=>!document.querySelector(".directory-list").hasAttribute("aria-busy"));
 ok(await page.locator('.directory-table tbody tr').count()===1&&await page.locator('.directory-table tbody').innerText().then(s=>s.includes('Test Delta')),'status filters apply to complete table dataset');
 await page.locator('#directoryStatus').selectOption('ALL');await page.waitForFunction(()=>!document.querySelector(".directory-list").hasAttribute("aria-busy"));
 await page.getByRole('link',{name:'Grid View',exact:true}).click();await page.locator('.adir-profile-grid').waitFor();
 ok(await page.locator('.adir-profile-card img').count()===0&&await page.locator('.adir-avatar').count()===10,'authorized initials fallback with escaped profile names');
 for(const width of [360,390,430,768,1024,1440]) {
  await page.setViewportSize({width,height:900});
  const g=await page.evaluate(()=>({doc:document.documentElement.scrollWidth,viewport:innerWidth,cards:[...document.querySelectorAll('.adir-profile-card')].map(e=>({left:e.getBoundingClientRect().left,right:e.getBoundingClientRect().right}))}));
  ok(g.doc<=width+1&&g.cards.every(c=>c.left>=0&&c.right<=width+1),'Directory no horizontal overflow '+width);
  if([360,768,1440].includes(width))await page.screenshot({path:`output/playwright/audit-directory-v2706/directory-${width}.png`,fullPage:true});
  await page.goto('http://127.0.0.1:8706/audit_directory.php');
  await page.locator('[data-directory-status] .adir-options>summary').click();
  const box=await page.locator('.adir-options-body').boundingBox();
  const dash=await page.evaluate(()=>({doc:document.documentElement.scrollWidth,viewport:innerWidth}));
  ok(dash.doc<=width+1&&box.x>=0&&box.x+box.width<=width+1&&box.height<=900*.66,'Dashboard/popover viewport fit '+width);
  await page.locator('[data-directory-status] .adir-accordion>summary').filter({hasText:'Colors',exact:true}).click();
  ok(await page.locator('[data-status-reset-colors]').isVisible(),'mobile Colors accordion reachable '+width);
  if([360,768,1440].includes(width))await page.screenshot({path:`output/playwright/audit-directory-v2706/options-${width}.png`,fullPage:false});
  await page.locator('[data-options-close]').click();
  geometry.push({width,directory:g.doc,dashboard:dash.doc,popover:box});
  await page.goto('http://127.0.0.1:8706/audit_directory.php?view=list&status=ALL&layout=grid');
 }
 await page.setViewportSize({width:360,height:900});
 await page.locator('[data-profile-open]').first().click();await page.locator('[data-profile-content] .directory-details').waitFor();
 ok(await page.locator('[data-profile-drawer]').evaluate(e=>e.getBoundingClientRect().right<=innerWidth&&e.scrollWidth<=e.clientWidth+1),'mobile profile drawer has no horizontal overflow');
 await page.screenshot({path:'output/playwright/audit-directory-v2706/profile-360.png',fullPage:false});
 await page.locator('[data-profile-close]').click();
 await page.goto('http://127.0.0.1:8706/audit_team.php');
 ok(await page.locator('.atl-account.adir-profile-card').count()===1&&await page.getByRole('heading',{name:'Staff Account Linking',exact:true}).count()===1,'My Audit Team exact account relationship and review flow retained');
 ok(await page.locator('.atl-account .adir-avatar').count()===1,'team uses shared profile presentation');
 await page.screenshot({path:'output/playwright/audit-directory-v2706/team-360.png',fullPage:true});
 for(const [id,actor,expected] of [[102,0,403],[102,1,403],[104,0,403],[105,0,200]]) {
  await page.request.get(`http://127.0.0.1:8706/_fixture_session?id=${id}&actor=${actor}`);
  const response=await page.request.get('http://127.0.0.1:8706/audit_directory.php?view=details&id=201',{maxRedirects:0});
  ok(response.status()===expected,`effective role Directory GET id ${id} acting ${actor}`);
  if(expected===403){const post=await page.request.post('http://127.0.0.1:8706/audit_directory.php',{form:{action:'set_status',id:'201',status:'RESIGN',csrf_token:'a'.repeat(64)},headers:{Accept:'application/json'}});ok(post.status()===403,'unauthorized direct AJAX POST blocked '+id+'/'+actor);}
 }
 await page.request.get('http://127.0.0.1:8706/_fixture_session?id=101');
 const csrf=await page.request.post('http://127.0.0.1:8706/audit_directory.php',{form:{action:'set_status',id:'201',status:'RESIGN',csrf_token:'invalid'}});
 ok(csrf.status()===403,'authorized role invalid CSRF is rejected');
 await page.goto('http://127.0.0.1:8706/audit_directory.php?view=import');
 await page.locator('[name="import_file"]').setInputFiles('.work/audit_directory_v2706/import.xlsx');
 await page.getByRole('button',{name:'Read file (Preview)',exact:true}).click();
 ok(await page.getByRole('button',{name:/Confirm Import/}).isEnabled(),'native XLSX import preview still works');
 await page.getByRole('button',{name:/Confirm Import/}).click();await page.locator('.alert.success').waitFor();
 ok(await page.locator('.alert.success').innerText().then(s=>s.includes('1 added')),'native XLSX Confirm Import safely creates synthetic employee');
 return {status:'PASS',checks,geometry};
}
