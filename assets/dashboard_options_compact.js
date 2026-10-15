/* V2.640: shorter Graph Options for every dashboard panel (Charges, Adjustment, Dorm).
   The controls are grouped into five fold-away sections - Chart, Period & Year, Data & Display, Colors, Sort & Highlight -
   and only one is open at a time. Each header shows what is chosen in it, so nothing is hidden from view.
   Nothing is removed or renamed: every control keeps its own attribute, so the chart scripts find it exactly as before.
   A control this script does not recognise stays where it was, visible. Reset graph always stays at the bottom. */
(function () {
    'use strict';
    var SECTIONS = [['chart', 'Chart'], ['period', 'Period & Year'], ['data', 'Data & Display'], ['colors', 'Colors'], ['more', 'Sort & Highlight']];
    var OPEN_KEY = 'ordesk.options.open';
    var open = 'chart';
    try { open = sessionStorage.getItem(OPEN_KEY) || 'chart'; } catch (error) { open = 'chart'; }

    function has(node, selector) { return !!(node.matches && node.matches(selector)) || !!(node.querySelector && node.querySelector(selector)); }
    function labelOf(node) {
        var label = node.querySelector && node.querySelector(':scope > .trend-control-label, :scope > span');
        return label ? (label.textContent || '').trim().toLowerCase() : '';
    }
    function classify(node) {
        if (node.hasAttribute('data-opt-sec-wrap')) return null;
        if (has(node, '[data-cov-reset], [data-aov-reset], .cov-reset, .aov-reset')) return null;
        if (node.matches('.cov-type-label') && !node.matches('[data-cov-topn-host]')) return 'chart';
        if (has(node, '[data-aov-type], [data-aov-bar-style], [data-aov-donut-style]')) return 'chart';
        if (has(node, '[data-aov-hi], [data-cov-hi-controls], [data-dashboard-sort], .dashboard-sort-control') || node.matches('[data-cov-hi-controls], .dashboard-sort-control')) return 'more';
        if (node.matches('details.charges-colors, .aov-colors') || has(node, '.aov-colors, details.charges-colors')) return 'colors';
        if (node.matches('.cov-option-links, .yr-switch') || has(node, '[data-year-switch-row], [data-aov-pmode], [data-aov-compare], [data-aov-pperiod-host], [data-aov-yview-host], [data-aov-ylayout-host], .trend-switch, [data-aov-period-picker]')) return 'period';
        if (node.matches('.charges-control, .cov-label-controls, [data-cov-topn-host]') || has(node, '[data-aov-metric], [data-aov-display], [data-charges-metric], [data-charges-display]')) return 'data';
        var label = labelOf(node);
        if (/^(chart|bar style|donut style)/.test(label)) return 'chart';
        if (/^(period|trend|year|months|quarters|periods|groups|show periods)/.test(label)) return 'period';
        if (/^(graph data|display|side axis|peso|value labels)/.test(label)) return 'data';
        return null;
    }
    function hiddenNode(node) { return !!(node.closest && node.closest('[hidden]')); }
    function summaryOf(wrap) {
        var parts = [];
        wrap.querySelectorAll(':scope > .opt-sec-body > *').forEach(function (unit) {
            if (hiddenNode(unit)) return;
            unit.querySelectorAll('select').forEach(function (select) {
                if (hiddenNode(select)) return;
                var option = select.options[select.selectedIndex];
                if (option) parts.push(option.textContent.trim());
            });
            unit.querySelectorAll('[aria-pressed="true"]').forEach(function (button) {
                if (hiddenNode(button)) return;
                var text = (button.firstChild && button.firstChild.nodeType === 3 ? button.firstChild.textContent : button.textContent).trim();
                if (text) parts.push(text);
            });
        });
        var seen = {}, unique = [];
        parts.forEach(function (part) { if (!seen[part]) { seen[part] = 1; unique.push(part); } });
        var text = unique.join(' · ');
        return text.length > 44 ? text.slice(0, 43) + '…' : text;
    }
    function refresh(body) {
        body.querySelectorAll(':scope [data-opt-sec-wrap]').forEach(function (wrap) {
            var small = wrap.querySelector(':scope > .opt-sec-head > small');
            if (small) { var summary = summaryOf(wrap); if (small.textContent !== summary) small.textContent = summary; }
            wrap.hidden = !wrap.querySelector(':scope > .opt-sec-body').children.length;
            wrap.classList.toggle('is-open', wrap.dataset.optSecWrap === open);
            var head = wrap.querySelector(':scope > .opt-sec-head');
            if (head) head.setAttribute('aria-expanded', String(wrap.dataset.optSecWrap === open));
        });
    }
    function organise(body) {
        var host = body.querySelector(':scope > .trend-toolbar') || body;
        var reset = host.querySelector(':scope > [data-cov-reset], :scope > [data-aov-reset], :scope > .cov-reset, :scope > .aov-reset');
        var wraps = {};
        SECTIONS.forEach(function (section) {
            var wrap = host.querySelector(':scope > [data-opt-sec-wrap="' + section[0] + '"]');
            if (!wrap) {
                wrap = document.createElement('div');
                wrap.className = 'opt-sec';
                wrap.setAttribute('data-opt-sec-wrap', section[0]);
                var head = document.createElement('button');
                head.type = 'button';
                head.className = 'opt-sec-head';
                head.setAttribute('data-opt-sec-head', section[0]);
                head.appendChild(document.createTextNode(section[1]));
                head.appendChild(document.createElement('small'));
                var inner = document.createElement('div');
                inner.className = 'opt-sec-body';
                wrap.appendChild(head);
                wrap.appendChild(inner);
                if (reset) host.insertBefore(wrap, reset); else host.appendChild(wrap);
            }
            wraps[section[0]] = wrap;
        });
        // Collect the loose controls: the container's children, and what sits inside the Charges controls block.
        var loose = [];
        Array.prototype.forEach.call(host.children, function (child) {
            if (child.hasAttribute('data-opt-sec-wrap')) return;
            if (child.classList.contains('charges-controls')) Array.prototype.forEach.call(child.children, function (inner) { loose.push(inner); });
            else loose.push(child);
        });
        loose.forEach(function (unit) {
            var key = classify(unit);
            if (key && wraps[key]) wraps[key].querySelector(':scope > .opt-sec-body').appendChild(unit);
        });
        refresh(body);
    }
    function install() {
        document.querySelectorAll('.cov-options-body, .adjustment-graph-options-body').forEach(function (body) {
            if (body.__optBusy) return;
            body.__optBusy = true;
            try { organise(body); } finally { body.__optBusy = false; }
            if (!body.__optWatch && typeof MutationObserver !== 'undefined') {
                body.__optWatch = true;
                var timer = 0;
                new MutationObserver(function () {
                    window.clearTimeout(timer);
                    timer = window.setTimeout(function () {
                        if (body.__optBusy) return;
                        body.__optBusy = true;
                        try { organise(body); } finally { body.__optBusy = false; }
                    }, 50);
                }).observe(body, {childList: true, subtree: true});
            }
        });
    }
    document.addEventListener('click', function (event) {
        var head = event.target.closest && event.target.closest('[data-opt-sec-head]');
        if (head) {
            var key = head.getAttribute('data-opt-sec-head');
            open = open === key ? '' : key;
            try { sessionStorage.setItem(OPEN_KEY, open); } catch (error) { /* a convenience only */ }
            document.querySelectorAll('.cov-options-body, .adjustment-graph-options-body').forEach(refresh);
            return;
        }
        var body = event.target.closest && event.target.closest('.cov-options-body, .adjustment-graph-options-body');
        if (body) window.setTimeout(function () { refresh(body); }, 0);
    });
    document.addEventListener('change', function (event) {
        var body = event.target.closest && event.target.closest('.cov-options-body, .adjustment-graph-options-body');
        if (body) window.setTimeout(function () { refresh(body); }, 0);
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { window.setTimeout(install, 120); });
    else window.setTimeout(install, 120);
    window.addEventListener('load', function () { window.setTimeout(install, 200); });
    // Tab loaders swap whole dashboards in; look again when new options appear.
    if (typeof MutationObserver !== 'undefined') {
        var page = document.body;
        var later = 0;
        new MutationObserver(function () { window.clearTimeout(later); later = window.setTimeout(install, 150); }).observe(page, {childList: true, subtree: true});
    }
})();
