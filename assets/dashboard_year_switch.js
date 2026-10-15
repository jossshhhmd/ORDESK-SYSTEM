/* V2.629: Year row inside every dashboard panel's Graph Options (Charges and Adjustment).
   The year is a page-wide filter: choosing it reloads the dashboard with the new year(s) and keeps every other filter,
   the tab and the panel position. The years and the kind of page come from data-year-switch on the dashboard root.
   V2.635: the order the years are chosen in is the order they are shown in (2025 then 2026, or 2026 then 2025),
   with a Swap button; the chips show the order number when two or more years are picked. */
(function () {
    'use strict';
    var root = document.querySelector('[data-year-switch]');
    if (!root) return;
    var config;
    try { config = JSON.parse(root.getAttribute('data-year-switch') || '{}'); } catch (error) { return; }
    var years = Array.isArray(config.years) ? config.years.map(Number).filter(Boolean) : [];
    var current = Array.isArray(config.selected) ? config.selected.map(Number).filter(Boolean) : [];
    if (years.length < 1) return;
    years.sort(function (a, b) { return b - a; });
    var start = current.length ? current : [years[0]];
    var pending = start.slice();
    // V2.636: config.single = one year at a time (Dorm); the Company KPI Cards options and the Dorm panels get the row too.
    var single = !!config.single;
    var SCROLL_KEY = 'ordesk.yearSwitch.panel';

    function sameAsCurrent() {
        return pending.join(',') === start.join(',');
    }
    function nodeOf(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }
    function sync() {
        document.querySelectorAll('[data-year-switch-row]').forEach(function (row) {
            row.querySelectorAll('[data-year-chip]').forEach(function (chip) {
                var position = pending.indexOf(Number(chip.dataset.yearChip));
                chip.setAttribute('aria-pressed', String(position >= 0));
                var badge = chip.querySelector('.yr-order');
                if (badge) badge.textContent = position >= 0 && pending.length > 1 ? String(position + 1) : '';
            });
            var apply = row.querySelector('[data-year-apply]');
            if (apply) apply.disabled = sameAsCurrent();
            var swap = row.querySelector('[data-year-swap]');
            if (swap) swap.disabled = pending.length < 2;
            var order = row.querySelector('[data-year-order]');
            if (order) order.textContent = pending.length > 1 ? 'Shown as ' + pending.join(' → ') : '';
        });
    }
    function clearYears(params) {
        // V2.642: years can sit in the address as year, year[], years[], years[0], years[1] ... and year_order; remove every spelling.
        Array.from(params.keys()).forEach(function (name) { if (/^(years?|year_order)(\[.*\])?$/.test(name)) params.delete(name); });
    }
    function targetUrl() {
        var url = new URL(window.location.href);
        var params = url.searchParams;
        clearYears(params);
        var chosen = pending.slice();
        if (config.kind === 'dorm' || config.kind === 'single') {
            params.set('year', String(chosen[0]));
        } else if (config.kind === 'adjustment') {
            params.delete('year'); params.delete('years[]'); params.delete('years'); params.delete('year_order');
            params.set('year', String(Math.max.apply(null, chosen)));
            params.set('period_mode', 'multi');
            chosen.forEach(function (year) { params.append('years[]', String(year)); });
            params.set('year_order', chosen.join(','));
        } else {
            params.delete('year[]'); params.delete('year');
            chosen.forEach(function (year) { params.append('year[]', String(year)); });
            params.set('filters_submitted', '1');
        }
        url.hash = '';
        return url;
    }
    function apply(panel) {
        if (!pending.length || sameAsCurrent()) return;
        try {
            var key = panel && (panel.dataset.chargesPanel || panel.id);
            if (key) sessionStorage.setItem(SCROLL_KEY, key);
        } catch (error) { /* the panel position is a convenience only */ }
        window.location.assign(targetUrl().toString());
    }
    function build(panel) {
        var row = nodeOf('div', 'yr-switch');
        row.setAttribute('data-year-switch-row', '1');
        row.appendChild(nodeOf('span', 'yr-label', 'Year'));
        var chips = nodeOf('div', 'yr-chips');
        chips.setAttribute('role', 'group');
        chips.setAttribute('aria-label', 'Years');
        years.forEach(function (year) {
            var chip = nodeOf('button', 'yr-chip', String(year));
            chip.type = 'button';
            chip.dataset.yearChip = String(year);
            chip.appendChild(nodeOf('span', 'yr-order', ''));
            chips.appendChild(chip);
        });
        row.appendChild(chips);
        var swap = single ? null : nodeOf('button', 'yr-swap', '⇄ Swap');
        if (swap) {
        swap.type = 'button';
        swap.title = 'Reverse the order of the chosen years';
        swap.setAttribute('data-year-swap', '1');
        row.appendChild(swap);
        }
        var button = nodeOf('button', 'yr-apply', 'Apply');
        button.type = 'button';
        button.setAttribute('data-year-apply', '1');
        row.appendChild(button);
        if (!single) {
            var order = nodeOf('small', 'yr-note yr-order-note', '');
            order.setAttribute('data-year-order', '1');
            row.appendChild(order);
        }
        row.appendChild(nodeOf('small', 'yr-note', single ? 'Applies to the whole dashboard. Pick the year to show.' : 'Applies to the whole dashboard. Tap the years in the order you want them shown; Swap reverses it.'));
        row.addEventListener('click', function (event) {
            var chip = event.target.closest('[data-year-chip]');
            if (chip) {
                var year = Number(chip.dataset.yearChip);
                var position = pending.indexOf(year);
                if (single) pending = [year];
                else if (position >= 0) { if (pending.length > 1) pending.splice(position, 1); } else pending.push(year);
                sync();
                return;
            }
            if (event.target.closest('[data-year-swap]')) { pending.reverse(); sync(); return; }
            if (event.target.closest('[data-year-apply]')) apply(panel);
        });
        return row;
    }
    function install() {
        document.querySelectorAll('.cov-options-body, .adjustment-graph-options-body, .ccs-pop').forEach(function (body) {
            if (body.querySelector('[data-year-switch-row]')) return;
            var panel = body.closest('section');
            var anchor = body.classList.contains('ccs-pop') ? body.firstChild : body.querySelector('.cov-option-links');
            if (!anchor) {
                var period = body.querySelector('[data-aov-pmode], [data-aov-metric]');
                anchor = period ? period.closest('.trend-control') : null;
            }
            var row = build(panel);
            if (anchor) anchor.parentNode.insertBefore(row, anchor); else body.appendChild(row);
        });
        sync();
    }
    function restorePosition() {
        var key = null;
        try { key = sessionStorage.getItem(SCROLL_KEY); sessionStorage.removeItem(SCROLL_KEY); } catch (error) { key = null; }
        if (!key) return;
        var target = document.querySelector('[data-charges-panel="' + key.replace(/"/g, '') + '"]') || document.getElementById(key);
        if (target && target.scrollIntoView) target.scrollIntoView({block: 'start'});
    }
    var timer = 0;
    function schedule() { window.clearTimeout(timer); timer = window.setTimeout(install, 60); }
    install();
    window.setTimeout(restorePosition, 250);
    if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(schedule).observe(root, {childList: true, subtree: true});
    }
})();
