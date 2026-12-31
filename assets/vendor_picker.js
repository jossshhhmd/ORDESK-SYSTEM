/* Vendor picker: <input data-vendor> stays a free text box and gets a searchable list from #vendorList.
   The same list UI for any field: <input data-picker="datalist-id" data-noun="branches" [data-strict]> (strict = no "Use what I typed").
   window.ordeskPicker(root) enhances inputs added after load. */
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
        var noun = input.dataset.noun || "vendors", inList = input.dataset.noun ? "the list" : "the vendor list", strict = input.hasAttribute("data-strict"),
            cap = input.dataset.picker ? Infinity : CAP, // own lists are short: show all, like the dropdown they replace
            cell = input.parentElement, box = el("span", "vp-box"), panel = el("div", "vp-panel"),
            drop = el("div"), rows = el("div", "vp-rows"), own = el("div", "vp-own"), foot = el("div", "vp-foot"), opts = [], active = -1;
        cell.classList.add("vp-cell");
        cell.insertBefore(box, input);
        box.appendChild(input);
        box.insertAdjacentHTML("beforeend", '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M3.5 6l4.5 4.5L12.5 6"/></svg>');
        drop.id = id;
        drop.setAttribute("role", "listbox");
        drop.setAttribute("aria-label", input.dataset.noun ? noun + " list" : "Vendor list");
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
            if (same.length === 1 && same[0].name !== input.value) {
                input.value = same[0].name;
                input.dispatchEvent(new Event("change", { bubbles: true })); // e.g. branch fills the company
            }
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
            r.hits.slice(0, cap).forEach(function (name) {
                var o = option(rows, name), i = word ? name.toLowerCase().indexOf(word) : -1;
                if (i < 0) { o.textContent = name; return; }
                o.append(name.slice(0, i), el("b", "", name.slice(i, i + word.length)), name.slice(i + word.length));
            });
            if (!strict && typed.length >= 2 && !r.exact) {
                option(own, typed).append(el("strong", "", 'Use "' + typed + '"'), el("small", "", "Not in " + inList));
            }
            var n = r.hits.length;
            foot.textContent = !r.q ? list.length.toLocaleString("en-US") + " " + noun + ". Type to search."
                : n > cap ? n + " matches. Keep typing to narrow."
                : n ? n + (n === 1 ? " match" : " matches") : "No match in " + inList + ".";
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

    function index(names) {
        return names.map(function (name) { var key = norm(name); return { name: name, key: key, flat: key.replace(/ /g, "") }; });
    }
    var data = document.getElementById("vendorList");
    var vendors = index(data ? JSON.parse(data.textContent) : []), count = 0;
    window.ordeskPicker = function (root) {
        root.querySelectorAll("input[data-vendor], input[data-picker]").forEach(function (input) {
            var source = document.getElementById(input.dataset.picker);
            var list = source ? index(Array.from(source.options, function (o) { return o.value; })) : vendors;
            if (list.length) enhance(input, list, "vendorOptions" + count++); // no list = stays a plain text box
        });
    };
    window.ordeskPicker(document);
})();
