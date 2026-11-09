/* Stock Transfer: add/remove item rows, With/Without item panels. No dependencies. */
(function () {
    'use strict';
    document.addEventListener('click', function (e) {
        var add = e.target.closest('[data-add-row]');
        if (add) {
            var box = add.closest('[data-items]'), tpl = box && box.querySelector('[data-row-template]');
            if (tpl) { box.querySelector('[data-rows]').appendChild(tpl.content.cloneNode(true)); var inputs = box.querySelectorAll('[data-row]'); inputs[inputs.length - 1].querySelector('input[name="item_name[]"]').focus(); }
            return;
        }
        var rm = e.target.closest('[data-remove-row]');
        if (rm) {
            var rows = rm.closest('[data-rows]'); // keep one row so the form never has zero lines
            if (rows && rows.children.length > 1) rm.closest('[data-row]').remove();
            else if (rows) rm.closest('[data-row]').querySelectorAll('input').forEach(function (i) { if (i.name !== 'item_unit[]') i.value = ''; });
        }
    });
    function sync(form) {
        var chosen = form.querySelector('input[name="mode"]:checked');
        form.querySelectorAll('[data-mode-panel]').forEach(function (panel) {
            var on = chosen && panel.getAttribute('data-mode-panel') === chosen.value;
            panel.hidden = !on;
            panel.querySelectorAll('input,textarea,select').forEach(function (el) { el.disabled = !on; }); // hidden panels are not submitted or validated
        });
    }
    var modal = document.getElementById('stxCourierModal'), pending = null;
    function field(form, name) {
        var h = form.querySelector('input[type=hidden][name="' + name + '"]');
        if (!h) { h = document.createElement('input'); h.type = 'hidden'; h.name = name; form.appendChild(h); }
        return h;
    }
    function closeModal() { if (modal) modal.hidden = true; pending = null; }
    function showName() {
        var v = (modal.querySelector('input[name="courier_choice"]:checked') || {}).value;
        modal.querySelectorAll('[data-cname-for]').forEach(function (w) { w.hidden = w.getAttribute('data-cname-for') !== v; });
    }
    document.querySelectorAll('[data-mode-form]').forEach(function (form) {
        form.addEventListener('change', function (e) { if (e.target.name === 'mode') sync(form); });
        sync(form);
        // Sending asks for the courier first; the form posts only after Confirm Dispatch.
        form.addEventListener('submit', function (e) {
            if (!modal || form.dataset.courierOk === '1') return;
            e.preventDefault(); pending = form;
            var err = document.getElementById('stxCourierErr'); err.hidden = true;
            modal.hidden = false;
        });
    });
    if (modal) {
        modal.addEventListener('change', showName);
        modal.addEventListener('click', function (e) {
            if (e.target === modal || e.target.closest('[data-courier-cancel]')) return closeModal();
            if (!e.target.closest('[data-courier-confirm]') || !pending) return;
            var pick = modal.querySelector('input[name="courier_choice"]:checked'), err = document.getElementById('stxCourierErr');
            var wrap = pick && modal.querySelector('[data-cname-for="' + pick.value + '"]'), name = wrap ? wrap.querySelector('input').value.trim() : '';
            if (!pick) { err.textContent = 'Choose how this will be delivered.'; err.hidden = false; return; }
            if (wrap && !name) { err.textContent = 'Enter the name of the person delivering.'; err.hidden = false; wrap.querySelector('input').focus(); return; }
            field(pending, 'courier').value = pick.value; field(pending, 'courier_name').value = name;
            var f = pending; f.dataset.courierOk = '1'; closeModal(); f.requestSubmit();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) closeModal(); });
    }
})();
