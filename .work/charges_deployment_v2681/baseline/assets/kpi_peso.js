/* V2.620: Peso sign ON/OFF for the Overview KPI strip. Presentation only: the amounts stay in the page,
   only the peso glyph in the visible text is hidden or restored. The choice is shared with Company KPI Cards. */
(function () {
    'use strict';
    var panel = document.querySelector('.approved-kpi-panel[data-cov-kpis]');
    var heading = panel && panel.querySelector('.cov-kpi-heading');
    if (!panel || !heading) return;
    var KEY = 'ordesk.kpiPeso.v1', SIGN = '₱';
    var originals = new WeakMap();
    var on = true;
    try { on = (window.ORDESKPrefs||localStorage).getItem(KEY) !== 'off'; } catch (error) { /* default ON */ }

    function textNodes() {
        var nodes = [], walker = document.createTreeWalker(panel, NodeFilter.SHOW_TEXT, null);
        while (walker.nextNode()) { if (!heading.contains(walker.currentNode)) nodes.push(walker.currentNode); }
        return nodes;
    }
    function apply() {
        textNodes().forEach(function (node) {
            if (!originals.has(node) && node.nodeValue.indexOf(SIGN) === -1) return;
            if (!originals.has(node)) originals.set(node, node.nodeValue);
            var original = originals.get(node);
            node.nodeValue = on ? original : original.split(SIGN).join('');
        });
        panel.setAttribute('data-kpi-peso', on ? 'on' : 'off');
        group.querySelectorAll('button').forEach(function (button) {
            button.setAttribute('aria-pressed', String(button.getAttribute('data-kpi-peso-btn') === (on ? 'on' : 'off')));
        });
    }
    var group = document.createElement('div');
    group.className = 'kpi-peso-segment';
    group.setAttribute('role', 'group');
    group.setAttribute('aria-label', 'Peso sign');
    group.innerHTML = '<button type="button" data-kpi-peso-btn="on">' + SIGN + ' ON</button><button type="button" data-kpi-peso-btn="off">' + SIGN + ' OFF</button>';
    heading.appendChild(group);
    group.addEventListener('click', function (event) {
        var button = event.target.closest('[data-kpi-peso-btn]');
        if (!button) return;
        on = button.getAttribute('data-kpi-peso-btn') !== 'off';
        try { (window.ORDESKPrefs||localStorage).setItem(KEY, on ? 'on' : 'off'); } catch (error) { /* not remembered */ }
        apply();
    });
    apply();
})();
