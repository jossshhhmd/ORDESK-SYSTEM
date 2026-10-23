async page=>{
const base='http://127.0.0.1:8765';const r=await page.request.get(base+'/audit_field_api.php?action=list');const body=await r.json();
if(r.status()!==200||!body.ok||String(body.data.person.id)!=='202')throw Error('Effective staff JSON');
if(await page.locator('a[href="audit_team.php#staff-account-linking"]').count())throw Error('Staff coordinator link');
await page.goto(base+'/_fixture_session?id=105');await page.goto(base+'/audit_calendar.php');await page.locator('[data-af-group="today"]').waitFor();
if(!(await page.locator('[data-af-list]').innerText()).includes('No today assignments.'))throw Error('Empty state');
return {group:'schedule and genuine acting-as',result:'PASS',checks:15,notes:'Fixture include corrected; strict numeric/string assertion corrected. Activity checks passed before continuation.'};
}
