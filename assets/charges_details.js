(() => {
    'use strict';
    const form = document.getElementById('chargeForm');
    const type = document.getElementById('chargesType');
    if (!form || !type) return;

    const groups = [...form.querySelectorAll('[data-charge-type]')];
    const labels = {
        LOST_PRODUCT: 'Lost Product details',
        SR: 'SR details',
        ACCOUNTABILITY: 'Accountability details',
        OTHER_CHARGES: 'Other Charges details'
    };
    const general = groups.find(group => group.dataset.chargeType.includes('LOST_PRODUCT'));
    const code = general.querySelector('[name="code"]');
    const particular = general.querySelector('[name="particular"]');
    const particularLabel = particular.closest('.form-group').querySelector('label');
    const drafts = new Map();
    let previous = type.value;

    function remember(value) {
        if (!value) return;
        const group = groups.find(item => item.dataset.chargeType.split(' ').includes(value));
        if (group) drafts.set(value, [...group.querySelectorAll('input,select')].map(input => input.value));
    }

    function refresh(restore) {
        groups.forEach(group => {
            const active = group.dataset.chargeType.split(' ').includes(type.value);
            group.hidden = !active;
            group.disabled = !active;
            if (active && restore) {
                const values = drafts.get(type.value);
                group.querySelectorAll('input,select').forEach((input, index) => {
                    input.value = values ? values[index] : (input.name === 'quantity' ? '1' : '');
                });
            }
        });
        document.getElementById('chargeTypeHeading').textContent = labels[type.value] || 'Charge details';
        particular.required = type.value === 'ACCOUNTABILITY';
        particularLabel.textContent = particular.required ? 'Particular *' : 'Particular / Details';
        code.setCustomValidity('');
    }

    function validateDetails() {
        const needsDescription = ['LOST_PRODUCT', 'OTHER_CHARGES'].includes(type.value);
        code.setCustomValidity(needsDescription && !code.value.trim() && !particular.value.trim()
            ? 'Enter a code / description or particular / details.' : '');
    }

    type.addEventListener('change', () => {
        remember(previous);
        refresh(true);
        previous = type.value;
    });
    code.addEventListener('input', validateDetails);
    particular.addEventListener('input', validateDetails);
    form.querySelectorAll('button[name="save_mode"]').forEach(button => {
        button.addEventListener('click', validateDetails);
    });
    form.querySelectorAll('select').forEach(select => {
        const updateTitle = () => { select.title = select.selectedOptions[0]?.textContent.trim() || ''; };
        select.addEventListener('change', updateTitle);
        updateTitle();
    });
    refresh(false);
})();
