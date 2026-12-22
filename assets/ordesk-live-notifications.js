/* patch-v2.699: preserve explicit feedback availability in live counts and views. */
/* PATCH 322: Stock Requests join the existing live revision/page-sync transport. */
/* PATCH 294: Production-safe live notification transport and retry UI. */
/* PATCH 224: Live notifications plus automatic current-page transaction syncing. */
(function () {
    "use strict";

    var root = document.getElementById("ordeskLiveNotifications");
    if (!root || root.dataset.started === "1") return;
    root.dataset.started = "1";

    var endpoint = root.getAttribute("data-endpoint") || "live_notifications.php";
    var csrf = root.getAttribute("data-csrf") || "";
    var bell = root.querySelector("[data-live-bell]");
    var badge = root.querySelector("[data-live-badge]");
    var dot = root.querySelector("[data-live-dot]");
    var panel = root.querySelector("[data-live-panel]");
    var list = root.querySelector("[data-live-list]");
    var statusText = root.querySelector("[data-live-status]");
    var summary = root.querySelector("[data-live-summary]");
    var markAllButton = root.querySelector("[data-live-mark-all]");
    var soundButton = root.querySelector("[data-live-sound]");
    var closeButton = root.querySelector("[data-live-close]");
    var toasts = document.getElementById("ordeskLiveToasts");
    var center = document.querySelector("[data-notification-center]");
    var centerList = center ? center.querySelector("[data-center-list]") : null;
    var centerFilter = "all";
    var source = null;
    var syncTimer = null;
    var reconnectTimer = null;
    var sseWatchdogTimer = null;
    var currentHash = "";
    var currentItems = [];
    var feedbackUnavailable = root.getAttribute("data-feedback-unavailable") === "1";
    var seenKeys = new Set();
    var initialized = false;
    var syncInFlight = false;
    var sseHealthy = false;
    var lastSseMessageAt = 0;
    var sseBlockedUntil = 0;
    var soundEnabled = (function () { try { return window.localStorage.getItem("ordeskNotificationSound") === "1"; } catch (error) { return false; } }());
    var currentModuleRevisions = {};
    var currentContentSignature = "";
    var currentPageFile = String(window.location.pathname || "").split("/").pop().toLowerCase() || "dashboard.php";
    var notificationDrivenPageSync = currentPageFile === "dashboard.php";
    var pageSyncTimer = null;
    var pageSyncInFlight = false;
    var pageSyncPending = false;
    var pageSyncFailures = 0;
    var pageModules = detectPageModules();
    var pageModuleParam = pageModules.join(",");

    function escapeHtml(value) {
        return String(value == null ? "" : value).replace(/[&<>'"]/g, function (char) {
            return {"&":"&amp;","<":"&lt;",">":"&gt;","'":"&#39;",'"':"&quot;"}[char];
        });
    }

    function safeUrl(value) {
        var url = String(value || "");
        if (!url || /^\s*(javascript|data):/i.test(url)) return "#";
        return url;
    }


    function detectPageModules() {
        var file = currentPageFile;
        var map = {
            "dashboard.php": [],
            "jobs_ticketing.php": ["JOBS"],
            "goldsmith_accomplishments.php": ["JOBS"],
            "pouch_delivery.php": ["POUCH","STOCKREQ"],
            "stock_requests.php": ["STOCKREQ","POUCH"],
            "stock_transfers.php": ["STOCKTRANSFER"],
            "admin_supplies.php": ["SUPPLIES"],
            "inventory.php": ["SUPPLIES"],
            "display_assets.php": ["DISPLAY"],
            "billing_ticketing.php": ["BILLING"],
            "card_ticketing.php": ["CARD"],
            "hr_ticketing.php": ["HR"],
            "hr_inventory_request.php": ["HR_INVENTORY"],
            "creatives.php": ["CREATIVES","CREATIVE_MATERIALS"],
            "secure_storage.php": ["CREATIVE_MATERIALS"],
            "audit.php": ["AUDIT"],
            "charges_monitoring.php": ["CHARGES"],
            "audit_adjustments.php": ["AUDIT_ADJUSTMENTS"],
            "ceo_approvals.php": ["CEO_APPROVALS"],
            "log_approvals.php": ["LOG_APPROVALS"],
            "admin_tickets.php": ["ADMIN_TICKETS"],
            "monthly_supplies.php": ["MONTHLY_SUPPLIES"]
        };
        return map[file] || [];
    }

    function endpointUrl(params) {
        var query = new URLSearchParams(params || {});
        if (pageModuleParam) query.set("modules", pageModuleParam);
        query.set("t", String(Date.now()));
        return endpoint + (endpoint.indexOf("?") >= 0 ? "&" : "?") + query.toString();
    }


    function showLoadProblem(message) {
        if (!initialized && list) {
            list.innerHTML = '<div class="ordesk-live-empty">' + escapeHtml(message || "Unable to load notifications. Retrying...") + '</div>';
        }
        if (!initialized && summary) summary.textContent = "Retrying notification sync...";
    }

    function fetchJson(url, options, timeoutMs) {
        options = options || {};
        timeoutMs = Math.max(3000, Number(timeoutMs) || 12000);
        var controller = window.AbortController ? new AbortController() : null;
        var timer = controller ? window.setTimeout(function () { controller.abort(); }, timeoutMs) : null;
        if (controller) options.signal = controller.signal;

        return fetch(url, options).then(function (response) {
            if (response.status === 401 || response.url.indexOf("login.php") >= 0) throw new Error("session");
            return response.text().then(function (text) {
                if (!response.ok) throw new Error("http:" + response.status);
                var payload;
                try { payload = JSON.parse(text || "{}"); }
                catch (error) { throw new Error("invalid-json"); }
                if (!payload || payload.ok === false) throw new Error((payload && payload.message) || "notification-error");
                return payload;
            });
        }).finally(function () {
            if (timer) window.clearTimeout(timer);
        });
    }

    function isVisibleElement(element) {
        if (!element || !element.isConnected) return false;
        var style = window.getComputedStyle(element);
        return style.display !== "none" && style.visibility !== "hidden" && Number(style.opacity || 1) !== 0;
    }

    function hasOpenWorkspaceOverlay() {
        var selectors = [
            "dialog[open]", "[aria-modal='true']", ".modal.show", ".modal.is-open", ".modal.open",
            ".drawer.show", ".drawer.is-open", ".drawer.open", ".offcanvas.show",
            ".create-pouch-modal.show", ".create-pouch-modal.open", ".view-drawer.open",
            ".modal-overlay.show", ".modal-overlay.active"
        ];
        return selectors.some(function (selector) {
            return Array.prototype.some.call(document.querySelectorAll(selector), isVisibleElement);
        });
    }

    function pageSyncIsSafe() {
        if (document.hidden || pageSyncInFlight || hasOpenWorkspaceOverlay()) return false;
        var main = document.querySelector(".main");
        if (!main) return false;
        var active = document.activeElement;
        if (active && main.contains(active) && active.matches("input,select,textarea,[contenteditable='true']")) return false;
        if (main.querySelector("form[data-ordesk-live-dirty='1']")) return false;
        return true;
    }

    function stableNodeKey(node) {
        if (!node || node.nodeType !== 1) return "";
        var tag = node.tagName.toLowerCase();
        if (node.id) return tag + "#" + node.id;
        var idAttributes = ["data-job-id","data-ticket-id","data-pouch-id","data-request-id","data-record-id","data-charge-id","data-adjustment-id","data-display-id","data-asset-id","data-row-id","data-id","data-tab"];
        for (var i = 0; i < idAttributes.length; i++) {
            var value = node.getAttribute(idAttributes[i]);
            if (value) return tag + "[" + idAttributes[i] + "=" + value + "]";
        }
        if (tag === "tr") {
            var firstCell = node.querySelector(":scope > th, :scope > td");
            var rowText = firstCell ? firstCell.textContent.trim() : "";
            if (rowText) return "tr:" + rowText;
        }
        if (tag === "form") {
            var actionInput = node.querySelector("input[name='action']");
            var recordInput = node.querySelector("input[name$='_id'],input[name='id']");
            if (actionInput) return "form:" + actionInput.value + ":" + (recordInput ? recordInput.value : "");
        }
        if (/^(input|select|textarea|button)$/.test(tag) && node.getAttribute("name")) {
            return tag + ":" + node.getAttribute("name") + ":" + (node.getAttribute("value") || "");
        }
        return "";
    }

    function sameNodeKind(oldNode, newNode) {
        if (!oldNode || !newNode || oldNode.nodeType !== newNode.nodeType) return false;
        return oldNode.nodeType !== 1 || oldNode.tagName === newNode.tagName;
    }

    function preserveNode(node) {
        if (!node || node.nodeType !== 1) return false;
        if (node.matches("[data-live-preserve],form[data-ordesk-live-dirty='1']")) return true;
        var active = document.activeElement;
        return !!(active && (node === active || (node.tagName === "FORM" && node.contains(active))));
    }

    function syncAttributes(oldElement, newElement) {
        var preserveValue = preserveNode(oldElement);
        Array.prototype.slice.call(oldElement.attributes).forEach(function (attribute) {
            if (!newElement.hasAttribute(attribute.name) && attribute.name !== "data-ordesk-live-dirty") oldElement.removeAttribute(attribute.name);
        });
        Array.prototype.slice.call(newElement.attributes).forEach(function (attribute) {
            if (preserveValue && /^(value|checked|selected)$/i.test(attribute.name)) return;
            if (oldElement.getAttribute(attribute.name) !== attribute.value) oldElement.setAttribute(attribute.name, attribute.value);
        });
        if (!preserveValue) {
            if (oldElement instanceof HTMLInputElement) {
                if (oldElement.type !== "file") oldElement.value = newElement.value;
                oldElement.checked = newElement.checked;
            } else if (oldElement instanceof HTMLTextAreaElement) {
                oldElement.value = newElement.value;
            } else if (oldElement instanceof HTMLSelectElement) {
                oldElement.value = newElement.value;
            } else if (oldElement.tagName === "DETAILS") {
                oldElement.open = newElement.open;
            }
        }
    }

    function morphNode(oldNode, newNode) {
        if (!sameNodeKind(oldNode, newNode)) {
            oldNode.replaceWith(newNode.cloneNode(true));
            return;
        }
        if (oldNode.nodeType === 3 || oldNode.nodeType === 8) {
            if (oldNode.nodeValue !== newNode.nodeValue) oldNode.nodeValue = newNode.nodeValue;
            return;
        }
        if (oldNode.nodeType !== 1 || preserveNode(oldNode)) return;
        if (oldNode.tagName === "SCRIPT" || oldNode.tagName === "STYLE") return;
        syncAttributes(oldNode, newNode);
        morphChildren(oldNode, newNode);
    }

    function morphChildren(oldParent, newParent) {
        var originalChildren = Array.prototype.slice.call(oldParent.childNodes);
        var keyed = new Map();
        originalChildren.forEach(function (child) {
            var key = stableNodeKey(child);
            if (key && !keyed.has(key)) keyed.set(key, child);
        });
        var used = new Set();
        var cursor = oldParent.firstChild;
        Array.prototype.slice.call(newParent.childNodes).forEach(function (newChild) {
            var key = stableNodeKey(newChild);
            var match = key ? keyed.get(key) : null;
            if (match && (used.has(match) || !sameNodeKind(match, newChild))) match = null;
            if (!match) {
                var probe = cursor;
                while (probe && (used.has(probe) || !sameNodeKind(probe, newChild) || (stableNodeKey(probe) && stableNodeKey(probe) !== key))) probe = probe.nextSibling;
                match = probe;
            }
            if (!match) {
                var clone = newChild.cloneNode(true);
                oldParent.insertBefore(clone, cursor);
                used.add(clone);
                return;
            }
            if (match !== cursor) oldParent.insertBefore(match, cursor);
            morphNode(match, newChild);
            used.add(match);
            cursor = match.nextSibling;
        });
        originalChildren.forEach(function (child) {
            if (!used.has(child) && child.parentNode === oldParent && !preserveNode(child)) child.remove();
        });
    }

    function flashPageUpdated() {
        var main = document.querySelector(".main");
        if (!main) return;
        main.classList.remove("ordesk-live-content-updated");
        void main.offsetWidth;
        main.classList.add("ordesk-live-content-updated");
        window.setTimeout(function () { main.classList.remove("ordesk-live-content-updated"); }, 900);
    }

    function performPageSync() {
        if (!pageSyncPending || (!pageModules.length && !notificationDrivenPageSync)) return;
        if (!pageSyncIsSafe()) {
            if (pageSyncTimer) window.clearTimeout(pageSyncTimer);
            pageSyncTimer = window.setTimeout(performPageSync, 1200);
            return;
        }
        pageSyncPending = false;
        pageSyncInFlight = true;
        var pageUrl = window.location.href.split("#")[0];
        fetch(pageUrl, {
            credentials: "same-origin",
            cache: "no-store",
            headers: {"X-Requested-With":"XMLHttpRequest", "X-ORDESK-Live-Page":"1", "Cache-Control":"no-cache"}
        }).then(function (response) {
            if (response.status === 401 || response.url.indexOf("login.php") >= 0) throw new Error("session");
            if (!response.ok) throw new Error("http");
            return response.text();
        }).then(function (html) {
            var documentCopy = new DOMParser().parseFromString(html, "text/html");
            var currentMain = document.querySelector(".main");
            var nextMain = documentCopy.querySelector(".main");
            if (!currentMain || !nextMain) throw new Error("main");
            currentMain.setAttribute("aria-busy", "true");
            morphNode(currentMain, nextMain);
            currentMain.removeAttribute("aria-busy");
            pageSyncFailures = 0;
            flashPageUpdated();
            document.dispatchEvent(new CustomEvent("ordesk:live-page-updated", {detail:{modules:pageModules.slice()}}));
        }).catch(function () {
            pageSyncFailures++;
            pageSyncPending = true;
        }).finally(function () {
            pageSyncInFlight = false;
            if (pageSyncPending) {
                if (pageSyncTimer) window.clearTimeout(pageSyncTimer);
                pageSyncTimer = window.setTimeout(performPageSync, pageSyncFailures >= 3 ? 5000 : 1500);
            }
        });
    }

    function queuePageSync() {
        if (!pageModules.length && !notificationDrivenPageSync) return;
        pageSyncPending = true;
        if (pageSyncTimer) window.clearTimeout(pageSyncTimer);
        pageSyncTimer = window.setTimeout(performPageSync, 250);
    }

    function pageRevisionChanged(nextRevisions) {
        nextRevisions = nextRevisions || {};
        if (!initialized) return false;
        return pageModules.some(function (module) {
            return currentModuleRevisions[module] && nextRevisions[module] && currentModuleRevisions[module] !== nextRevisions[module];
        });
    }

    function relativeTime(value) {
        var time = Date.parse(String(value || "").replace(" ", "T"));
        if (!isFinite(time)) return "";
        var seconds = Math.max(0, Math.floor((Date.now() - time) / 1000));
        if (seconds < 60) return "Now";
        if (seconds < 3600) return Math.floor(seconds / 60) + "m";
        if (seconds < 86400) return Math.floor(seconds / 3600) + "h";
        return Math.floor(seconds / 86400) + "d";
    }

    function setConnection(mode) {
        if (!dot || !statusText) return;
        dot.classList.remove("is-live", "is-fallback");
        if (mode === "live") {
            dot.classList.add("is-live");
            statusText.textContent = "Live";
        } else if (mode === "fallback") {
            dot.classList.add("is-fallback");
            statusText.textContent = "Live sync";
        } else {
            statusText.textContent = "Connecting";
        }
    }

    function updateBadge(count) {
        count = Math.max(0, Number(count) || 0);
        if (!badge) return;
        if (feedbackUnavailable) {
            badge.textContent = "!"; badge.hidden = false;
            bell.setAttribute("aria-label", "Installation feedback count unavailable");
            return;
        }
        badge.textContent = count > 99 ? "99+" : String(count);
        badge.hidden = count <= 0;
        bell.setAttribute("aria-label", count > 0 ? count + " notification(s) need attention" : "Notifications");
    }

    function replaceLinkBadge(link, count, unavailable) {
        if (!link) return;
        var old = link.querySelector(":scope > .nav-badge");
        if (unavailable) {
            if (!old) { old = document.createElement("span"); old.className = "nav-badge"; link.appendChild(old); }
            old.textContent = "!";
            old.setAttribute("title", "Installation feedback count unavailable");
            old.setAttribute("aria-label", "Installation feedback count unavailable");
            return;
        }
        if (old) { old.removeAttribute("title"); old.removeAttribute("aria-label"); }
        count = Math.max(0, Number(count) || 0);
        if (count <= 0) {
            if (old) old.remove();
            return;
        }
        if (!old) {
            old = document.createElement("span");
            old.className = "nav-badge";
            link.appendChild(old);
        }
        old.textContent = String(count);
    }

    var lastModuleCounts = {};

    // V2.854: opening My Audit Schedule / Schedule Monitoring marks the Audit Calendar notices it shows as read.
    function autoClearCalendar(items) {
        var calPage = (window.location.pathname.match(/(?:^|\/)((?:audit|mis)_calendar\.php)$/) || [])[1];
        if (!calPage) return;
        var params = new URLSearchParams(window.location.search);
        var view = params.get("view") || "", ws = params.get("workspace") || "calendar";
        // V2.855: own notices (view=mine links) also clear on the Audit Schedule calendar without a staff filter.
        var ownCalendar = view === "mine" || ((view === "" || view === "dashboard") && ws === "calendar" && !params.has("auditors[]"));
        var dest = ownCalendar ? "view=mine" : (ws === "schedule" ? "workspace=schedule" : "");
        if (!dest) return;
        markRead(items.filter(function (item) {
            return !item.is_read && String(item.url || "").indexOf(calPage + "?" + dest) === 0;
        }).map(function (item) { return item.event_key; }));
    }

    // John 2026-12-04: opening an LGT request clears its sidebar badge (the item is marked read).
    function autoClearLgt(items) {
        var pg = window.location.pathname.match(/(^|\/)((?:ceo|log)_approvals\.php)$/);
        if (!pg) return;
        var params = new URLSearchParams(window.location.search);
        if (params.get("mode") !== "view" || !params.get("id")) return;
        var dest = pg[2] + "?mode=view&id=" + params.get("id");
        markRead(items.filter(function (item) { return !item.is_read && String(item.url || "") === dest; }).map(function (item) { return item.event_key; }));
    }

    function updateModuleBadges(counts) {
        counts = counts || {};
        var routes = {
            POUCH: "a[href^='pouch_delivery.php']",
            // STOCKREQ: handled below on the group summary only (the first stock_requests link is a sub-item and carries its own server count).
            STOCKTRANSFER: "a[href^='stock_transfers.php']",
            DISPLAY: "a[href^='display_assets.php']",
            BILLING: "a[href^='billing_ticketing.php']",
            CARD: "a[href^='card_ticketing.php']",
            HR: "a[href^='hr_ticketing.php']",
            HR_INVENTORY: "a[href^='hr_inventory_request.php']",
            SUPPLIES: "a[href^='admin_supplies.php']",
            CREATIVES: "a[href^='creatives.php']",
            AUDIT: "a[href^='audit.php']",
            CEO_APPROVALS: "a[href^='ceo_approvals.php']",
            LOG_APPROVALS: "a[href^='log_approvals.php']",
            ADMIN_TICKETS: "a[href^='admin_tickets.php']",
            MONTHLY_SUPPLIES: "a[href^='monthly_supplies.php']"
        };
        Object.keys(routes).forEach(function (module) {
            var link = document.querySelector(".sidebar " + routes[module]);
            if (link) replaceLinkBadge(link, counts[module] || 0, module === "STOCKREQ" && feedbackUnavailable);
        });
        lastModuleCounts = counts;
        var calLink = document.querySelector(".sidebar a[href^='audit_calendar.php'], .sidebar a[href^='mis_calendar.php'], .sidebar a[href^='admin_calendar.php']");
        if (calLink) {
            // V2.854: parent shows the total only while collapsed; expanded, the badge sits on the child it opens.
            var calTotal = Number(counts.AUDIT_CALENDAR || 0) + Number(counts.AUDIT_CALENDAR_REVIEW || 0);
            var calDetails = calLink.closest("details.side-dropdown");
            if (calDetails) {
                replaceLinkBadge(calDetails.querySelector("summary"), calDetails.open ? 0 : calTotal);
                if (!calDetails.hasAttribute("data-live-toggle")) {
                    calDetails.setAttribute("data-live-toggle", "1");
                    calDetails.addEventListener("toggle", function () { updateModuleBadges(lastModuleCounts); });
                }
            } else replaceLinkBadge(calLink, calTotal);
        }
        // Each destination item (sidebar submenu + page tab) carries only its own count.
        // V2.887: AUDIT_CALENDAR_ALL = Audit Schedule sidebar link, which now holds the Schedule Monitoring tab too.
        document.querySelectorAll("[data-live-badge^='AUDIT_CALENDAR'],[data-live-badge^='MIS_CALENDAR'],[data-live-badge^='ADMIN_CALENDAR']").forEach(function (el) { var k = el.getAttribute("data-live-badge"), m = k.match(/^(AUDIT_CALENDAR|MIS_CALENDAR|ADMIN_CALENDAR)_ALL$/); replaceLinkBadge(el, m ? Number(counts[m[1]] || 0) + Number(counts[m[1] + "_REVIEW"] || 0) : Number(counts[k] || 0)); });
        var stockRequestLink = document.querySelector(".sidebar a[href^='stock_requests.php']");
        if (stockRequestLink) {
            var stockDetails = stockRequestLink.closest("details.side-dropdown");
            var stockBadgeTarget = stockDetails ? stockDetails.querySelector("summary") : stockRequestLink;
            if (stockBadgeTarget) replaceLinkBadge(stockBadgeTarget, Number(counts.STOCKREQ || 0), feedbackUnavailable);
        }
        var jobCount = Number(counts.JOBS || 0);
        var jobsSummary = document.querySelector(".sidebar [data-jobs-default-href]");
        // V2.968: Stock Control's Jobs group badge follows the Work Queue badge (server count), not the notification count.
        if (jobsSummary && !jobsSummary.hasAttribute("data-static-badge")) replaceLinkBadge(jobsSummary, jobCount);
        var notificationLink = document.querySelector(".sidebar a[href^='notifications.php']");
        if (notificationLink) replaceLinkBadge(notificationLink, currentItems.filter(function (item) { return item.actionable; }).length, feedbackUnavailable);
    }

    function render(items, snapshot) {
        if (!list) return;
        if (!items.length) {
            list.innerHTML = '<div class="ordesk-live-empty">' + (feedbackUnavailable ? 'Installation feedback notifications are temporarily unavailable.' : 'No notification needs your attention.') + '</div>';
        } else {
            list.innerHTML = items.map(function (item) {
                var classes = "ordesk-live-card" + (item.is_read ? "" : " is-unread") + (item.actionable ? " is-actionable" : "");
                return '<a class="' + classes + '" href="' + escapeHtml(safeUrl(item.url)) + '" data-event-key="' + escapeHtml(item.event_key) + '">' +
                    '<div class="ordesk-live-card-top"><span class="ordesk-live-module">' + escapeHtml(item.module === 'PERMIT_FILES' ? 'Administrative Documents' : item.module === 'MY_CALENDAR' ? 'My Calendar' : item.module) + '</span><span class="ordesk-live-time">' + escapeHtml(relativeTime(item.updated_at)) + '</span></div>' +
                    '<div class="ordesk-live-card-title">' + escapeHtml(item.title) + '</div>' +
                    '<div class="ordesk-live-card-message">' + escapeHtml(item.message) + '</div>' +
                    '<span class="ordesk-live-card-action">' + escapeHtml(item.action_label || "Open") + ' →</span></a>';
            }).join("");
        }
        if (summary) summary.textContent = feedbackUnavailable ? "Installation feedback notifications are temporarily unavailable." : (snapshot.actionable_count || 0) + " need action · " + (snapshot.unread_count || 0) + " unread";
    }

    function moduleLabel(module) {
        var labels = {MY_CALENDAR:"My Calendar",PERMIT_FILES:"Administrative Documents",JOBS:"Jobs",POUCH:"Pouch Delivery",STOCKREQ:"Stock Requests",STOCKTRANSFER:"Stock Transfer",SUPPLIES:"Office Supplies",DISPLAY:"Display Assets",BILLING:"Billing Ticketing",CARD:"Sales Payment Approval",HR:"HR Requests",HR_INVENTORY:"HR Inventory",CREATIVES:"Marketing Materials",CREATIVE_MATERIALS:"Creative Materials",AUDIT:"Audit Findings",CHARGES:"Charges",AUDIT_ADJUSTMENTS:"Audit Adjustments",CEO_APPROVALS:"LGT Approvals",LOG_APPROVALS:"LOG Approvals",ADMIN_TICKETS:"Admin Tickets",MONTHLY_SUPPLIES:"Monthly Supplies"};
        return labels[String(module || "").toUpperCase()] || String(module || "").replace(/_/g, " ");
    }

    function fullTime(value) {
        var date = new Date(String(value || "").replace(" ", "T"));
        if (isNaN(date.getTime())) return "";
        return date.toLocaleString([], {month:"short", day:"2-digit", year:"numeric", hour:"2-digit", minute:"2-digit"});
    }

    function renderCenter(snapshot) {
        if (!center || !centerList) return;
        var actionableEl = center.querySelector("[data-center-actionable]");
        var unreadEl = center.querySelector("[data-center-unread]");
        var modulesEl = center.querySelector("[data-center-modules]");
        if (actionableEl) actionableEl.textContent = feedbackUnavailable ? "Unavailable" : String(snapshot.actionable_count || 0);
        if (unreadEl) unreadEl.textContent = feedbackUnavailable ? "Unavailable" : String(snapshot.unread_count || 0);
        if (modulesEl) modulesEl.textContent = feedbackUnavailable ? "Unavailable" : String(Object.keys(snapshot.module_counts || {}).length);
        var feedbackNotice = center.querySelector("[data-center-feedback-unavailable]");
        if (feedbackNotice) feedbackNotice.hidden = !feedbackUnavailable;
        var filtered = (snapshot.items || []).filter(function (item) {
            if (centerFilter === "actionable") return !!item.actionable;
            if (centerFilter === "updates") return !item.actionable;
            return true;
        });
        if (!filtered.length) {
            centerList.innerHTML = '<div class="notif-empty">' + (feedbackUnavailable ? 'Installation feedback notifications are temporarily unavailable.' : 'No notification in this view.') + '</div>';
            return;
        }
        centerList.innerHTML = filtered.map(function (item) {
            return '<a class="notif-card' + (item.is_read ? '' : ' is-unread') + '" href="' + escapeHtml(safeUrl(item.url)) + '" data-center-event-key="' + escapeHtml(item.event_key) + '" data-center-kind="' + (item.actionable ? 'actionable' : 'update') + '">' +
                '<div><div class="notif-card-top"><span class="notif-module">' + escapeHtml(moduleLabel(item.module)) + '</span>' + (item.actionable ? '<span class="notif-action-pill">Needs Action</span>' : '') + '<span class="notif-time">' + escapeHtml(fullTime(item.updated_at)) + '</span></div>' +
                '<div class="notif-card-title">' + escapeHtml(item.title) + '</div><div class="notif-card-message">' + escapeHtml(item.message) + '</div>' + (item.reference ? '<div class="notif-ref">' + escapeHtml(item.reference) + '</div>' : '') + '</div>' +
                '<span class="notif-open">' + escapeHtml(item.action_label || "Open") + ' →</span></a>';
        }).join("");
    }

    function playSound() {
        if (!soundEnabled) return;
        try {
            var AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;
            var ctx = new AudioContext();
            var osc = ctx.createOscillator();
            var gain = ctx.createGain();
            osc.frequency.value = 720;
            gain.gain.setValueAtTime(0.0001, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.08, ctx.currentTime + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.16);
            osc.connect(gain); gain.connect(ctx.destination); osc.start(); osc.stop(ctx.currentTime + 0.18);
        } catch (error) { /* Sound is optional. */ }
    }

    function showToast(item) {
        if (!toasts || !item || !item.actionable) return;
        var toast = document.createElement("div");
        toast.className = "ordesk-live-toast";
        toast.innerHTML = '<div class="ordesk-live-toast-title">' + escapeHtml(item.title) + '</div>' +
            '<div class="ordesk-live-toast-message">' + escapeHtml(item.message) + '</div>' +
            '<div class="ordesk-live-toast-actions"><button type="button" class="ordesk-live-toast-open">' + escapeHtml(item.action_label || "Open") + '</button><button type="button" class="ordesk-live-toast-close">Dismiss</button></div>';
        toast.querySelector(".ordesk-live-toast-open").addEventListener("click", function () {
            markRead([item.event_key], function () { window.location.href = safeUrl(item.url); });
        });
        toast.querySelector(".ordesk-live-toast-close").addEventListener("click", function () { toast.remove(); });
        toasts.prepend(toast);
        while (toasts.children.length > 3) toasts.lastElementChild.remove();
        window.setTimeout(function () { if (toast.isConnected) toast.remove(); }, 9000);
    }

    function applySnapshot(snapshot) {
        if (!snapshot || !Array.isArray(snapshot.items)) return;
        feedbackUnavailable = !!snapshot.feedback_unavailable;
        var nextRevisions = snapshot.module_revisions || {};
        var nextContentSignature = snapshot.items.map(function (item) {
            return [item.event_key, item.updated_at, item.actionable ? 1 : 0].join(":");
        }).sort().join("|");
        var shouldSyncPage = pageRevisionChanged(nextRevisions) || (initialized && notificationDrivenPageSync && currentContentSignature !== nextContentSignature);
        var incomingKeys = new Set(snapshot.items.map(function (item) { return item.event_key; }));
        if (initialized) {
            var newlyArrived = snapshot.items.filter(function (item) { return !seenKeys.has(item.event_key) && !item.is_read; });
            if (newlyArrived.length) {
                newlyArrived.slice(0, 3).forEach(showToast);
                playSound();
                bell.classList.remove("ordesk-live-page-pulse");
                void bell.offsetWidth;
                bell.classList.add("ordesk-live-page-pulse");
            }
        }
        seenKeys = incomingKeys;
        initialized = true;
        currentHash = String(snapshot.hash || "");
        currentItems = snapshot.items;
        currentModuleRevisions = nextRevisions;
        currentContentSignature = nextContentSignature;
        // Read Permit Files reminders stay listed but no longer count on the bell.
        updateBadge(Math.max(0, Number(snapshot.actionable_count || 0) - currentItems.filter(function (item) { return (item.module === 'PERMIT_FILES' || item.module === 'MY_CALENDAR') && item.is_read && item.actionable; }).length));
        render(currentItems, snapshot);
        updateModuleBadges(snapshot.module_counts || {});
        autoClearCalendar(snapshot.items);
        autoClearLgt(snapshot.items);
        renderCenter(snapshot);
        if (shouldSyncPage) queuePageSync();
    }

    function syncDelay() {
        if (document.hidden) return 12000;
        if (sseHealthy && (Date.now() - lastSseMessageAt) < 12000) return 10000;
        return 2500;
    }

    function scheduleSync(delay) {
        if (syncTimer) window.clearTimeout(syncTimer);
        syncTimer = window.setTimeout(runSmartSync, typeof delay === "number" ? delay : syncDelay());
    }

    function runSmartSync() {
        if (syncInFlight) { scheduleSync(700); return; }
        syncInFlight = true;
        var url = endpointUrl({poll:"1", hash:currentHash});
        fetchJson(url, {
            credentials: "same-origin",
            cache: "no-store",
            headers: {"X-Requested-With":"XMLHttpRequest", "Cache-Control":"no-cache"}
        }, 12000).then(function (payload) {
            if (payload && payload.snapshot) applySnapshot(payload.snapshot);
            if (!sseHealthy) setConnection("fallback");
        }).catch(function () {
            if (!sseHealthy) setConnection("connecting");
            showLoadProblem("Unable to load notifications. Retrying...");
        }).finally(function () {
            syncInFlight = false;
            scheduleSync();
        });
    }

    function clearSseWatchdog() {
        if (sseWatchdogTimer) window.clearTimeout(sseWatchdogTimer);
        sseWatchdogTimer = null;
    }

    function closeSse() {
        clearSseWatchdog();
        if (source) source.close();
        source = null;
        sseHealthy = false;
    }

    function queueSseReconnect(delay) {
        if (reconnectTimer) window.clearTimeout(reconnectTimer);
        reconnectTimer = window.setTimeout(connectSse, Math.max(1000, Number(delay) || 3000));
    }

    function connectSse() {
        if (!window.EventSource) { setConnection("fallback"); return; }
        if (Date.now() < sseBlockedUntil) {
            setConnection("fallback");
            queueSseReconnect(sseBlockedUntil - Date.now());
            return;
        }
        closeSse();
        setConnection("connecting");
        var receivedEvent = false;
        source = new EventSource(endpointUrl({stream:"1", hash:currentHash}));
        sseWatchdogTimer = window.setTimeout(function () {
            if (!receivedEvent) {
                closeSse();
                sseBlockedUntil = Date.now() + 60000;
                setConnection("fallback");
                queueSseReconnect(60000);
                scheduleSync(0);
            }
        }, 8000);
        source.addEventListener("notifications", function (event) {
            try {
                var payload = JSON.parse(event.data || "{}");
                if (payload.ok && payload.snapshot) applySnapshot(payload.snapshot);
                receivedEvent = true;
                sseHealthy = true;
                lastSseMessageAt = Date.now();
                clearSseWatchdog();
                setConnection("live");
            } catch (error) { /* Keep the smart sync running if a stream packet is malformed. */ }
        });
        source.addEventListener("reconnect", function () {
            closeSse();
            queueSseReconnect(1200);
        });
        source.onerror = function () {
            closeSse();
            setConnection("fallback");
            queueSseReconnect(5000);
            scheduleSync(0);
        };
    }

    function fetchInitialSnapshot() {
        return fetchJson(endpointUrl({}), {
            credentials:"same-origin",
            cache:"no-store",
            headers:{"X-Requested-With":"XMLHttpRequest", "Cache-Control":"no-cache"}
        }, 12000).then(function (payload) {
            if (payload && payload.snapshot) applySnapshot(payload.snapshot);
            return payload;
        });
    }

    function markRead(keys, done) {
        keys = Array.from(new Set((keys || []).filter(Boolean)));
        if (!keys.length) { if (done) done(); return; }
        var body = new URLSearchParams();
        body.set("action", "mark_read");
        body.set("csrf_token", csrf);
        keys.forEach(function (key) { body.append("event_keys[]", key); });
        fetchJson(endpointUrl({}), {method:"POST", credentials:"same-origin", headers:{"Content-Type":"application/x-www-form-urlencoded;charset=UTF-8","X-Requested-With":"XMLHttpRequest"}, body:body.toString()}, 12000)
            .then(function (payload) { if (payload && payload.snapshot) applySnapshot(payload.snapshot); })
            .catch(function () {})
            .finally(function () { if (done) done(); });
    }

    bell.addEventListener("click", function () {
        panel.classList.toggle("is-open");
        bell.setAttribute("aria-expanded", panel.classList.contains("is-open") ? "true" : "false");
    });
    closeButton.addEventListener("click", function () { panel.classList.remove("is-open"); bell.setAttribute("aria-expanded", "false"); });
    document.addEventListener("click", function (event) {
        if (panel.classList.contains("is-open") && !root.contains(event.target)) { panel.classList.remove("is-open"); bell.setAttribute("aria-expanded", "false"); }
    });
    list.addEventListener("click", function (event) {
        var card = event.target.closest("[data-event-key]");
        if (!card) return;
        event.preventDefault();
        markRead([card.getAttribute("data-event-key")], function () { window.location.href = safeUrl(card.getAttribute("href")); });
    });
    if (center) {
        center.addEventListener("click", function (event) {
            var filterButton = event.target.closest("[data-center-filter]");
            if (filterButton) {
                centerFilter = filterButton.getAttribute("data-center-filter") || "all";
                center.querySelectorAll("[data-center-filter]").forEach(function (button) { button.classList.toggle("is-active", button === filterButton); });
                renderCenter({items:currentItems, actionable_count:currentItems.filter(function(item){return item.actionable;}).length, unread_count:currentItems.filter(function(item){return !item.is_read;}).length, module_counts:currentItems.reduce(function(acc,item){if(item.actionable) acc[item.module]=(acc[item.module]||0)+1;return acc;},{})});
                return;
            }
            var centerCard = event.target.closest("[data-center-event-key]");
            if (centerCard) {
                event.preventDefault();
                markRead([centerCard.getAttribute("data-center-event-key")], function () { window.location.href = safeUrl(centerCard.getAttribute("href")); });
            }
        });
    }
    markAllButton.addEventListener("click", function () {
        markRead(currentItems.filter(function (item) { return !item.is_read; }).map(function (item) { return item.event_key; }));
    });
    soundButton.addEventListener("click", function () {
        soundEnabled = !soundEnabled;
        try { window.localStorage.setItem("ordeskNotificationSound", soundEnabled ? "1" : "0"); } catch (error) { /* Storage may be disabled by the browser. */ }
        soundButton.classList.toggle("is-on", soundEnabled);
        soundButton.textContent = soundEnabled ? "Sound On" : "Sound Off";
        if (soundEnabled) playSound();
    });
    soundButton.classList.toggle("is-on", soundEnabled);
    soundButton.textContent = soundEnabled ? "Sound On" : "Sound Off";

    // Background alerts (Web Push). Everything is feature-checked and wrapped so the bell never breaks.
    (function () {
        try {
            var key = root.getAttribute("data-push-key") || "";
            var swUrl = root.getAttribute("data-push-sw") || "pmmd-live-sw.js";
            if (!key || !window.isSecureContext || !("serviceWorker" in navigator) || !("PushManager" in window) || !("Notification" in window)) return;
            var box = root.querySelector("[data-live-push-box]");
            var banner = root.querySelector("[data-live-push-banner]");
            var blocked = root.querySelector("[data-live-push-blocked]");
            var chip = root.querySelector("[data-live-push]");
            var chipOff = root.querySelector("[data-live-push-off]");
            var btnOn = root.querySelector("[data-live-push-on]");
            var btnLater = root.querySelector("[data-live-push-later]");
            if (!box || !banner || !blocked || !chip || !chipOff || !btnOn || !btnLater) return;
            function flag(name, value) {
                try {
                    if (value === undefined) return window.localStorage.getItem(name) === "1";
                    if (value) window.localStorage.setItem(name, "1"); else window.localStorage.removeItem(name);
                } catch (error) { /* Storage may be disabled by the browser. */ }
                return false;
            }
            function view(state) {
                banner.hidden = state !== "banner";
                blocked.hidden = state !== "blocked";
                box.hidden = banner.hidden && blocked.hidden;
                chip.hidden = chipOff.hidden = state !== "on";
            }
            function post(action, sub) {
                var json = sub.toJSON ? sub.toJSON() : {};
                var keys = json.keys || {};
                var body = new URLSearchParams();
                body.set("action", action);
                body.set("csrf_token", csrf);
                body.set("endpoint", sub.endpoint);
                body.set("p256dh", keys.p256dh || "");
                body.set("auth", keys.auth || "");
                return fetch("push_subscribe.php", {method:"POST", credentials:"same-origin", headers:{"Content-Type":"application/x-www-form-urlencoded;charset=UTF-8","X-Requested-With":"XMLHttpRequest"}, body:body.toString()});
            }
            function keyBytes() {
                var raw = window.atob(key.replace(/-/g, "+").replace(/_/g, "/") + "===".slice((key.length + 3) % 4));
                return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
            }
            function subscribe() {
                return navigator.serviceWorker.register(swUrl, {updateViaCache:"none"}).then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
                    return reg.pushManager.getSubscription().then(function (existing) {
                        return existing || reg.pushManager.subscribe({userVisibleOnly:true, applicationServerKey:keyBytes()});
                    });
                }).then(function (sub) { return post("subscribe", sub).then(function () { view("on"); }); });
            }
            btnOn.addEventListener("click", function () {
                try {
                    Notification.requestPermission().then(function (result) {
                        if (result === "granted") { flag("ordeskPushOff", false); return subscribe(); }
                        view(result === "denied" ? "blocked" : "banner");
                    }).catch(function () {});
                } catch (error) { /* Older browsers: ignore. */ }
            });
            btnLater.addEventListener("click", function () { flag("ordeskPushBannerDismissed", true); view(""); });
            chipOff.addEventListener("click", function () {
                navigator.serviceWorker.getRegistration().then(function (reg) { return reg ? reg.pushManager.getSubscription() : null; }).then(function (sub) {
                    flag("ordeskPushOff", true);
                    view("banner");
                    if (!sub) return;
                    return post("unsubscribe", sub).catch(function () {}).then(function () { return sub.unsubscribe(); });
                }).catch(function () {});
            });
            var permission = Notification.permission;
            if (permission === "denied") view("blocked");
            else if (permission === "granted" && !flag("ordeskPushOff")) subscribe().catch(function () { view(""); });
            else if (permission === "granted" || !flag("ordeskPushBannerDismissed")) view("banner");
            else view("");
        } catch (error) { /* Push is optional; never break the bell. */ }
    }());

    document.addEventListener("input", function (event) {
        var form = event.target.closest ? event.target.closest(".main form") : null;
        if (form) form.setAttribute("data-ordesk-live-dirty", "1");
    }, true);
    document.addEventListener("change", function (event) {
        var form = event.target.closest ? event.target.closest(".main form") : null;
        if (form) form.setAttribute("data-ordesk-live-dirty", "1");
    }, true);
    document.addEventListener("submit", function (event) {
        var form = event.target.closest ? event.target.closest(".main form") : null;
        if (form) form.removeAttribute("data-ordesk-live-dirty");
    }, true);
    document.addEventListener("focusout", function () {
        if (pageSyncPending) window.setTimeout(performPageSync, 100);
    }, true);

    fetchInitialSnapshot().catch(function () {
        setConnection("fallback");
        showLoadProblem("Unable to load notifications. Retrying...");
    }).finally(function () {
        scheduleSync(0);
        connectSse();
    });
    document.addEventListener("visibilitychange", function () {
        scheduleSync(document.hidden ? 12000 : 0);
        if (!document.hidden && !source && Date.now() >= sseBlockedUntil) connectSse();
        if (!document.hidden && pageSyncPending) performPageSync();
    });
    window.addEventListener("ordesk-permit-documents-updated", function () { scheduleSync(0); });
    window.addEventListener("online", function () { scheduleSync(0); if (!source) connectSse(); if (pageSyncPending) performPageSync(); });
    window.addEventListener("beforeunload", function () {
        closeSse();
        if (syncTimer) window.clearTimeout(syncTimer);
        if (reconnectTimer) window.clearTimeout(reconnectTimer);
        if (pageSyncTimer) window.clearTimeout(pageSyncTimer);
    });
}());
