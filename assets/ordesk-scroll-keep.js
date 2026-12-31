/* V2.900 Keep the scroll position when a filter changes (all pages, loaded by sidebar.php).
 * 1. Filter reloads: a GET form submit, or a filter / chip / tab / reset link to the SAME page (no #hash),
 *    saves scrollY; the next page load scrolls back there.
 * 2. In-page redraws: on any click or change the page height is held (body min-height), so a chart that empties
 *    or a panel that shrinks no longer pulls the page up. The hold is dropped once the user scrolls where it is not needed. */
(function () {
    var KEY = 'ordesk:keepScroll';
    var body = document.body || document.documentElement;

    // V2.1115 Clean URLs: keep ".php" out of the address bar when a script (tabs, filters) or a form POST puts it there.
    function clean(url) {
        var u = new URL(url, location.href);
        u.pathname = u.pathname.replace(/\.php$/, '');
        return u.href;
    }
    ['pushState', 'replaceState'].forEach(function (name) {
        var original = history[name];
        history[name] = function (state, title, url) {
            return original.call(history, state, title, url == null ? url : clean(url));
        };
    });
    if (/\.php$/.test(location.pathname)) history.replaceState(history.state, '', location.href);

    function save() {
        try { sessionStorage.setItem(KEY, JSON.stringify({ p: location.pathname, y: window.scrollY, t: Date.now() })); } catch (e) {}
    }
    function samePage(url) {
        try { var u = new URL(clean(url)); return u.origin === location.origin && u.pathname === location.pathname && !u.hash; } catch (e) { return false; }
    }

    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (e.defaultPrevented || !f || (f.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
        if (samePage(f.getAttribute('action') || location.href)) save();
    });
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        if (a.target && a.target !== '_self') return;
        if (!a.closest('form,[class*="filter"],[class*="fbar"],[class*="chip"],[role="tablist"],[data-keep-scroll]')) return;
        if (samePage(a.href)) save();
    });

    var saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (e) {}
    if (saved && saved.p === location.pathname && Date.now() - saved.t < 15000 && saved.y > 0) {
        var moved = false;
        var stop = function () { moved = true; };
        ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach(function (ev) { window.addEventListener(ev, stop, { once: true, passive: true }); });
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
        var go = function () { if (!moved) window.scrollTo(0, saved.y); };
        go();
        document.addEventListener('DOMContentLoaded', function () { go(); requestAnimationFrame(go); });
        window.addEventListener('load', function () { go(); setTimeout(go, 150); }, { once: true });
    }

    var held = false, base = '', ticking = false;
    function hold() {
        if (held || !document.body) return;
        body = document.body;
        base = body.style.minHeight;
        body.style.minHeight = body.offsetHeight + 'px';
        held = true;
    }
    function release() {
        ticking = false;
        if (!held) return;
        var keep = body.style.minHeight;
        body.style.minHeight = base;
        // still needed: the shorter page would pull the view up, so keep holding
        if (window.scrollY + window.innerHeight > document.documentElement.scrollHeight + 1) body.style.minHeight = keep;
        else held = false;
    }
    document.addEventListener('click', hold, true);
    document.addEventListener('change', hold, true);
    window.addEventListener('scroll', function () { if (held && !ticking) { ticking = true; requestAnimationFrame(release); } }, { passive: true });
})();
