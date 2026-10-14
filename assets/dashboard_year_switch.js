/* V2.629: Year row inside every dashboard panel's Graph Options (Charges and Adjustment).
   The year is a page-wide filter: choosing it reloads the dashboard with the new year(s) and keeps every other filter,
   the tab and the panel position. The years and the kind of page come from data-year-switch on the dashboard root. */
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
    var pending = new Set(current.length ? current : [years[0]]);
    var SCROLL_KEY = 'ordesk.yearSwitch.panel';

    function sameAsCurrent() {
        var now = Array.from(pending).sort().join(',');
        return now === current.slice().sort(function (a, b) { return a - b; }).join(',');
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
                chip.setAttribute('aria-pressed', String(pending.has(Number(chip.dataset.yearChip))));
            });
            var apply = row.querySelector('[data-year-apply]');
            if (apply) apply.disabled = sameAsCurrent();
        });
    }
    function targetUrl() {
        var url = new URL(window.location.href);
        var params = url.searchParams;
        var chosen = Array.from(pending).sort(function (a, b) { return b - a; });
        if (config.kind === 'adjustment') {
            params.delete('year'); params.delete('years[]'); params.delete('years');
            params.set('year', String(chosen[0]));
            params.set('period_mode', 'multi');
            chosen.forEach(function (year) { params.append('years[]', String(year)); });
        } else {
            params.delete('year[]'); params.delete('year');
            chosen.forEach(function (year) { params.append('year[]', String(year)); });
            params.set('filters_submitted', '1');
        }
        url.hash = '';
        return url;
    }
    function apply(panel) {
        if (!pending.size || sameAsCurrent()) return;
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
            chips.appendChild(chip);
        });
        row.appendChild(chips);
        var button = nodeOf('button', 'yr-apply', 'Apply');
        button.type = 'button';
        button.setAttribute('data-year-apply', '1');
        row.appendChild(button);
        row.appendChild(nodeOf('small', 'yr-note', 'Applies to the whole dashboard. Pick two or more years to compare.'));
        row.addEventListener('click', function (event) {
            var chip = event.target.closest('[data-year-chip]');
            if (chip) {
                var year = Number(chip.dataset.yearChip);
                if (pending.has(year)) { if (pending.size > 1) pending.delete(year); } else pending.add(year);
                sync();
                return;
            }
            if (event.target.closest('[data-year-apply]')) apply(panel);
        });
        return row;
    }
    function install() {
        document.querySelectorAll('.cov-options-body, .adjustment-graph-options-body').forEach(function (body) {
            if (body.querySelector('[data-year-switch-row]')) return;
            var panel = body.closest('section');
            var anchor = body.querySelector('.cov-option-links');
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
