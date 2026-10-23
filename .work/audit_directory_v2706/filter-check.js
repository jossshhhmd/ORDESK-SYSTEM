async page => {
 const checks=[];const ok=(v,n)=>{if(!v)throw new Error('FAIL '+n);checks.push(n);};
 await page.setViewportSize({width:1440,height:1000});await page.goto('http://127.0.0.1:8706/audit_directory.php');
 const rows=()=>page.locator('[data-tenure-table] table').getAttribute('data-ordesk-table-snapshot').then(s=>JSON.parse(s).rows);
 await page.locator('[data-tenure-setting="sort"]').selectOption('name_asc');
 await page.waitForFunction(()=>JSON.parse(document.querySelector('[data-tenure-table] table').dataset.ordeskTableSnapshot).rows[0].name==='Test Alpha Auditor');
 ok((await rows())[0].name==='Test Alpha Auditor','tenure Name A-Z');
 await page.locator('[data-tenure-setting="position"]').selectOption('Audit Specialist');
 await page.waitForFunction(()=>JSON.parse(document.querySelector('[data-tenure-table] table').dataset.ordeskTableSnapshot).rows.length===4);
 ok((await rows()).every(r=>r.position==='Audit Specialist'),'tenure Position filter');
 await page.locator('[data-tenure-setting="year"]').selectOption('2025');
 await page.waitForFunction(()=>JSON.parse(document.querySelector('[data-tenure-table] table').dataset.ordeskTableSnapshot).rows.length===1);
 ok((await rows())[0].name==='Test Delta Auditor','tenure Hire Year filter');
 await page.goto('http://127.0.0.1:8706/audit_directory.php?view=list&status=ALL&q=&position=&layout=table');
 await page.locator('#directoryPosition').selectOption('Audit Specialist');
 await page.waitForFunction(()=>!document.querySelector('.directory-list').hasAttribute('aria-busy'));
 ok(await page.locator('.directory-table tbody tr').count()===4,'Directory Position applies before pagination to table');
 return {status:'PASS',checks};
}
