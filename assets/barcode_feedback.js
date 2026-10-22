/* patch-v2.697: delegated handlers survive ORDESK page updates. */
(() => {
    // patch-v2.700: previews and validation use the existing multipart feedback form.
    let previewUrls = [];
    const mib = bytes => `${(bytes / 1048576).toLocaleString(undefined, {maximumFractionDigits: 2})} MiB`;
    function photoError(input) {
        const files = [...input.files];
        if (files.length > Number(input.dataset.countLimit)) return `Select at most ${input.dataset.countLimit} photos. Remove some files and select again.`;
        for (const file of files) {
            if (!/\.(jpe?g|png|webp)$/i.test(file.name) || (file.type && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type))) return `${file.name}: use JPG/JPEG, PNG or WEBP. Convert other formats before selecting them.`;
            if (!file.size) return `${file.name} is empty. Select a valid image.`;
            if (file.size > Number(input.dataset.fileLimit)) return `${file.name}: resize to ${mib(Number(input.dataset.fileLimit))} or smaller and select again.`;
        }
        if (files.reduce((sum, file) => sum + file.size, 0) > Number(input.dataset.totalLimit)) return `Photos must total at most ${mib(Number(input.dataset.totalLimit))}. Resize photos or select fewer files.`;
        return '';
    }
    function releasePreviews() { previewUrls.forEach(url => URL.revokeObjectURL(url)); previewUrls = []; }
    function previewPhotos(input) {
        const form = input.closest('form'), gallery = form.querySelector('[data-bfi-previews]');
        if (!gallery) return;
        releasePreviews(); gallery.replaceChildren();
        const files = [...input.files], error = photoError(input);
        input.setAttribute('aria-invalid', error ? 'true' : 'false');
        form.querySelector('.bfi-message').textContent = error;
        form.querySelector('.bfi-selected').hidden = !files.length;
        form.querySelector('[data-bfi-photo-summary]').textContent = `${files.length} selected · ${mib(files.reduce((sum, file) => sum + file.size, 0))} combined. Select files again to replace this selection.`;
        if (error) return;
        for (const file of files) {
            const url = URL.createObjectURL(file); previewUrls.push(url);
            const figure = document.createElement('figure'), link = document.createElement('a');
            link.href = url; link.target = '_blank'; link.rel = 'noopener';
            const img = document.createElement('img'); img.src = url; img.alt = `Selected installation photo: ${file.name}`;
            const caption = document.createElement('figcaption'); caption.textContent = `${file.name} · ${mib(file.size)}`;
            img.addEventListener('error', () => { caption.textContent = `${file.name}: preview unavailable. Check that this is a valid image before submitting.`; });
            link.append(img, caption); figure.append(link); gallery.append(figure);
        }
    }
    window.addEventListener('pagehide', releasePreviews);
    'use strict';
    let timer, controller, sequence = 0, composing = false;
    function filters() { return document.getElementById('barcodeFilters'); }
    function message(text) {
        const status = document.getElementById('barcodeResultStatus');
        if (status) status.textContent = text;
    }
    async function search(url, updateHistory = true) {
        if (!filters()) return;
        clearTimeout(timer);
        const serial = ++sequence;
        controller?.abort(); controller = new AbortController();
        message('Loading requests…');
        try {
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'X-ORDESK-Live-Page': '1'}});
            if (!response.ok || response.redirected) throw new Error('request');
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = doc.getElementById('barcodeResults');
            if (!next) throw new Error('request');
            if (serial !== sequence) return;
            document.getElementById('barcodeResults')?.replaceWith(next);
            if (updateHistory) history.replaceState(null, '', url);
        } catch (error) {
            if (error.name !== 'AbortError' && serial === sequence) message('Unable to update requests. Change a filter or press Enter to retry.');
        }
    }
    function filterUrl() {
        const url = new URL(location.href); url.search = new URLSearchParams(new FormData(filters())).toString();
        url.hash = ''; return url;
    }
    function changed(immediate) {
        const form = filters(); if (!form) return;
        queueMicrotask(() => form.removeAttribute('data-ordesk-live-dirty'));
        clearTimeout(timer);
        // Invalidate an in-flight response immediately, including during the debounce interval.
        ++sequence; controller?.abort();
        if (!composing) timer = setTimeout(() => search(filterUrl()), immediate ? 0 : 300);
    }
    document.addEventListener('compositionstart', event => { if(event.target.id === 'barcodeSearch') composing = true; });
    document.addEventListener('compositionend', event => { if(event.target.id === 'barcodeSearch') { composing = false; changed(false); } });
    document.addEventListener('input', event => {
        if (event.target.closest('#barcodeFilters')) changed(false);
        if (event.target.closest('[data-bfi-form]')) event.target.closest('form').setAttribute('data-ordesk-live-dirty', '1');
    });
    document.addEventListener('change', event => {
        if (event.target.closest('#barcodeFilters') && event.target.tagName === 'SELECT') changed(true);
        if (event.target.closest('[data-bfi-form]')) event.target.closest('form').setAttribute('data-ordesk-live-dirty', '1');
        if (event.target.matches('#bfi-photos')) previewPhotos(event.target);
    });
    document.addEventListener('click', event => {
        if (event.target.closest('#barcodeClear')) {
            document.getElementById('barcodeSearch').value = ''; changed(true); document.getElementById('barcodeSearch').focus();
        }
        const link = event.target.closest('#barcodeResults .bfi-pagination a');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) { event.preventDefault(); search(link.href); }
    });
    document.addEventListener('ordesk:live-page-updated', () => { if(filters() && !composing) search(new URL(location.href), false); });
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (form.id === 'barcodeFilters') { event.preventDefault(); changed(true); return; }
        if (!form.matches('[data-bfi-form]')) return;
        event.preventDefault();
        if (form.dataset.saving === '1') return;
        const output = form.querySelector('.bfi-message');
        const data = new FormData(form);
        if (event.submitter?.name) data.set(event.submitter.name, event.submitter.value);
        const files = form.querySelector('input[type=file]');
        if (files) {
            const selected = [...files.files];
            data.set('feedback_photo_count', String(selected.length));
            const error = photoError(files);
            if (error) { output.textContent = error; files.setAttribute('aria-invalid', 'true'); files.focus(); return; }
            if (Number(data.get('installed_qty')) > 0 && !selected.length) { output.textContent = 'Add installation photos for this progress report.'; files.focus(); return; }
            const qty = Number(data.get('installed_qty')), qtyInput = form.querySelector('[name=installed_qty]');
            if (qty < Number(qtyInput.max) && !String(data.get('feedback_remarks') || '').trim()) {
                output.textContent = 'Explain the remaining labels or issues in Remarks.'; form.querySelector('[name=feedback_remarks]').focus(); return;
            }
        }
        if (data.get('action') === 'barcode_feedback_update' && !String(data.get('review_reason') || '').trim()) {
            output.textContent = 'Enter the reason for the requested update.'; form.querySelector('textarea').focus(); return;
        }
        form.dataset.saving = '1'; form.setAttribute('data-ordesk-live-dirty', '1');
        queueMicrotask(() => form.setAttribute('data-ordesk-live-dirty', '1'));
        const buttons = [...form.querySelectorAll('button')]; buttons.forEach(button => button.disabled = true);
        output.textContent = 'Saving…';
        try {
            const response = await fetch(location.href, {method: 'POST', body: data, credentials: 'same-origin',
                headers: {'X-ORDESK-Feedback': '1', 'X-Requested-With': 'XMLHttpRequest'}});
            if (response.status === 413) throw new Error('The server rejected the upload size. Select fewer or smaller photos. Ask your administrator to check the hosting request-size limit if this continues.');
            if (!(response.headers.get('Content-Type') || '').includes('application/json')) throw new Error('Your session or upload could not be confirmed. Keep this form open and try again, or refresh after saving your remarks.');
            const result = await response.json();
            if (!result.ok) throw new Error(result.message || 'Unable to save feedback. Please try again.');
            location.hash = 'installation-feedback'; location.reload();
        } catch (error) {
            output.textContent = error.message || 'Unable to save feedback. Please try again.';
            form.setAttribute('data-ordesk-live-dirty', '1');
            buttons.forEach(button => button.disabled = false); delete form.dataset.saving;
        }
    });
})();
