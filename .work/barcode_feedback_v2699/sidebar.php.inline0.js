
    (function () {
        try {
            if (localStorage.getItem("ordeskSidebarCollapsed") === "1") {
                document.documentElement.classList.add("ordesk-sidebar-collapsed");
            }
        } catch (error) {
            // Keep sidebar usable even when storage is blocked.
        }
    })();

    // PATCH 147 fail-safe: if PHP count and visible page card ever disagree,
    // copy the Billing Check card count into the For Billing Check submenu badge.
    document.addEventListener("DOMContentLoaded", function () {
        var billingLink = document.querySelector('[data-sidebar-badge-target="billing-check"]');
        if (!billingLink) return;

        var currentBadge = billingLink.querySelector(".nav-badge");
        var currentCount = currentBadge ? parseInt(currentBadge.textContent || "0", 10) || 0 : 0;
        var serverCount = parseInt(billingLink.getAttribute("data-server-count") || "0", 10) || 0;
        var parentCount = parseInt(billingLink.getAttribute("data-parent-count") || "0", 10) || 0;
        var cardCount = 0;
        document.querySelectorAll(".stat-card, .summary-card, .metric-card, .dashboard-card, .card").forEach(function (card) {
            var text = (card.textContent || "").replace(/\s+/g, " ").trim().toLowerCase();
            if (text.indexOf("billing check") !== -1) {
                var numMatch = text.match(/billing check\s*(\d+)/i) || text.match(/(\d+)\s*needs billing check/i);
                if (numMatch) cardCount = Math.max(cardCount, parseInt(numMatch[1], 10) || 0);
            }
        });
        var finalCount = Math.max(currentCount, serverCount, parentCount, cardCount);
        if (finalCount > 0 && !currentBadge) {
            var badge = document.createElement("span");
            badge.className = "nav-badge submenu-force-badge";
            badge.textContent = String(finalCount);
            billingLink.appendChild(badge);
        } else if (finalCount > currentCount && currentBadge) {
            currentBadge.textContent = String(finalCount);
            currentBadge.classList.add("submenu-force-badge");
        }
    });
