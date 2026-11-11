(() => {
    'use strict';
    const form = document.getElementById('chargeForm');
    const type = document.getElementById('chargesType');
    if (!form || !type) return;
    const catalog = JSON.parse(document.getElementById('chargesEntryCatalog').textContent);
    const initial = JSON.parse(document.getElementById('chargesInitialItems').textContent);
    const container = document.getElementById('chargeItems');
    const section = document.getElementById('chargeItemsSection');
    const total = document.getElementById('acd_charge_amount');
    const status = document.getElementById('chargeItemStatus');
    const add = document.getElementById('addChargeItem');
    const labels = {LOST_PRODUCT: 'Lost Product', SR: 'SR', ACCOUNTABILITY: 'Accountability', OTHER_CHARGES: 'Other Charges'};
    const drafts = new Map();
    let previous = type.value;
    let sequence = 0;
    function options(select, values, selected, placeholder, preserveSaved = false) {
        const fragment = document.createDocumentFragment();
        fragment.append(new Option(placeholder, ''));
        values.forEach(value => fragment.append(new Option(value, value)));
        if (preserveSaved && selected && !values.includes(selected)) {
            fragment.append(new Option(`${selected} (saved)`, selected));
        }
        select.replaceChildren(fragment);
        select.value = values.includes(selected) || preserveSaved ? selected : '';
        select.title = select.selectedOptions[0]?.textContent.trim() || '';
    }


    function readRows() {
        return [...container.children].map(row => Object.fromEntries([...row.querySelectorAll('[data-item-field]')].map(input => [input.dataset.itemField, input.value])));
    }

    function scaled(value) {
        if (!/^\d{1,7}(?:\.\d{1,2})?$/.test(value)) return null;
        const parts = value.split('.');
        return BigInt(parts[0]) * 100n + BigInt((parts[1] || '').padEnd(2, '0'));
    }
    function money(cents) {
        return `${cents / 100n}.${String(cents % 100n).padStart(2, '0')}`;
    }
    function recalculate() {
        document.getElementById('chargeItemCount').value = String(container.children.length);
        let sum = 0n;
        let complete = true;
        [...container.children].forEach((row, index) => {
            row.querySelector('h4').textContent = `Item ${index + 1}`;
            row.querySelector('button').disabled = container.children.length === 1;
            row.querySelectorAll('[data-item-field]').forEach(input => { input.name = `items[${index}][${input.dataset.itemField}]`; });
            const amount = row.querySelector('[data-item-field="amount"]');
            let cents;
            if (type.value === 'SR') cents = scaled(amount.value);
            else {
                const quantity = scaled(row.querySelector('[data-item-field="quantity"]').value);
                const price = scaled(row.querySelector('[data-item-field="unit_price"]').value);
                cents = quantity !== null && price !== null ? (quantity * price + 50n) / 100n : null;
                amount.value = cents !== null ? money(cents) : '';
            }
            if (cents === null || cents <= 0n) complete = false;
            else sum += cents;
            const code = row.querySelector('[data-item-field="code"]');
            const particular = row.querySelector('[data-item-field="particular"]');
            if (code) code.setCustomValidity(type.value !== 'ACCOUNTABILITY' && !code.value.trim() && !particular.value.trim() ? 'Enter a code / description or particular / details.' : '');
        });
        total.value = container.children.length && complete ? money(sum) : '';
        add.disabled = container.children.length >= 100;
        status.textContent = container.children.length ? `${container.children.length} item(s) · ${complete ? 'Total updated' : 'Complete every item amount'}` : '';
    }

    function itemRow(saved = {}, preserve = false) {
        const row = document.createElement('div');
        row.className = 'acd-item';
        const head = document.createElement('div');
        head.className = 'acd-item-head';
        const heading = document.createElement('h4');
        const remove = document.createElement('button');
        remove.type = 'button'; remove.className = 'btn btn-light'; remove.textContent = 'Remove Item';
        remove.addEventListener('click', () => { row.remove(); recalculate(); });
        head.append(heading, remove); row.append(head);
        const grid = document.createElement('div'); grid.className = 'form-grid'; row.append(grid);
        const categories = catalog.categories[type.value] || {};
        function field(name, labelText, kind = 'text', required = false, choices = null, readonly = false) {
            const wrapper = document.createElement('div'); wrapper.className = 'form-group';
            const label = document.createElement('label'); label.textContent = labelText + (required ? ' *' : '');
            const input = document.createElement(choices ? 'select' : 'input');
            input.id = `chargeItemField${++sequence}`; label.htmlFor = input.id;
            input.dataset.itemField = name; input.required = required; input.readOnly = readonly;
            if (choices) options(input, choices, String(saved[name] ?? ''), 'Select Category', preserve);
            else {
                input.type = kind;
                if (kind === 'number') { input.min = '0.01'; input.max = '9999999.99'; input.step = '0.01'; }
                else input.maxLength = ['code','particular'].includes(name) ? 255 : 180;
                input.value = saved[name] ?? (name === 'quantity' ? '1' : '');
            }
            if (readonly) input.removeAttribute('max');
            input.addEventListener('input', recalculate);
            input.addEventListener('change', () => { input.title = input.value; recalculate(); });
            input.title = input.value;
            wrapper.append(label, input); grid.append(wrapper);
        }
        if (type.value === 'SR') {
            field('negative_category', 'Negative Variance Category', 'text', false, categories.negative || []);
            field('code_negative', 'Negative Variance Code', 'text', true);
            field('qty_negative', 'Negative Quantity', 'number', true);
            field('positive_category', 'Positive Variance Category', 'text', false, categories.positive || []);
            field('code_positive', 'Positive Variance Code', 'text', true);
            field('qty_positive', 'Positive Quantity', 'number', true);
            field('amount', 'Amount', 'number', true);
        } else {
            field('detail_category', 'Category', 'text', false, categories.detail || []);
            field('code', 'Code / Description');
            field('particular', 'Particular / Details', 'text', type.value === 'ACCOUNTABILITY');
            field('quantity', 'Quantity', 'number', true);
            field('unit_price', 'Unit Price', 'number', true);
            field('amount', 'Item Amount', 'number', false, null, true);
        }
        container.append(row);
    }
    function refresh(rows = [], preserve = false) {
        container.replaceChildren();
        const na = type.value === 'NOT_APPLICABLE';
        section.hidden = !type.value || na; section.disabled = !type.value || na;
        document.getElementById('chargeTypeHeading').textContent = `${labels[type.value] || 'Charge'} items`;
        document.getElementById('itemInstructions').textContent = type.value === 'SR' ? 'Enter the Amount for each SR item. Total Charge Amount adds these amounts.' : 'Item Amount = Quantity × Unit Price. Total Charge Amount adds all item amounts.';
        if (type.value && !na) (rows.length ? rows : [{}]).forEach(row => itemRow(row, preserve));
        recalculate();
        if (na) total.value = '0.00'; // N/A = cancelled, no amount
    }
    type.addEventListener('change', () => {
        if (previous) drafts.set(previous, readRows());
        refresh(drafts.get(type.value) || [], true);
        previous = type.value;
    });
    add.addEventListener('click', () => { if (container.children.length < 100) { itemRow(); recalculate(); container.lastElementChild.querySelector('select, input').focus(); } });
    form.addEventListener('submit', event => {
        recalculate();
        if (type.value === 'NOT_APPLICABLE') { if (!form.reportValidity()) event.preventDefault(); return; }
        if (!total.value || !form.reportValidity()) { event.preventDefault(); status.textContent = 'Complete the required fields and amount for every item.'; }
    });
    const group = form.querySelector('[name="business_group"]');
    const branch = form.querySelector('[name="branch_section"]');
    const area = form.querySelector('[name="area_ho"]');
    const company = form.querySelector('[name="company"]');
    const originalAreas = [...area.options].map(option => option.value).filter(Boolean);
    const originalCompanies = [...company.options].map(option => option.value).filter(Boolean);
    const codes = Object.keys(catalog.branches).sort((a, b) => a.localeCompare(b));

    function applyBranch(initial = false) {
        const mapped = catalog.branches[branch.value];
        if (mapped) {
            group.value = mapped.group;
            options(area, [mapped.area], mapped.area, 'Select Area / H.O');
            options(company, [mapped.company], mapped.company, 'Select Company');
        } else {
            options(area, originalAreas, initial ? area.value : '', 'Select Area / H.O', initial);
            options(company, originalCompanies, initial ? company.value : '', 'Select Company', initial);
        }
        group.title = group.selectedOptions[0]?.textContent.trim() || '';
    }

    function branchOptions(initial = false) {
        const selected = branch.value;
        const available = codes.filter(code => !group.value || catalog.branches[code].group === group.value);
        options(branch, available, selected, 'Select Branch / Section', initial && !catalog.branches[selected]);
    }

    group.addEventListener('change', () => {
        branchOptions();
        applyBranch();
    });
    branch.addEventListener('change', () => {
        applyBranch();
        branchOptions();
    });
    applyBranch(true);
    branchOptions(true);
    refresh(initial, true);
})();
