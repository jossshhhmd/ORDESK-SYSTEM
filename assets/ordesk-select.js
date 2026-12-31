/* ORDESK shared single-select dropdown.
 * Enhances every <select> on the page (skip one with data-native or multiple).
 * The native select stays in the form, so submit, required checks and server code are unchanged.
 * <select data-search> adds a type-to-search box on top of its list (long lists such as branches). */
(function () {
    "use strict";
    var CHEVRON = '<svg class="os-select-chevron" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    var CHECK = '<svg class="os-select-check" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    var uid = 0;

    // Opt-in per option: data-color draws a dot, data-color + data-badge a letter badge.
    function mark(opt) {
        var color = opt.getAttribute("data-color");
        if (!color) return null;
        var el = document.createElement("span"), badge = opt.getAttribute("data-badge");
        el.className = badge ? "os-select-badge" : "os-select-dot";
        el.textContent = badge || "";
        el.style.background = color;
        el.setAttribute("aria-hidden", "true");
        return el;
    }

    function enhance(select) {
        if (select.multiple || select.hasAttribute("data-native") || select.closest(".os-select")) return;
        var id = select.id || ("os-select-" + (++uid));
        select.id = id;
        var wrap = document.createElement("div");
        wrap.className = "os-select";
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        select.tabIndex = -1;
        select.setAttribute("aria-hidden", "true");

        var btn = document.createElement("button");
        btn.type = "button";
        btn.id = id + "-btn";
        btn.className = "os-select-btn";
        btn.setAttribute("aria-haspopup", "listbox");
        btn.setAttribute("aria-expanded", "false");
        btn.innerHTML = '<span class="os-select-value"></span>' + CHEVRON;
        var valueEl = btn.firstChild;

        var list = document.createElement("ul");
        list.className = "os-select-list";
        list.id = id + "-list";
        list.setAttribute("role", "listbox");
        list.tabIndex = -1;
        btn.setAttribute("aria-controls", list.id);

        var label = document.querySelector('label[for="' + id + '"]');
        if (label) {
            label.id = label.id || id + "-label";
            label.htmlFor = btn.id;
            list.setAttribute("aria-labelledby", label.id);
            btn.setAttribute("aria-labelledby", label.id + " " + btn.id);
        }
        wrap.appendChild(btn);
        wrap.appendChild(list);

        var items = [];
        var active = -1;
        var typed = "";
        var typedAt = 0;
        var find = null, findRow = null, none = null;
        if (select.hasAttribute("data-search")) {
            findRow = document.createElement("li");
            findRow.className = "os-select-find";
            findRow.setAttribute("role", "presentation");
            findRow.innerHTML = '<input type="search" placeholder="Type to search" aria-label="Search the list" autocomplete="off">';
            find = findRow.firstChild;
            none = document.createElement("li");
            none.className = "os-select-none";
            none.setAttribute("role", "presentation");
            none.textContent = "No match found.";
            find.addEventListener("input", filter);
            find.addEventListener("change", function (e) { e.stopPropagation(); }); // typing is not a choice
            find.addEventListener("keydown", function (e) {
                if (e.key === "ArrowDown") { e.preventDefault(); setActive(step(active, 1)); }
                else if (e.key === "ArrowUp") { e.preventDefault(); setActive(step(active, -1)); }
                else if (e.key === "Enter") { e.preventDefault(); if (items[active] && !items[active].hidden) choose(items[active]); }
                else if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); close(true); }
                else if (e.key === "Tab") close(false);
            });
        }
        function step(from, by) { // next shown option
            for (var n = from + by; n >= 0 && n < items.length; n += by) if (!items[n].hidden) return n;
            return from;
        }
        function filter() {
            var s = find.value.trim().toLowerCase(), head = null, first = -1;
            Array.prototype.forEach.call(list.children, function (li) {
                if (li.className === "os-select-group") { head = li; li.hidden = true; return; }
                var n = items.indexOf(li);
                if (n < 0) return;
                li.hidden = li.textContent.toLowerCase().indexOf(s) < 0;
                if (!li.hidden) { if (head) head.hidden = false; if (first < 0) first = n; }
            });
            none.hidden = first >= 0;
            if (s && first >= 0) setActive(first);
        }

        function build() {
            list.innerHTML = "";
            items = [];
            if (find) { list.appendChild(findRow); }
            var group = null;
            Array.prototype.forEach.call(select.options, function (opt, i) {
                // A required select's empty "Choose" option is a placeholder, not a choice.
                if (opt.value === "" && select.required) return;
                // <select data-groups> keeps its optgroup headings (not selectable).
                if (select.hasAttribute("data-groups") && opt.parentNode.tagName === "OPTGROUP" && opt.parentNode !== group) {
                    group = opt.parentNode;
                    var head = document.createElement("li");
                    head.className = "os-select-group";
                    head.setAttribute("role", "presentation");
                    head.textContent = group.label;
                    list.appendChild(head);
                }
                var li = document.createElement("li");
                li.className = "os-select-opt";
                li.id = id + "-opt-" + i;
                li.setAttribute("role", "option");
                li.innerHTML = "<span></span>" + CHECK;
                li.firstChild.textContent = opt.textContent;
                var m = mark(opt);
                if (m) li.firstChild.insertBefore(m, li.firstChild.firstChild);
                if (opt.disabled) li.setAttribute("aria-disabled", "true");
                li.dataset.index = i;
                list.appendChild(li);
                items.push(li);
            });
            if (find) list.appendChild(none);
            sync();
        }

        function sync() {
            var opt = select.options[select.selectedIndex];
            var empty = !opt || opt.value === "" && select.required;
            valueEl.textContent = opt ? opt.getAttribute("data-short") || opt.textContent : "";
            var m = opt && mark(opt);
            if (m) valueEl.insertBefore(m, valueEl.firstChild);
            valueEl.classList.toggle("is-placeholder", !opt || opt.value === "");
            items.forEach(function (li) {
                li.setAttribute("aria-selected", String(!empty && +li.dataset.index === select.selectedIndex));
            });
            btn.disabled = select.disabled;
        }

        function setActive(n) {
            if (!items.length) return;
            n = Math.max(0, Math.min(items.length - 1, n));
            if (items[active]) items[active].classList.remove("is-active");
            active = n;
            items[n].classList.add("is-active");
            btn.setAttribute("aria-activedescendant", items[n].id);
            var top = items[n].offsetTop, bottom = top + items[n].offsetHeight;
            var pad = find ? findRow.offsetHeight : 0; // the sticky search row covers the top
            if (top < list.scrollTop + pad) list.scrollTop = top - (pad || 6);
            else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight + 6;
        }

        function open() {
            if (btn.disabled || wrap.classList.contains("is-open")) return;
            closeOthers(wrap);
            var r = btn.getBoundingClientRect();
            wrap.classList.toggle("is-up", window.innerHeight - r.bottom < 300 && r.top > window.innerHeight - r.bottom);
            wrap.classList.add("is-open");
            btn.setAttribute("aria-expanded", "true");
            var sel = items.findIndex(function (li) { return li.getAttribute("aria-selected") === "true"; });
            if (find) { find.value = ""; filter(); }
            setActive(sel < 0 ? 0 : sel);
            if (find && window.matchMedia("(pointer: fine)").matches) setTimeout(function () { find.focus(); }, 30);
        }

        function close(refocus) {
            if (!wrap.classList.contains("is-open")) return;
            wrap.classList.remove("is-open");
            btn.setAttribute("aria-expanded", "false");
            btn.removeAttribute("aria-activedescendant");
            if (refocus) btn.focus();
        }

        function choose(li) {
            if (!li || li.getAttribute("aria-disabled") === "true") return;
            var i = +li.dataset.index;
            if (select.selectedIndex !== i) {
                select.selectedIndex = i;
                select.dispatchEvent(new Event("change", { bubbles: true }));
            }
            clearError();
            sync();
            close(true);
        }

        function clearError() {
            wrap.classList.remove("is-invalid");
            var err = wrap.querySelector(".os-select-error");
            if (err) err.remove();
            btn.removeAttribute("aria-describedby");
        }

        btn.addEventListener("click", function () {
            wrap.classList.contains("is-open") ? close(false) : open();
        });
        btn.addEventListener("keydown", function (e) {
            var isOpen = wrap.classList.contains("is-open");
            switch (e.key) {
                case "ArrowDown": e.preventDefault(); isOpen ? setActive(active + 1) : open(); return;
                case "ArrowUp": e.preventDefault(); isOpen ? setActive(active - 1) : open(); return;
                case "Home": if (isOpen) { e.preventDefault(); setActive(0); } return;
                case "End": if (isOpen) { e.preventDefault(); setActive(items.length - 1); } return;
                case "Enter": case " ":
                    if (e.key === " " && typed && Date.now() - typedAt < 600) break;
                    e.preventDefault(); isOpen ? choose(items[active]) : open(); return;
                case "Escape": if (isOpen) { e.preventDefault(); close(true); } return;
                case "Tab": close(false); return;
            }
            if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                typed = Date.now() - typedAt > 600 ? e.key.toLowerCase() : typed + e.key.toLowerCase();
                typedAt = Date.now();
                var hit = items.findIndex(function (li) { return select.options[+li.dataset.index].textContent.trim().toLowerCase().indexOf(typed) === 0; });
                if (hit < 0) return;
                if (isOpen) setActive(hit);
                else choose(items[hit]);
            }
        });
        list.addEventListener("mousedown", function (e) { if (e.target !== find) e.preventDefault(); });
        list.addEventListener("click", function (e) { choose(e.target.closest(".os-select-opt")); });
        list.addEventListener("mousemove", function (e) {
            var li = e.target.closest(".os-select-opt");
            if (li && items.indexOf(li) !== active) setActive(items.indexOf(li));
        });

        // Required check: the hidden select cannot show the browser bubble, so show our own message.
        select.addEventListener("invalid", function (e) {
            e.preventDefault();
            if (wrap.classList.contains("is-invalid")) return;
            wrap.classList.add("is-invalid");
            var err = document.createElement("div");
            err.className = "os-select-error";
            err.id = id + "-error";
            err.textContent = "Please choose an option.";
            wrap.appendChild(err);
            btn.setAttribute("aria-describedby", err.id);
            btn.focus();
        });
        select.addEventListener("change", sync);
        if (select.form) select.form.addEventListener("reset", function () { setTimeout(function () { clearError(); sync(); }, 0); });
        wrap.osRefresh = build;
        build();
    }

    function closeOthers(keep) {
        document.querySelectorAll(".os-select.is-open").forEach(function (w) {
            if (w !== keep) {
                w.classList.remove("is-open");
                w.querySelector(".os-select-btn").setAttribute("aria-expanded", "false");
            }
        });
    }

    document.addEventListener("click", function (e) {
        if (!e.target.closest(".os-select")) closeOthers(null);
    });

    function init(root) {
        (root || document).querySelectorAll("select").forEach(enhance);
    }
    window.OrdeskSelect = { init: init };
    // V2.863: <script data-scope=".x"> limits auto-init to those containers; no attribute = whole page (unchanged).
    var scope = document.currentScript && document.currentScript.getAttribute("data-scope");
    function start() { if (scope) document.querySelectorAll(scope).forEach(init); else init(); }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
    else start();
})();
