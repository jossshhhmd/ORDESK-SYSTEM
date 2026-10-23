from pathlib import Path
p=Path(__file__).parent
s=(p/'report-browser.js').read_text(encoding='utf-8')
start=s.index(" for(const type of ['stacked'")
tail=s[start:].replace("['stacked','line','area','horizontal','table']","['horizontal','table']",1)
tail=tail.replace(" return {status:'PASS',checks,monthlyPages:pages,layouts};"," return {status:'PASS',checks,layouts};")
head="""async page => {
 const checks=[],layouts=[];const ok=(v,n)=>{if(!v)throw new Error('FAIL '+n);checks.push(n);};
 let metrics=[];page.on('console',msg=>{if(msg.text().startsWith('[ORDESK report] slide'))metrics.push(msg.text());});
 const ready=async()=>{await page.waitForFunction(()=>{const s=document.querySelector('[data-preview-status]')?.textContent||'';return s.startsWith('Ready')||s.includes('Report preview (');},null,{timeout:60000});const status=await page.locator('[data-preview-status]').innerText();ok(status.startsWith('Ready'),'report preview ready '+status);};
 await page.reload();
"""
(p/'report-continuation.js').write_text(head+tail,encoding='utf-8')
