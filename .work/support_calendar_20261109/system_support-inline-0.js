
const supportDraft=null;
if(supportDraft){document.querySelectorAll('form[method="post"]').forEach(form=>{if(form.querySelector('[name="action"]')?.value!==supportDraft.action)return;if(supportDraft.fields.request_id&&form.querySelector('[name="request_id"]')?.value!==supportDraft.fields.request_id)return;if(supportDraft.fields.feedback_id&&form.querySelector('[name="feedback_id"]')?.value!==supportDraft.fields.feedback_id)return;for(const [key,value] of Object.entries(supportDraft.fields)){const matches=[...form.querySelectorAll('[name]')].filter(el=>el.name===key);const el=matches.at(-1);if(!el||el.type==='file')continue;if(el.type==='radio'){for(const radio of matches)radio.checked=radio.value===value;}else el.value=value;}});}
window.addEventListener('pageshow',()=>document.querySelectorAll('[data-submit-button]').forEach(b=>{b.disabled=false;if(b.dataset.original)b.textContent=b.dataset.original;}));

(function(){
  const typeInputs=[...document.querySelectorAll('input[name="request_type"]')];
  function syncExtras(){const selected=(typeInputs.find(i=>i.checked)||{}).value||'';document.querySelectorAll('.ss-extra[data-extra]').forEach(el=>{el.hidden=el.dataset.extra!==selected;});}
  typeInputs.forEach(i=>i.addEventListener('change',syncExtras)); syncExtras();
  document.querySelectorAll('form[data-support-submit]').forEach(form=>{form.addEventListener('submit',()=>{const btn=form.querySelector('[data-submit-button]');if(btn){btn.disabled=true;btn.dataset.original=btn.textContent;btn.textContent='Submitting...';}});});
})();
