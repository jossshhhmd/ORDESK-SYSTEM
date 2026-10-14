/* V2.620: Dorm page helpers - multi-select filter dropdowns and the import busy state. */
(() => {
    'use strict';

    const fields = () => document.querySelectorAll('.ms-field');

    function refresh(field) {
        const boxes = [...field.querySelectorAll('.ms-value input[type="checkbox"]')];
        const checked = boxes.filter(box => box.checked);
        const all = field.querySelector('[data-select-all]');
        if (all) all.checked = boxes.length > 0 && checked.length === boxes.length;
        const summary = field.querySelector('.ms-summary');
        if (!summary) return;
        if (!checked.length || checked.length === boxes.length) summary.textContent = field.dataset.allLabel || 'All';
        else if (checked.length <= 2) summary.textContent = checked.map(box => box.nextElementSibling.textContent).join(', ');
        else summary.textContent = checked.length + ' ' + (field.dataset.plural || 'Selected');
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('.ms-trigger');
        const inside = event.target.closest('.ms-field');
        fields().forEach(field => { if (field !== inside) field.classList.remove('open'); });
        if (trigger) { inside.classList.toggle('open'); return; }
    });

    document.addEventListener('change', event => {
        const field = event.target.closest('.ms-field');
        if (!field) return;
        if (event.target.matches('[data-select-all]')) {
            field.querySelectorAll('.ms-value input[type="checkbox"]').forEach(box => { box.checked = event.target.checked; });
        }
        refresh(field);
    });

    fields().forEach(refresh);

    document.querySelectorAll('form[data-busy-submit]').forEach(form => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('button[type="submit"]');
            if (button) { button.disabled = true; button.textContent = 'Working...'; }
        });
    });

    /* V2.621: optional Lower / Upper columns of the per-floor table, remembered per browser. */
    const splitTable = document.querySelector('[data-dorm-floor-table]');
    const splitBox = document.querySelector('[data-dorm-bedsplit]');
    if (splitTable && splitBox) {
        const key = 'ordesk.dorm.bedsplit.v621';
        let stored = '0';
        try { stored = localStorage.getItem(key) || '0'; } catch (_) { /* optional storage */ }
        const apply = on => { splitTable.classList.toggle('show-bedsplit', on); splitBox.checked = on; };
        apply(stored === '1');
        splitBox.addEventListener('change', () => {
            apply(splitBox.checked);
            try { localStorage.setItem(key, splitBox.checked ? '1' : '0'); } catch (_) { /* optional storage */ }
        });
    }
    /* V2.623: deleting a year asks you to type the year first. */
    document.querySelectorAll('.dorm-delete-form').forEach(form => {
        form.addEventListener('submit', event => {
            const year = form.dataset.deleteYear || '';
            const typed = window.prompt('This deletes all ' + year + ' beds, payments and collections (Undo in the import history can restore it). Type ' + year + ' to confirm:');
            if (typed === null || typed.trim() !== year) { event.preventDefault(); return; }
            form.querySelector('[name="confirm_year"]').value = typed.trim();
        });
    });
})();
