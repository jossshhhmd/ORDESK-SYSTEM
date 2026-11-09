
    (function () {
        const root = document.documentElement;
        const toggle = document.getElementById("ordeskSidebarToggle");
        const storageKey = "ordeskSidebarCollapsed";
        const mobileMenu = document.getElementById("ordeskMobileMenu");
        const mobileSidebar = document.getElementById("ordeskMobileSidebar");
        const mobileClose = mobileSidebar.querySelector(".ordesk-mobile-close");
        const backdrop = document.querySelector(".ordesk-mobile-backdrop");
        const mobileWidth = window.matchMedia("(max-width: 760px)");
        function setMobileMenu(open, restoreFocus) {
            root.classList.toggle("ordesk-mobile-open", open);
            mobileMenu.setAttribute("aria-expanded", String(open));
            backdrop.hidden = !open;
            if (open) mobileClose.focus();
            else if (restoreFocus) mobileMenu.focus();
        }
        mobileMenu.addEventListener("click", function () { setMobileMenu(true, false); });
        mobileClose.addEventListener("click", function () { setMobileMenu(false, true); });
        backdrop.addEventListener("click", function () { setMobileMenu(false, true); });
        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape" && root.classList.contains("ordesk-mobile-open")) setMobileMenu(false, true);
        });
        mobileWidth.addEventListener("change", function () { if (!mobileWidth.matches) setMobileMenu(false, false); });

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
