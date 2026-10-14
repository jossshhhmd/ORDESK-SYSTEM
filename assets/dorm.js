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
})();
