/* Vendor picker: <input data-vendor> stays a free text box and gets a searchable list from #vendorList. */
(function () {
    var CAP = 50; // rows drawn at once; typing narrows the rest
    function norm(s) {
        return s.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "").replace(/['\u2019.]/g, "").replace(/[^a-z0-9&]+/g, " ").trim();
    }
    function search(list, typed) {
        var q = norm(typed), words = q ? q.split(" ") : [], first = [], rest = [];
        list.forEach(function (v) {
            var hit = words.every(function (w) { return v.key.indexOf(w) >= 0; }) || v.flat.indexOf(q.replace(/ /g, "")) >= 0; // "belair" finds "BEL-AIR"
            if (hit) (q && v.key.indexOf(q) === 0 ? first : rest).push(v.name);
        });
        return { q: q, hits: first.concat(rest), exact: list.some(function (v) { return v.flat === q.replace(/ /g, ""); }) };
    }
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text) n.textContent = text;
        return n;
    }

    function enhance(input, list, id) {
        var cell = input.parentElement, box = el("span", "vp-box"), panel = el("div", "vp-panel"),
            drop = el("div"), rows = el("div", "vp-rows"), own = el("div", "vp-own"), foot = el("div", "vp-foot"), opts = [], active = -1;
        cell.classList.add("vp-cell");
        cell.insertBefore(box, input);
        box.appendChild(input);
        box.insertAdjacentHTML("beforeend", '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M3.5 6l4.5 4.5L12.5 6"/></svg>');
        drop.id = id;
        drop.setAttribute("role", "listbox");
        drop.setAttribute("aria-label", "Vendor list");
        drop.append(rows, own); // "Use what I typed" stays pinned under the scrolling names
        foot.setAttribute("aria-live", "polite");
        panel.hidden = true;
        panel.append(drop, foot);
        cell.appendChild(panel);
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-controls", id);
        input.setAttribute("aria-expanded", "false");
        input.setAttribute("autocomplete", "off");

        function close() {
            panel.hidden = true;
            active = -1;
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
        }
        function pick(value) {
            input.value = value;
            input.dispatchEvent(new Event("change", { bubbles: true }));
            close();
        }
        function listSpelling() { // John 2026-12-28: typed name that differs only by case/punctuation/spacing is saved as listed
            var key = norm(input.value).replace(/ /g, ""), same = key ? list.filter(function (v) { return v.flat === key; }) : [];
            if (same.length === 1 && same[0].name !== input.value) input.value = same[0].name;
        }
        function option(parent, value) {
            var o = el("div", "vp-opt");
            o.id = id + "-" + opts.length;
            o.setAttribute("role", "option");
            o.setAttribute("aria-selected", "false");
            o.addEventListener("click", function () { pick(value); });
            opts.push(o);
            parent.appendChild(o);
            return o;
        }
        function render(browse) {
            var typed = input.value.trim(), r = search(list, typed), word = typed.toLowerCase().split(/\s+/)[0];
            if (browse && r.exact) { typed = word = ""; r = search(list, ""); input.select(); } // already picked: show the whole list again
            rows.textContent = own.textContent = "";
            opts = [];
            active = -1;
            input.removeAttribute("aria-activedescendant");
            r.hits.slice(0, CAP).forEach(function (name) {
                var o = option(rows, name), i = word ? name.toLowerCase().indexOf(word) : -1;
                if (i < 0) { o.textContent = name; return; }
                o.append(name.slice(0, i), el("b", "", name.slice(i, i + word.length)), name.slice(i + word.length));
            });
            if (typed.length >= 2 && !r.exact) {
                option(own, typed).append(el("strong", "", 'Use "' + typed + '"'), el("small", "", "Not in the vendor list"));
            }
            var n = r.hits.length;
            foot.textContent = !r.q ? list.length.toLocaleString("en-US") + " vendors. Type to search."
                : n > CAP ? n + " matches. Keep typing to narrow."
                : n ? n + (n === 1 ? " match" : " matches") : "No match in the vendor list.";
        }
        function open(e) {
            var wasClosed = panel.hidden;
            render(!e || e.type !== "input");
            var under = box.nextElementSibling !== panel ? box.nextElementSibling : box; // start below the hint
            panel.style.top = under.offsetTop + under.offsetHeight + 4 + "px";
            panel.classList.remove("vp-right");
            panel.hidden = false;
            panel.classList.toggle("vp-right", panel.getBoundingClientRect().right > document.documentElement.clientWidth - 8);
            input.setAttribute("aria-expanded", "true");
            if (wasClosed && window.innerWidth <= 900) cell.scrollIntoView({ block: "start", behavior: "smooth" }); // phone: make room for the list
        }
        function move(by) {
            if (!opts.length) return;
            if (opts[active]) opts[active].setAttribute("aria-selected", "false");
            active = active < 0 && by < 0 ? opts.length - 1 : (active + by + opts.length) % opts.length;
            opts[active].setAttribute("aria-selected", "true");
            input.setAttribute("aria-activedescendant", opts[active].id);
            opts[active].scrollIntoView({ block: "nearest" });
        }

        panel.addEventListener("mousedown", function (e) { e.preventDefault(); }); // keep focus in the box
        input.addEventListener("click", open);
        input.addEventListener("input", open);
        input.addEventListener("blur", function () { listSpelling(); close(); });
        input.addEventListener("keydown", function (e) {
            if (e.key === "ArrowDown" || e.key === "ArrowUp") {
                e.preventDefault();
                if (panel.hidden) open();
                move(e.key === "ArrowDown" ? 1 : -1);
            } else if (e.key === "Enter" && !panel.hidden) {
                e.preventDefault(); // never submit, and never pick a payee the user did not point at
                if (opts[active]) opts[active].click(); else close();
            } else if (e.key === "Enter") {
                listSpelling(); // Enter submits without leaving the field
            } else if (e.key === "Escape" && !panel.hidden) {
                e.preventDefault();
                e.stopPropagation();
                close();
            }
        });
    }

    var data = document.getElementById("vendorList");
    var names = data ? JSON.parse(data.textContent) : [];
    if (!names.length) return;
    var list = names.map(function (name) { var key = norm(name); return { name: name, key: key, flat: key.replace(/ /g, "") }; });
    document.querySelectorAll("input[data-vendor]").forEach(function (input, i) { enhance(input, list, "vendorOptions" + i); });
})();
