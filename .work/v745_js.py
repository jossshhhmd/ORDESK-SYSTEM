from pathlib import Path
p=Path('assets/audit_field_operations.js');s=p.read_text(encoding='utf-8');nl='\r\n' if b'\r\n' in p.read_bytes() else '\n'
def rep(a,b):
 global s
 if a not in s: raise Exception(a[:100])
 s=s.replace(a,b,1)
rep("(event.attachment_url ? '<a href=\"'+esc(event.attachment_url)+'\" target=\"_blank\" rel=\"noopener\"><img class=\"af-history-picture\" src=\"'+esc(event.attachment_url)+'\" alt=\"Activity picture\" loading=\"lazy\"></a>' : '')", "(event.picture_urls || (event.attachment_url ? [event.attachment_url] : [])).map(url=>'<a href=\"'+esc(url)+'\" target=\"_blank\" rel=\"noopener\"><img class=\"af-history-picture\" src=\"'+esc(url)+'\" alt=\"Activity picture\" loading=\"lazy\"></a>').join('')")
rep("return '<fieldset class=\"af-picture\"><legend>Picture '", "if (required) return '<fieldset class=\"af-picture\"><legend>Pictures (1 to 5 required)</legend><div class=\"af-picture-buttons\"><label class=\"btn\">Take Photo<input type=\"file\" accept=\"image/jpeg,image/png,image/webp\" capture=\"environment\" data-af-multi></label></div><div data-af-previews></div><p class=\"af-muted\" data-af-picture-message>Take up to five photos.</p></fieldset>';\n        return '<fieldset class=\"af-picture\"><legend>Picture '")
marker="    document.addEventListener('change', async event => {\n        const input=event.target.closest('[data-af-picture]');"
rep(marker,"""    document.addEventListener('change', async event => {
        const input=event.target.closest('[data-af-multi]'); if (!input || !input.files.length) return;
        const form=input.closest('form'), box=form.querySelector('[data-af-previews]'), message=form.querySelector('[data-af-picture-message]');
        form.afPictures=form.afPictures || [];
        if (form.afPictures.length >= 5) {message.textContent='Maximum five photos.'; input.value=''; return;}
        form.afProcessing=true; input.disabled=true; message.textContent='Processing picture...';
        try {const blob=await compressPicture(input.files[0]); const url=URL.createObjectURL(blob); const item=document.createElement('div');
            const img=document.createElement('img'); img.src=url; img.alt='Selected photo'; const remove=document.createElement('button'); remove.type='button'; remove.textContent='Remove photo';
            const entry={blob,url,item}; form.afPictures.push(entry); remove.addEventListener('click',()=>{form.afPictures=form.afPictures.filter(x=>x!==entry); URL.revokeObjectURL(url); item.remove(); message.textContent=form.afPictures.length+' photo(s) selected.';}); item.append(img,remove); box.append(item); message.textContent=form.afPictures.length+' photo(s) selected.';
        } catch(error) {message.textContent=error.message;} finally {form.afProcessing=false;input.disabled=false;input.value='';}
    });
    document.addEventListener('change', async event => {
        const input=event.target.closest('[data-af-picture]');""")
rep("!form.afPicture && !form.afPending", "!(form.afPictures || []).length && !form.afPending")
rep("if (form.afPicture) payload.set('picture',form.afPicture,'picture.jpg');\n        }", "for (const photo of (form.afPictures || [])) payload.append('pictures[]',photo.blob,'picture.jpg');\n        }")
# Fetch complete history for summary, sorted using actual event timestamps and IDs.
rep("const data=await api({action:'detail',id});", "const data=await api({action:'detail',id});\n                for (const member of (data.team || [])) { let page=member.history || []; const events=page.slice(); while (page.length===30) { page=await api({action:'history',id,employee_id:member.employee_id,before:page[page.length-1].id}); events.push(...page); } member.history=events.sort((a,b)=>String(a.created_at).localeCompare(String(b.created_at)) || Number(a.id)-Number(b.id)); }")
# No pagination buttons are necessary after full load.
rep("(m.history.length === 30 ? '<button type=\"button\" class=\"btn\" data-sum-older=\"'+esc(m.employee_id)+'\" data-before=\"'+esc(m.history[m.history.length-1].id)+'\">Load earlier activity</button>' : '')", "''")
p.write_bytes(s.replace('\n',nl).encode())
