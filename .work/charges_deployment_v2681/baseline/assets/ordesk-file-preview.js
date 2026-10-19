/* PATCH 230: Shared local file preview for all ORDESK upload fields. */
(function () {
    "use strict";

    const enhancedInputs = new WeakSet();
    const objectUrls = new WeakMap();

    function formatBytes(bytes) {
        const value = Number(bytes || 0);
        if (!Number.isFinite(value) || value <= 0) return "0 KB";
        const units = ["B", "KB", "MB", "GB"];
        const index = Math.min(Math.floor(Math.log(value) / Math.log(1024)), units.length - 1);
        const amount = value / Math.pow(1024, index);
        const decimals = index === 0 || amount >= 10 ? 0 : 1;
        return amount.toFixed(decimals) + " " + units[index];
    }

    function extensionOf(fileName) {
        const clean = String(fileName || "").trim();
        const dot = clean.lastIndexOf(".");
        return dot >= 0 && dot < clean.length - 1 ? clean.slice(dot + 1).toLowerCase() : "";
    }

    function friendlyType(file) {
        const ext = extensionOf(file && file.name);
        if (file && file.type) {
            if (file.type.startsWith("image/")) return "Image";
            if (file.type === "application/pdf") return "PDF";
            if (file.type.includes("spreadsheet") || file.type.includes("excel")) return "Spreadsheet";
            if (file.type.includes("word") || file.type.includes("document")) return "Document";
            if (file.type.includes("csv")) return "CSV";
        }
        if (["jpg", "jpeg", "png", "webp", "gif", "bmp", "heic", "heif"].includes(ext)) return "Image";
        if (ext === "pdf") return "PDF";
        if (["xls", "xlsx", "csv"].includes(ext)) return "Spreadsheet";
        if (["doc", "docx", "rtf", "txt"].includes(ext)) return "Document";
        return ext ? ext.toUpperCase() + " file" : "File";
    }

    function isImage(file) {
        const ext = extensionOf(file && file.name);
        return Boolean(file && ((file.type && file.type.startsWith("image/")) || ["jpg", "jpeg", "png", "webp", "gif", "bmp", "heic", "heif"].includes(ext)));
    }

    function isPdf(file) {
        return Boolean(file && (file.type === "application/pdf" || extensionOf(file.name) === "pdf"));
    }

    function revokeUrls(input) {
        const urls = objectUrls.get(input) || [];
        urls.forEach(function (url) {
            try { URL.revokeObjectURL(url); } catch (error) { /* no-op */ }
        });
        objectUrls.delete(input);
    }

    function rememberUrl(input, url) {
        const urls = objectUrls.get(input) || [];
        urls.push(url);
        objectUrls.set(input, urls);
    }

    function makeButton(label, className, handler) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "ordesk-file-preview-action" + (className ? " " + className : "");
        button.textContent = label;
        button.addEventListener("click", handler);
        return button;
    }

    function makePreviewShell(input) {
        const preview = document.createElement("section");
        preview.className = "ordesk-file-preview";
        preview.hidden = true;
        preview.setAttribute("data-file-preview-for", input.name || input.id || "file");
        preview.setAttribute("aria-live", "polite");

        const head = document.createElement("div");
        head.className = "ordesk-file-preview-head";

        const title = document.createElement("div");
        title.className = "ordesk-file-preview-title";
        const inputName = String(input.name || "").toLowerCase();
        title.textContent = inputName.includes("proof") || inputName.includes("receipt")
            ? "Selected proof preview"
            : (inputName.includes("attachment") || inputName.includes("evidence") ? "Selected attachment preview" : "Selected file preview");

        const actions = document.createElement("div");
        actions.className = "ordesk-file-preview-actions";
        actions.appendChild(makeButton("Change File", "", function () {
            input.click();
        }));
        actions.appendChild(makeButton("Remove", "is-remove", function () {
            revokeUrls(input);
            input.value = "";
            input.dispatchEvent(new Event("change", { bubbles: true }));
        }));

        head.appendChild(title);
        head.appendChild(actions);

        const body = document.createElement("div");
        body.className = "ordesk-file-preview-body";
        body.setAttribute("data-file-preview-body", "");

        preview.appendChild(head);
        preview.appendChild(body);
        input.insertAdjacentElement("afterend", preview);
        return preview;
    }

    function renderSingleFile(input, file, container) {
        const visual = document.createElement("div");
        visual.className = "ordesk-file-preview-visual";

        let objectUrl = "";
        if (isImage(file)) {
            objectUrl = URL.createObjectURL(file);
            rememberUrl(input, objectUrl);
            const image = document.createElement("img");
            image.className = "ordesk-file-preview-image";
            image.alt = "Preview of " + file.name;
            image.src = objectUrl;
            visual.appendChild(image);
        } else if (isPdf(file)) {
            objectUrl = URL.createObjectURL(file);
            rememberUrl(input, objectUrl);
            const frame = document.createElement("iframe");
            frame.className = "ordesk-file-preview-pdf";
            frame.title = "PDF preview: " + file.name;
            frame.src = objectUrl + "#toolbar=0&navpanes=0";
            visual.appendChild(frame);
        } else {
            const generic = document.createElement("div");
            generic.className = "ordesk-file-preview-generic";
            const icon = document.createElement("span");
            icon.className = "ordesk-file-preview-generic-icon";
            icon.textContent = (extensionOf(file.name) || "FILE").slice(0, 5).toUpperCase();
            const text = document.createElement("span");
            text.textContent = "Ready to attach";
            generic.appendChild(icon);
            generic.appendChild(text);
            visual.appendChild(generic);
        }

        const copy = document.createElement("div");
        copy.className = "ordesk-file-preview-copy";

        const name = document.createElement("p");
        name.className = "ordesk-file-preview-name";
        name.textContent = file.name;

        const meta = document.createElement("p");
        meta.className = "ordesk-file-preview-meta";
        [friendlyType(file), formatBytes(file.size)].forEach(function (value) {
            const chip = document.createElement("span");
            chip.className = "ordesk-file-preview-chip";
            chip.textContent = value;
            meta.appendChild(chip);
        });

        const note = document.createElement("p");
        note.className = "ordesk-file-preview-note";
        note.textContent = "Check this file before submitting. It has not been uploaded yet.";

        copy.appendChild(name);
        copy.appendChild(meta);
        copy.appendChild(note);

        if (objectUrl) {
            const open = document.createElement("a");
            open.className = "ordesk-file-preview-open";
            open.href = objectUrl;
            open.target = "_blank";
            open.rel = "noopener noreferrer";
            open.textContent = isPdf(file) ? "Open PDF preview" : "Open full preview";
            copy.appendChild(open);
        }

        container.appendChild(visual);
        container.appendChild(copy);
    }

    function render(input, preview) {
        revokeUrls(input);
        const body = preview.querySelector("[data-file-preview-body]");
        if (!body) return;
        body.replaceChildren();

        const files = Array.from(input.files || []);
        if (!files.length) {
            preview.hidden = true;
            return;
        }

        preview.hidden = false;
        renderSingleFile(input, files[0], body);

        if (files.length > 1) {
            const note = document.createElement("p");
            note.className = "ordesk-file-preview-note";
            note.textContent = "+ " + (files.length - 1) + " more selected file" + (files.length > 2 ? "s" : "") + ".";
            body.appendChild(note);
        }
    }

    function shouldSkip(input) {
        if (!input) return true;
        if (input.getAttribute("data-ordesk-file-preview") === "off") return true;
        const name = String(input.name || "").trim().toLowerCase();
        // Data-import pickers and Admin Office's item-photo editor already have their own dedicated preview/validation UI.
        return ["import_file", "master_file", "item_photo"].includes(name);
    }

    function enhance(input) {
        if (!input || input.type !== "file" || enhancedInputs.has(input) || shouldSkip(input)) return;
        enhancedInputs.add(input);
        input.setAttribute("data-ordesk-file-preview", "1");
        const preview = makePreviewShell(input);
        input.addEventListener("change", function () {
            render(input, preview);
        });
        render(input, preview);
    }

    function scan(root) {
        if (!root) return;
        if (root.matches && root.matches('input[type="file"]')) enhance(root);
        if (root.querySelectorAll) root.querySelectorAll('input[type="file"]').forEach(enhance);
    }

    function init() {
        scan(document);
        const observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) scan(node);
                });
            });
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });

        window.addEventListener("beforeunload", function () {
            document.querySelectorAll('input[type="file"][data-ordesk-file-preview="1"]').forEach(revokeUrls);
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init, { once: true });
    } else {
        init();
    }
})();
