from pathlib import Path
p=Path('assets/audit_field_operations.js'); raw=p.read_bytes(); nl='\r\n' if b'\r\n' in raw else '\n'; s=raw.decode('utf-8').replace('\r\n','\n')
def sub(a,b):
 global s
 if a not in s: raise Exception('missing '+a[:100])
 s=s.replace(a,b,1)
sub("const encoded = new URLSearchParams(params);", "const encoded = params instanceof FormData ? params : new URLSearchParams(params);")
sub("+ (Number(event.is_correction) ? '<p>Correction: ' + esc(event.reason) + '</p>' : '') + '</li>'", "+ (Number(event.is_correction) ? '<p>Correction: ' + esc(event.reason) + '</p>' : '') + attachment(event.attachment_url) + '</li>'")
sub("<button class=\"btn af-primary\" type=\"submit\">Mark ' + esc(labels[next])", "' + picturePicker(true) + '<button class=\"btn af-primary\" type=\"submit\">Mark ' + esc(labels[next])")
sub("if (!/^audit_field_api\\.php\\?action=attachment&id=\\d+$/.test", "if (!/^audit_field_api\\.php\\?action=(?:attachment|event_picture)&id=\\d+$/.test")
old='<label>Picture (optional; JPG, PNG or WebP, up to 5 MB)<input type="file" name="picture" accept="image/jpeg,image/png,image/webp"></label>'
if s.count(old)!=2: raise Exception('picture fields count')
s=s.replace(old, "' + picturePicker(false) + '")
needle="    async function multipart(form, action, id) {"
insert='''    function picturePicker(required) {
        return '<fieldset class="af-picture"><legend>Picture ' + (required ? '(required)' : '(optional)') + '</legend><div class="af-picture-buttons"><label class="btn">Take Photo<input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" data-af-picture></label><label class="btn">Choose from Gallery<input type="file" accept="image/jpeg,image/png,image/webp" data-af-picture></label></div><img data-af-preview alt="Selected picture preview" hidden><p class="af-muted" data-af-picture-message>JPG, PNG or WebP.</p></fieldset>';
    }
    async function compressPicture(file) {
        if (!['image/jpeg','image/png','image/webp'].includes(file.type)) throw new Error('Choose a JPG, PNG or WebP picture.');
        const url=URL.createObjectURL(file);
        try {
            const img=new Image(); img.src=url;
            await new Promise((resolve,reject)=>{img.onload=resolve;img.onerror=()=>reject(new Error('Picture could not be processed. Choose another picture.'));});
            let scale=Math.min(1,2200/Math.max(img.naturalWidth,img.naturalHeight));
            for (let attempt=0;attempt<7;attempt++) {
                const canvas=document.createElement('canvas'); canvas.width=Math.max(1,Math.round(img.naturalWidth*scale)); canvas.height=Math.max(1,Math.round(img.naturalHeight*scale));
                const ctx=canvas.getContext('2d'); if (!ctx) throw new Error('Picture processing is unavailable on this device.');
                ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,0,0,canvas.width,canvas.height);
                for (const quality of [0.9,0.82,0.74]) {
                    const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',quality));
                    if (!blob) throw new Error('Picture could not be processed. Choose another picture.');
                    if (blob.size<=1024*1024) return blob;
                }
                scale*=0.8;
            }
            throw new Error('Picture could not be compressed. Choose another picture.');
        } finally { URL.revokeObjectURL(url); }
    }
    document.addEventListener('change', async event => {
        const input=event.target.closest('[data-af-picture]'); if (!input || !input.files.length) return;
        const picker=input.closest('.af-picture'), form=input.closest('form'), preview=picker.querySelector('[data-af-preview]'), message=picker.querySelector('[data-af-picture-message]');
        form.afPicture=null; form.afProcessing=true; preview.hidden=true; message.textContent='Processing picture…';
        try { const blob=await compressPicture(input.files[0]); form.afPicture=blob; if (form.afPreviewUrl) URL.revokeObjectURL(form.afPreviewUrl); form.afPreviewUrl=URL.createObjectURL(blob); preview.src=form.afPreviewUrl; preview.hidden=false; message.textContent='Picture ready. Choose another to replace it.'; }
        catch(error) { message.textContent=error.message; message.className='af-error'; }
        finally { form.afProcessing=false; input.value=''; }
    });
'''
sub(needle,insert+needle)
sub("const payload=new FormData(form); payload.set('action',action);", "if (form.afProcessing) throw new Error('Wait for picture processing to finish.');\n        const payload=new FormData(form); if (form.afPicture) payload.set('picture',form.afPicture,'picture.jpg'); payload.set('action',action);")
sub("        const payload=form.afPending || Object.assign(Object.fromEntries(new FormData(form)),{action:'update',id:mount.dataset.scheduleId,employee_id:member.dataset.afMember,version:member.dataset.version,request_key:key(),csrf_token:cfg.csrf,correction:form.hasAttribute('data-af-correct')?'1':'0'});\n        form.afPending=payload; form.dataset.busy='1';", "        if (form.afProcessing) {message.textContent='Wait for picture processing to finish.';return;}\n        if (form.hasAttribute('data-af-update') && !form.afPicture && !form.afPending) {message.className='af-error';message.textContent='Please select a picture before saving.';return;}\n        let payload=form.afPending;\n        if (!payload) {\n            payload=new FormData(form);\n            for (const [name,value] of Object.entries({action:'update',id:mount.dataset.scheduleId,employee_id:member.dataset.afMember,version:member.dataset.version,request_key:key(),csrf_token:cfg.csrf,correction:form.hasAttribute('data-af-correct')?'1':'0'})) payload.set(name,value);\n            if (form.afPicture) payload.set('picture',form.afPicture,'picture.jpg');\n        }\n        form.afPending=payload; form.dataset.busy='1';")
# Once submitted, preserve the exact retry payload and prevent editing its picture or fields.
sub("finally {form.dataset.busy='0';controls.forEach(c=>c.disabled=false);}", "finally {form.dataset.busy='0';controls.forEach(c=>c.disabled=!!form.afPending && c.type !== 'submit');}")
p.write_bytes(s.replace('\n',nl).encode('utf-8'))
p=Path('assets/audit_field_operations.css'); raw=p.read_bytes(); nl=b'\r\n' if b'\r\n' in raw else b'\n'; p.write_bytes(raw + nl + b'/* V2.743: mobile picture controls */' + nl + b'.af-picture{min-width:0;border:0;padding:0;margin:12px 0}.af-picture legend{font-weight:700}.af-picture-buttons{display:flex;flex-wrap:wrap;gap:8px}.af-picture-buttons label{position:relative;border:1px solid #bbc8dc;background:#fff;color:#172b4d}.af-picture-buttons input{position:absolute;width:1px;height:1px;opacity:0}.af-picture-buttons label:focus-within{outline:3px solid #2563eb;outline-offset:2px}.af-picture img{display:block;max-width:100%;max-height:240px;width:auto;height:auto;margin-top:10px;border-radius:8px}.af-picture img[hidden]{display:none}.af-picture p{margin:8px 0}.af-report-panel,.af-person,.af-facts,.af-picture{overflow-wrap:anywhere;box-sizing:border-box}@media(max-width:480px){.af-picture-buttons label{flex:1 1 100%}.af-report-panel{padding:15px}.af-app,.af-monitor{width:100%;min-width:0}}' + nl)
