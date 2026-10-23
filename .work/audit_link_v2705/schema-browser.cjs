async page=>{
const base='http://127.0.0.1:8765';await page.goto(base+'/_fixture_session?id=101');
let r=await page.request.get(base+'/audit_field_api.php?action=list');const body=await r.json();if(r.status()!==503||body.ok)throw Error('Missing migration must fail as 503 JSON');
await page.goto(base+'/audit_calendar.php');await page.getByRole('button',{name:'Retry',exact:true}).waitFor();
if((await page.locator('[data-af-list]').getAttribute('aria-busy'))!=='false')throw Error('Schema error strands loading');
return {result:'PASS',group:'missing migration recovery',checks:2};
}
