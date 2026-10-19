/* V2.660: universal per-user dashboard preferences (chart colours, Graph Options, palettes).
 * The server is the main store (table dashboard_user_prefs, one row per user + key); the page brings the saved values in
 * data-dash-prefs on the dashboard root, so charts draw with them on the first render. localStorage stays as a fast cache and as the
 * fallback when the server cannot be reached. Every dashboard script reads / writes through ORDESKPrefs.getItem / setItem / removeItem
 * (same signature as localStorage), so a new dashboard only has to call these instead of localStorage.
 * Never changes data, totals or filters. The hidden page copies Download Report reads are read-only (?ordesk_ro=1). */
(function () {
    'use strict';
    if (window.ORDESKPrefs) return;
    const readOnly = /[?&]ordesk_ro=1(?:&|$)/.test(location.search);
    const memory = new Map();      // what this page has set (null = removed), newest first
    const queued = new Map();      // key -> {action, value}
    let timer = 0;
    let serverOff = false;         // the server store is not available (table missing, no permission): the browser copy is used, silently
    // The key without the account number segment, so it is the same on every PC (the server row is already per user).
    const norm = key => String(key).replace(/:\d+:/g, ':');
    const rootNode = () => document.querySelector('[data-ordesk-report-root]');
    function server() {
        const node = rootNode();
        if (!node || node.__dashPrefs === undefined || node.__dashPrefsRaw !== node.getAttribute('data-dash-prefs')) {
            let parsed = {};
            try { parsed = JSON.parse(node?.getAttribute('data-dash-prefs') || '{}') || {}; } catch (_) { parsed = {}; }
            if (node) { node.__dashPrefs = parsed; node.__dashPrefsRaw = node.getAttribute('data-dash-prefs'); }
            return parsed;
        }
        return node.__dashPrefs;
    }
    // Server copy by normalised key (the server may hold the key with or without the account segment).
    const fromServer = key => {
        const all = server(), exact = String(key);
        if (Object.prototype.hasOwnProperty.call(all, exact)) return all[exact];
        const wanted = norm(key);
        for (const name of Object.keys(all)) if (norm(name) === wanted) return all[name];
        return null;
    };
    function moduleName() {
        try { return JSON.parse(rootNode()?.dataset.reportContext || '{}').module || ''; } catch (_) { return ''; }
    }
    function send(items, beacon) {
        const csrf = rootNode()?.dataset.reportCsrf, module = moduleName();
        if (!csrf || !module || serverOff) return;
        items.forEach(([key, item]) => {
            const body = new URLSearchParams({csrf_token: csrf, module, key, action: item.action, value: item.value || ''});
            try {
                if (beacon && navigator.sendBeacon) navigator.sendBeacon('dashboard_prefs.php', body);
                else fetch('dashboard_prefs.php', {method: 'POST', body, credentials: 'same-origin', keepalive: true, headers: {'X-Requested-With': 'fetch'}})
                    .then(response => response.json()).then(result => { if (result && result.unavailable) serverOff = true; }).catch(() => {});
            } catch (_) { /* the browser copy still has it */ }
        });
    }
    function flush(beacon) {
        clearTimeout(timer); timer = 0;
        if (readOnly || !queued.size) return;
        const items = [...queued.entries()];
        queued.clear();
        send(items, beacon);
    }
    function queue(key, action, value) {
        if (readOnly) return;
        queued.set(key, {action, value});
        clearTimeout(timer);
        timer = setTimeout(() => flush(false), 500);
    }
    window.addEventListener('pagehide', () => flush(true));
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') flush(true); });
    window.ORDESKPrefs = {
        readOnly,
        getItem(key) {
            const name = norm(key);
            if (memory.has(name)) return memory.get(name);
            const saved = fromServer(key);
            if (saved !== null && saved !== undefined) return saved;
            try { return localStorage.getItem(key); } catch (_) { return null; }
        },
        setItem(key, value) {
            const text = String(value), name = norm(key);
            try { if (!readOnly) localStorage.setItem(key, text); } catch (_) { /* optional */ }
            if (readOnly) return;
            // Nothing to send when the server already has exactly this.
            if (!memory.has(name) && fromServer(key) === text) return;
            memory.set(name, text);
            queue(String(key), 'save', text);
        },
        removeItem(key) {
            const name = norm(key);
            try { if (!readOnly) localStorage.removeItem(key); } catch (_) { /* optional */ }
            if (readOnly) return;
            memory.set(name, null);
            queue(String(key), 'remove', '');
        },
        flush: () => flush(false)
    };
})();
