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
    const company = form.querySelector('[name="company"]');
    const originalCompanies = [...company.options].map(option => option.value).filter(Boolean);
    const hoDepartments = JSON.parse(document.getElementById('chargesHoDepartments')?.textContent || '{}');
    const loc = document.getElementById('acdLocation');
    const locError = document.getElementById('acdLocError');
    const hidArea = document.getElementById('acdAreaValue');
    const hidBranch = document.getElementById('acdBranchValue');
    const dept = document.getElementById('acdDepartment');
    const sec = document.getElementById('acdSection');
    const secGroup = document.getElementById('acdSectionGroup');
    const areaSel = document.getElementById('acdArea');
    const branchSel = document.getElementById('acdBranch');
    const locButtons = [...form.querySelectorAll('.acd-loc')];
    const codes = Object.keys(catalog.branches).sort((a, b) => a.localeCompare(b));
    let companyLocked = false;

    function sync() {
        if (!hidArea || !hidBranch) return;
        if (loc.value === 'HO') { hidArea.value = dept.value ? 'H.O' : ''; hidBranch.value = sec.value || dept.value; }
        else { hidArea.value = areaSel.value; hidBranch.value = branchSel.value; }
    }

    function deptSections() {
        const list = hoDepartments[dept.value] || [];
        options(sec, list, '', 'Select Section');
        secGroup.hidden = loc.value !== 'HO' || !list.length;
    }

    function branchOptions(initial = false) {
        const selected = branchSel.value;
        const available = codes.filter(code => areaSel.value && catalog.branches[code].area === areaSel.value && (!group.value || catalog.branches[code].group === group.value));
        options(branchSel, available, selected, 'Select Branch', initial && !catalog.branches[selected]);
    }

    function applyBranch() {
        const mapped = loc.value === 'RETAIL' ? catalog.branches[branchSel.value] : null;
        if (mapped) {
            group.value = mapped.group;
            options(company, [mapped.company], mapped.company, 'Select Company');
            companyLocked = true;
        } else if (companyLocked) {
            options(company, originalCompanies, '', 'Select Company');
            companyLocked = false;
        }
        group.title = group.selectedOptions[0]?.textContent.trim() || '';
    }

    function setLocation(value, reset) {
        loc.value = value;
        locButtons.forEach(button => button.setAttribute('aria-pressed', button.dataset.loc === value ? 'true' : 'false'));
        form.querySelectorAll('[data-loc-field]').forEach(block => {
            const show = block.dataset.locField === value;
            block.hidden = !show;
            block.querySelectorAll('select').forEach(select => {
                select.disabled = !show || select.dataset.locked === '1';
                select.required = show && select.dataset.locked !== '1';
            });
        });
        if (reset) {
            dept.value = ''; areaSel.value = '';
            options(branchSel, [], '', 'Select Branch');
        }
        deptSections();
        applyBranch();
        sync();
        if (locError) locError.hidden = true;
    }

    if (loc && dept && sec && secGroup && areaSel && branchSel) {
        const startSection = sec.value;
        locButtons.forEach(button => button.addEventListener('click', () => {
            if (!button.disabled && button.dataset.loc !== loc.value) setLocation(button.dataset.loc, true);
        }));
        dept.addEventListener('change', () => { deptSections(); sync(); });
        sec.addEventListener('change', sync);
        areaSel.addEventListener('change', () => { branchOptions(); applyBranch(); sync(); });
        branchSel.addEventListener('change', () => { applyBranch(); sync(); });
        group.addEventListener('change', () => { branchOptions(); sync(); });
        form.addEventListener('submit', event => {
            sync();
            if (!loc.value) {
                event.preventDefault();
                if (locError) locError.hidden = false;
                locButtons.find(button => !button.disabled)?.focus();
            }
        });
        // Native validation blocks 'submit' while other fields are empty, so check Location on the button click too.
        form.querySelectorAll('button:not([type="button"]),input[type="submit"]').forEach(button => button.addEventListener('click', event => {
            sync();
            if (!loc.value) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (locError) locError.hidden = false;
                locButtons.find(b => !b.disabled)?.focus();
            }
        }, true));
        deptSections();
        sec.value = startSection;
        // initial pass keeps a saved company; Retail branch only maps group/company when the user changes it
        group.title = group.selectedOptions[0]?.textContent.trim() || '';
        sync();
    }
    refresh(initial, true);
})();
