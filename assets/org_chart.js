/* Org Chart confirm popups (native <dialog>). */
document.addEventListener('click', function (e) {
    var open = e.target.closest('[data-dlg]');
    if (open) {
        var dlg = document.getElementById(open.dataset.dlg), picked = document.querySelector('#orgc-level input:checked'), slot = dlg.querySelector('[data-new]');
        if (slot && picked) slot.textContent = picked.dataset.label;
        // Same level: nothing to confirm, the server answers "No change".
        if (slot && picked && picked.defaultChecked) picked.form.requestSubmit();
        else dlg.showModal();
    }
    var close = e.target.closest('[data-close]');
    if (close) close.closest('dialog').close();
});
