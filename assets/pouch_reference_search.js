/* ORDESK patch-v2.696: effective Stock Control Delivery Workspace only. */
(function () {
    'use strict';
    let tab = window.location.hash.slice(1) || 'all';
    let branch = new URL(window.location.href).searchParams.get('pouch_branch') || 'ALL';
    let query = null;
    let timer;
    let composing = false;
    let indexSource = null;
    let index = {};
    let lastMatches = null;
    const input = () => document.getElementById('pouchReferenceQuery');
    const all = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const lower = value => String(value || '').toLowerCase();
    // Strip only an optional reference prefix followed by digits; never parse numbers.
    const reference = value => lower(value).trim().replace(/^ref\s*#?\s*(?=\d)/i, '');
    const hasValue = (selector, key, value) => all(selector).some(node => node.dataset[key] === value);

    function saveUrl() {
        const url = new URL(window.location.href);
        const value = input() ? input().value.trim() : (query || '').trim();
        if (value) url.searchParams.set('pouch_search', value);
        else url.searchParams.delete('pouch_search');
        if (branch !== 'ALL') url.searchParams.set('pouch_branch', branch);
        else url.searchParams.delete('pouch_branch');
        url.hash = tab;
        window.history.replaceState(window.history.state, '', url);
        const field = document.querySelector('#pouchAdvancedFilters [name="pouch_branch"]');
        if (field) field.value = branch;
    }

    function visibleIds(root) {
        return new Set(all('[data-pouch-row]', root).filter(row => !row.hidden).map(row => row.dataset.pouchRow));
    }

    function showRows(matches, searching) {
        all('[data-pouch-row]').forEach(row => { row.hidden = !matches.has(row.dataset.pouchRow); });
        all('.tab-section table').forEach(table => {
            if (table.closest('#tab-history')) return;
            const body = table.tBodies[0];
            if (!body) return;
            const rows = all('[data-pouch-row]', body);
            const existingEmpty = all('td.empty', body).map(cell => cell.parentElement);
            let empty = existingEmpty.find(row => row.hasAttribute('data-pouch-search-empty'));
            if (!empty && rows.length) {
                empty = body.insertRow();
                empty.dataset.pouchSearchEmpty = '1';
                const cell = empty.insertCell();
                cell.colSpan = table.tHead ? table.tHead.rows[0].cells.length : 9;
                cell.className = 'empty';
            }
            existingEmpty.filter(row => row !== empty).forEach(row => { row.hidden = rows.length > 0; });
            if (empty) {
                empty.cells[0].textContent = searching ? 'No pouches match this search in this view.' : 'No pouch records found in this view.';
                empty.hidden = rows.some(row => !row.hidden);
            }
        });
        const active = new Set();
        const archived = new Set();
        const statuses = {};
        matches.forEach(id => {
            const record = index[id];
            if (!record) return;
            (record.status === 'ARCHIVED' ? archived : active).add(id);
            statuses[record.status] = (statuses[record.status] || 0) + 1;
        });
        all('[data-pouch-active-count]').forEach(node => { node.textContent = active.size; });
        all('[data-pouch-status-count]').forEach(node => { node.textContent = statuses[node.dataset.pouchStatusCount] || 0; });
        ['all', 'secondary', 'archived'].forEach(name => {
            const section = document.getElementById('tab-' + name);
            const badge = document.querySelector('.tab-btn[data-tab-target="' + name + '"] .badge-muted');
            if (section && badge) badge.textContent = name === 'archived' ? archived.size : visibleIds(section).size;
        });
        all('.branch-group-section').forEach(section => {
            const count = visibleIds(section).size;
            const badge = all('.branch-filter-btn').find(button => button.dataset.branchTarget === section.dataset.branchGroup);
            if (badge && badge.querySelector('.badge-muted')) badge.querySelector('.badge-muted').textContent = count;
            const total = section.querySelector('.branch-group-head > .pill');
            if (total) total.textContent = count + ' record(s)';
        });
    }

    function announce() {
        const status = document.getElementById('pouchReferenceResult');
        const section = all('.tab-section').find(node => node.dataset.tab === tab);
        if (!status || !section) return;
        if (tab === 'history') {
            status.textContent = 'Pouch search applies to pouch lists. History is unchanged.';
            return;
        }
        const scope = tab === 'secondary'
            ? all('.branch-group-section', section).find(node => node.dataset.branchGroup === branch) || section
            : section;
        const count = visibleIds(scope).size;
        status.textContent = count ? count + ' matching pouch' + (count === 1 ? '' : 'es') + ' in this view.' : 'No pouches match in this view.';
    }

    function apply() {
        if (!input()) return;
        window.clearTimeout(timer);
        query = input().value;
        saveUrl();
        const payload = document.getElementById('pouchReferenceIndex');
        const status = document.getElementById('pouchReferenceResult');
        const retry = document.getElementById('pouchReferenceRetry');
        try {
            if (!payload || payload.dataset.ready !== '1') throw new Error('index');
            if (indexSource !== payload.dataset.index) {
                const parsed = JSON.parse(payload.dataset.index);
                const prepared = {};
                Object.keys(parsed).forEach(id => {
                    const row = parsed[id];
                    prepared[id] = { status: row.status, metadata: lower(row.metadata), references: row.references.map(reference) };
                });
                index = prepared;
                indexSource = payload.dataset.index;
            }
            const term = lower(query).trim();
            const refTerm = reference(query);
            const matches = new Set(Object.keys(index).filter(id => !term || index[id].metadata.includes(term)
                || index[id].references.some(value => value.includes(refTerm))));
            showRows(matches, !!term);
            lastMatches = matches;
            retry.hidden = true;
            announce();
        } catch (error) {
            if (lastMatches) showRows(lastMatches, !!query.trim());
            status.textContent = lastMatches
                ? 'Search could not update. Previous results are shown. Retry search.'
                : 'Search is unavailable. The list is shown without search. Retry search.';
            retry.hidden = false;
        }
        document.getElementById('pouchReferenceClear').disabled = !query;
    }

    window.ordeskPouchReferenceSearch = {
        rememberTab(value) { tab = value; saveUrl(); announce(); },
        rememberBranch(value) { branch = value; saveUrl(); announce(); },
        restoreTab() {
            if (!hasValue('.tab-btn', 'tabTarget', tab)) tab = 'all';
            window.activatePouchTab(tab);
        },
        restoreBranch() {
            if (!hasValue('.branch-filter-btn', 'branchTarget', branch)) branch = 'ALL';
            window.activateBranchGroup(branch);
        }
    };

    function refresh() {
        if (!input()) return;
        if (query !== null && input().value !== query) input().value = query;
        // These functions preserve the selected scope even after the shared live-page morph.
        window.ordeskPouchReferenceSearch.restoreTab();
        window.ordeskPouchReferenceSearch.restoreBranch();
        apply();
    }

    document.addEventListener('input', event => {
        if (event.target !== input()) return;
        query = event.target.value;
        window.clearTimeout(timer);
        if (!composing && !event.isComposing) timer = window.setTimeout(apply, 300);
    });
    document.addEventListener('compositionstart', event => {
        if (event.target === input()) { composing = true; window.clearTimeout(timer); }
    });
    document.addEventListener('compositionend', event => {
        if (event.target === input()) { composing = false; timer = window.setTimeout(apply, 300); }
    });
    document.addEventListener('keydown', event => {
        if (event.target === input() && event.key === 'Enter' && !composing && !event.isComposing) {
            event.preventDefault();
            apply();
        }
    });
    document.addEventListener('click', event => {
        if (!input()) return;
        const button = event.target.closest('button');
        if (!button) return;
        if (button.id === 'pouchReferenceClear') {
            input().value = '';
            apply();
            input().focus();
        } else if (button.id === 'pouchReferenceRetry') {
            saveUrl();
            window.location.reload();
        } else if (button.matches('.tab-btn')) window.activatePouchTab(button.dataset.tabTarget);
        else if (button.matches('.branch-filter-btn')) window.activateBranchGroup(button.dataset.branchTarget);
    });
    document.addEventListener('submit', event => {
        if (input() && event.target.id === 'pouchAdvancedFilters') {
            saveUrl();
            event.target.action = window.location.pathname + '#' + tab;
        }
    });
    window.addEventListener('hashchange', () => {
        if (!input()) return;
        tab = window.location.hash.slice(1) || 'all';
        window.ordeskPouchReferenceSearch.restoreTab();
    });
    document.addEventListener('DOMContentLoaded', refresh);
    document.addEventListener('ordesk:live-page-updated', refresh);
}());
