
    (function () {
        const root = document.documentElement;
        const toggle = document.getElementById("ordeskSidebarToggle");
        const storageKey = "ordeskSidebarCollapsed";

        if (!toggle) return;

        function syncToggleLabel() {
            const collapsed = root.classList.contains("ordesk-sidebar-collapsed");
            toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
            toggle.setAttribute("title", collapsed ? "Expand sidebar" : "Collapse sidebar");

            const label = toggle.querySelector(".sidebar-toggle-label");
            if (label) {
                label.textContent = collapsed ? "Expand sidebar" : "Collapse sidebar";
            }
        }

        syncToggleLabel();

        toggle.addEventListener("click", function () {
            const collapsed = root.classList.toggle("ordesk-sidebar-collapsed");
            try {
                localStorage.setItem(storageKey, collapsed ? "1" : "0");
            } catch (error) {
                // Sidebar still toggles for the current page when storage is unavailable.
            }
            syncToggleLabel();
        });

        document.querySelectorAll("[data-jobs-default-href]").forEach(function (summary) {
            summary.addEventListener("click", function (event) {
                if (event.target.closest(".chev")) {
                    return;
                }

                const href = summary.getAttribute("data-jobs-default-href");
                if (!href) return;

                event.preventDefault();
                window.location.href = href;
            }, true);
        });
    })();
