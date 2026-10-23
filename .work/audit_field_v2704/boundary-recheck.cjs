async(page)=>{
 const base='http://127.0.0.1:8764';await page.goto(base+'/_fixture_session?id=101');let checks=0;
 for(const query of ['action=detail&id[]=301','action=detail&id=301x','action=list&group=forged']){
  const r=await page.request.get(base+'/audit_field_api.php?'+query);if(r.status()!==422||(await r.json()).ok!==false)throw Error('Bad input accepted');checks++;
 }
 const r=await page.request.get(base+'/audit_field_api.php?action=detail&id=301');if(r.status()!==200)throw Error('Valid detail rejected');checks++;
 return {scenario:2,corrective_recheck:'PASS',checks,scope:'array/malformed number/unknown group rejection; valid detail preserved'};
}
