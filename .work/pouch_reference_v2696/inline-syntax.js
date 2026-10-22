function activatePouchTab(tabName) {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.rememberTab(tabName);
    }
    document.querySelectorAll(".tab-section").forEach(function (section) {
        section.classList.toggle("active-tab", section.dataset.tab === tabName);
    });

    document.querySelectorAll(".tab-btn").forEach(function (button) {
        button.classList.toggle("active", button.dataset.tabTarget === tabName);
    });

    setTimeout(function () {
        const activeSection = document.querySelector('.tab-section[data-tab="' + tabName + '"]');
        refreshSignaturePads(activeSection || document);
    }, 80);
}

function activateBranchGroup(groupName) {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.rememberBranch(groupName);
    }
    document.querySelectorAll(".branch-group-section").forEach(function (section) {
        section.classList.toggle("active", section.dataset.branchGroup === groupName);
    });

    document.querySelectorAll(".branch-filter-btn").forEach(function (button) {
        button.classList.toggle("active", button.dataset.branchTarget === groupName);
    });
}

function setupBranchGroups() {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.restoreBranch();
        return;
    }
    document.querySelectorAll(".branch-filter-btn").forEach(function (button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function () {
            activateBranchGroup(button.dataset.branchTarget);
        });
    });

    if (document.querySelector('.branch-group-section[data-branch-group="ALL"]')) {
        activateBranchGroup("ALL");
    }
}

function setupPouchTabs() {
    if (window.ordeskPouchReferenceSearch && document.getElementById('pouchReferenceQuery')) {
        window.ordeskPouchReferenceSearch.restoreTab();
        return;
    }
    document.querySelectorAll(".tab-btn").forEach(function (button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function () {
            activatePouchTab(button.dataset.tabTarget);
        });
    });

    const hash = window.location.hash.replace("#", "");
    if (hash && document.querySelector('.tab-section[data-tab="' + hash + '"]')) {
        activatePouchTab(hash);
    } else {
        activatePouchTab("all");
    }
}

function refreshSignaturePads(scope) {
    const root = scope || document;
    root.querySelectorAll(".signature-pad").forEach(function (canvas) {
        if (typeof canvas._resizeSignaturePad === "function" && canvas.dataset.hasInk !== "1") {
            canvas._resizeSignaturePad();
        }
    });
}

function setupSignaturePad(canvas) {
    if (!canvas || canvas.dataset.liveBound === "1") return;
    canvas.dataset.liveBound = "1";
    const ctx = canvas.getContext("2d");
    let drawing = false;

    function resizeCanvas() {
        const rect = canvas.getBoundingClientRect();
        const parentWidth = canvas.parentElement ? canvas.parentElement.clientWidth : 0;
        const cssWidth = rect.width || parentWidth || 620;
        const cssHeight = rect.height || 180;
        const ratio = window.devicePixelRatio || 1;

        canvas.width = Math.max(320, cssWidth) * ratio;
        canvas.height = Math.max(160, cssHeight) * ratio;
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.lineWidth = 2;
        ctx.lineCap = "round";
        ctx.strokeStyle = "#111827";
        canvas.dataset.ready = "1";
    }

    canvas._resizeSignaturePad = resizeCanvas;

    function getPoint(event) {
        const rect = canvas.getBoundingClientRect();
        const touch = event.touches && event.touches[0] ? event.touches[0] : event;
        return {
            x: touch.clientX - rect.left,
            y: touch.clientY - rect.top
        };
    }

    function start(event) {
        event.preventDefault();

        if (canvas.dataset.ready !== "1") {
            resizeCanvas();
        }

        drawing = true;
        const point = getPoint(event);
        ctx.beginPath();
        ctx.moveTo(point.x, point.y);
        canvas.dataset.hasInk = "1";
    }

    function move(event) {
        if (!drawing) return;
        event.preventDefault();
        const point = getPoint(event);
        ctx.lineTo(point.x, point.y);
        ctx.stroke();
        canvas.dataset.hasInk = "1";
    }

    function end(event) {
        if (event) event.preventDefault();
        drawing = false;
    }

    resizeCanvas();

    canvas.addEventListener("mousedown", start);
    canvas.addEventListener("mousemove", move);
    window.addEventListener("mouseup", end);

    canvas.addEventListener("touchstart", start, { passive: false });
    canvas.addEventListener("touchmove", move, { passive: false });
    canvas.addEventListener("touchend", end, { passive: false });

    const form = canvas.closest("form");
    const clearBtn = form ? form.querySelector(".clear-signature") : null;

    if (clearBtn) {
        clearBtn.addEventListener("click", function () {
            resizeCanvas();
            canvas.dataset.hasInk = "";
        });
    }
}

function confirmReceivePouch(form) {
    const receiverName = form.querySelector('[name="receiver_name"]');
    const receiverId = form.querySelector('[name="receiver_id_number"]');

    if (!receiverName || receiverName.value.trim() === "") {
        alert("Receiver name is required.");
        return false;
    }

    if (!receiverId || receiverId.value.trim() === "") {
        alert("Receiver ID Number is required.");
        return false;
    }

    return confirm("Receive this pouch and mark it as COMPLETED?");
}

function prepareSignatureSubmit(form) {
    const canvas = form.querySelector(".signature-pad");
    const hidden = form.querySelector(".signature-data");

    if (!canvas || !hidden) {
        alert("Signature pad not found.");
        return false;
    }

    if (typeof canvas._resizeSignaturePad === "function" && canvas.dataset.hasInk !== "1") {
        canvas._resizeSignaturePad();
    }

    if (canvas.dataset.hasInk !== "1") {
        alert("Signature is required.");
        return false;
    }

    hidden.value = canvas.toDataURL("image/png");
    return confirm("Receive this pouch and mark it as COMPLETED?");
}

function openCreatePouchModal() {
    const modal = document.getElementById("createPouchModal");
    if (!modal) return;
    modal.classList.add("open");
    document.body.style.overflow = "hidden";
}

function closeCreatePouchModal() {
    const modal = document.getElementById("createPouchModal");
    if (!modal) return;
    modal.classList.remove("open");
    document.body.style.overflow = "";
}

function addItemRow(containerId, codeName, categoryName, attachmentName, quantityName) {
    const container = document.getElementById(containerId);
    if (!container) return;

    const row = document.createElement("div");
    row.className = "multi-item-row";
    row.innerHTML = `
        <div class="form-group">
            <label>Item</label>
            <input type="text" name="${codeName}" placeholder="Item name">
        </div>
        <div class="form-group">
            <label>Description</label>
            <input type="text" name="${categoryName}" placeholder="Description or remarks">
        </div>
        <div class="form-group">
            <label>Attachment</label>
            <input type="file" name="${attachmentName}" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx">
        </div>
        <div class="form-group">
            <label>Quantity</label>
            <input type="number" name="${quantityName}" placeholder="Optional" min="0" step="0.01">
        </div>
        <button type="button" class="btn btn-light" onclick="clearOrRemoveItemRow(this)">Remove</button>
    `;

    container.appendChild(row);
    const firstInput = row.querySelector("input");
    if (firstInput) firstInput.focus();
}

function clearOrRemoveItemRow(button) {
    const row = button.closest(".multi-item-row");
    const container = button.closest(".multi-item-list");
    if (!row || !container) return;

    const rows = container.querySelectorAll(".multi-item-row");

    if (rows.length <= 1) {
        row.querySelectorAll("input").forEach(function(input) {
            input.value = "";
        });
        return;
    }

    row.remove();
}

function validateMultiItemForm(form) {
    const stockInputs = form.querySelectorAll('input[name="new_item_code[]"], input[name="item_code[]"]');
    const descInputs = form.querySelectorAll('input[name="new_category[]"], input[name="category[]"]');
    const attachmentInputs = form.querySelectorAll('input[name="new_attachment[]"], input[name="attachment[]"]');
    const qtyInputs = form.querySelectorAll('input[name="new_quantity[]"], input[name="quantity[]"]');
    let validRows = 0;

    stockInputs.forEach(function(input, index) {
        const stocks = input.value.trim();
        const description = descInputs[index] ? descInputs[index].value.trim() : "";
        const attachment = attachmentInputs[index] && attachmentInputs[index].files && attachmentInputs[index].files.length > 0;
        const qtyRaw = qtyInputs[index] ? qtyInputs[index].value.trim() : "";
        const qty = qtyRaw === "" ? 0 : Number(qtyRaw);

        if (stocks !== "" || description !== "" || attachment) {
            if (qty < 0) {
                alert("Quantity cannot be negative.");
                validRows = -999;
                return;
            }

            validRows++;
        }
    });

    if (validRows === -999) {
        return false;
    }

    if (validRows <= 0) {
        alert("Please add at least one Item, Description, or Attachment before saving.");
        return false;
    }

    const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
    submitButtons.forEach(function(button) {
        button.disabled = true;
        button.setAttribute("aria-disabled", "true");
        if (button.tagName === "BUTTON") {
            button.dataset.originalLabel = button.textContent;
            button.textContent = button.dataset.savingLabel || "Saving...";
        }
    });
    return true;
}

let activeCourierFormId = "";
let activeCourierDestination = "";

function resetCourierModal() {
    document.querySelectorAll('input[name="courier_modal_choice"]').forEach(function (radio) {
        radio.checked = false;
    });
    document.querySelectorAll('[data-courier-option]').forEach(function (option) {
        option.classList.remove('selected');
    });
    const officeWrap = document.getElementById('courierOfficeStaffWrap');
    const officeName = document.getElementById('courierOfficeStaffName');
    const otherWrap = document.getElementById('courierOtherWrap');
    const otherName = document.getElementById('courierOtherName');
    if (officeWrap) officeWrap.classList.remove('visible');
    if (officeName) officeName.value = '';
    if (otherWrap) otherWrap.classList.remove('visible');
    if (otherName) otherName.value = '';
    updateCourierConfirmState();
}

function updateCourierConfirmState() {
    const confirmButton = document.getElementById('courierConfirmButton');
    if (!confirmButton) return;
    const selected = document.querySelector('input[name="courier_modal_choice"]:checked');
    let canConfirm = !!selected;
    if (selected && selected.value === 'OFFICE_STAFF') {
        const officeName = document.getElementById('courierOfficeStaffName');
        canConfirm = !!(officeName && officeName.value.trim());
    } else if (selected && selected.value === 'OTHER') {
        const otherName = document.getElementById('courierOtherName');
        canConfirm = !!(otherName && otherName.value.trim());
    }
    confirmButton.disabled = !canConfirm;
}

function openCourierModal(formId, destinationLabel) {
    const form = document.getElementById(formId);
    const modal = document.getElementById('deliveryCourierModal');
    if (!form || !modal) return;
    activeCourierFormId = formId;
    activeCourierDestination = destinationLabel || 'destination';
    resetCourierModal();
    const confirmButton = document.getElementById('courierConfirmButton');
    if (confirmButton) { confirmButton.disabled = true; confirmButton.textContent = 'Confirm Dispatch'; }
    const subtitle = document.getElementById('courierModalSubtitle');
    if (subtitle) subtitle.textContent = 'Choose how this pouch will be delivered to ' + activeCourierDestination + '.';
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

function openAssignCourierModal(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    const target = form.querySelector('select[name="target_branch"]');
    if (!target || !target.value) {
        alert('Please select a branch first.');
        if (target) target.focus();
        return;
    }
    openCourierModal(formId, target.value);
}

function closeCourierModal() {
    const modal = document.getElementById('deliveryCourierModal');
    if (modal) {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    }
    activeCourierFormId = '';
    activeCourierDestination = '';
    document.body.style.overflow = '';
}

function confirmCourierAndSend() {
    const form = document.getElementById(activeCourierFormId);
    if (!form) return;
    const selected = document.querySelector('input[name="courier_modal_choice"]:checked');
    if (!selected) {
        alert('Please select a delivery courier.');
        return;
    }
    const courier = selected.value;
    const officeNameInput = document.getElementById('courierOfficeStaffName');
    const officeName = officeNameInput ? officeNameInput.value.trim() : '';
    const otherNameInput = document.getElementById('courierOtherName');
    const otherName = otherNameInput ? otherNameInput.value.trim() : '';
    if (courier === 'OFFICE_STAFF' && officeName === '') {
        alert('Please enter the name of the office staff carrying the pouch.');
        if (officeNameInput) officeNameInput.focus();
        return;
    }
    if (courier === 'OTHER' && otherName === '') {
        alert('Please enter the courier or person name.');
        if (otherNameInput) otherNameInput.focus();
        return;
    }
    const courierField = form.querySelector('input[name="delivery_courier"]');
    const nameField = form.querySelector('input[name="delivery_courier_name"]');
    if (courierField) courierField.value = courier;
    if (nameField) nameField.value = courier === 'OFFICE_STAFF' ? officeName : (courier === 'OTHER' ? otherName : '');
    const confirmButton = document.getElementById('courierConfirmButton');
    if (confirmButton) {
        confirmButton.disabled = true;
        confirmButton.textContent = 'Dispatching...';
    }
    form.submit();
}

document.addEventListener('change', function (event) {
    if (!event.target.matches('input[name="courier_modal_choice"]')) return;
    const selectedValue = event.target.value;
    document.querySelectorAll('[data-courier-option]').forEach(function (option) {
        option.classList.toggle('selected', option.getAttribute('data-courier-option') === selectedValue);
    });
    const officeWrap = document.getElementById('courierOfficeStaffWrap');
    const officeName = document.getElementById('courierOfficeStaffName');
    const otherWrap = document.getElementById('courierOtherWrap');
    const otherName = document.getElementById('courierOtherName');
    if (officeWrap) officeWrap.classList.toggle('visible', selectedValue === 'OFFICE_STAFF');
    if (otherWrap) otherWrap.classList.toggle('visible', selectedValue === 'OTHER');
    if (selectedValue !== 'OFFICE_STAFF' && officeName) officeName.value = '';
    if (selectedValue !== 'OTHER' && otherName) otherName.value = '';
    updateCourierConfirmState();
    if (selectedValue === 'OFFICE_STAFF' && officeName) setTimeout(function () { officeName.focus(); }, 50);
    if (selectedValue === 'OTHER' && otherName) setTimeout(function () { otherName.focus(); }, 50);
});

document.addEventListener('input', function (event) {
    if (!event.target.matches('#courierOfficeStaffName, #courierOtherName')) return;
    updateCourierConfirmState();
});

function openPouchDetails(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add("open");
    document.body.style.overflow = "hidden";
    setTimeout(function () {
        refreshSignaturePads(modal);
    }, 80);
}

function closePouchDetails(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.remove("open");
    document.body.style.overflow = "";
}

document.addEventListener("click", function (event) {
    if (event.target.classList && (event.target.classList.contains("pouch-detail-modal") || event.target.classList.contains("create-pouch-modal") || event.target.classList.contains("courier-modal"))) {
        event.target.classList.remove("open");
        document.body.style.overflow = "";
    }
});

document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
        document.querySelectorAll(".pouch-detail-modal.open, .create-pouch-modal.open, .courier-modal.open").forEach(function (modal) {
            modal.classList.remove("open");
        });
        document.body.style.overflow = "";
    }
});

const pmmdOfflineMode = false;
const pmmdQueueKey = "ordesk_pmmd_pending_actions_false";
let pmmdSyncRunning = false;

function pmmdLocalTimestamp() {
    const now = new Date();
    const pad = value => String(value).padStart(2, "0");
    return now.getFullYear() + "-" + pad(now.getMonth() + 1) + "-" + pad(now.getDate()) + " " + pad(now.getHours()) + ":" + pad(now.getMinutes()) + ":" + pad(now.getSeconds());
}

function pmmdReadQueue() {
    try {
        const parsed = JSON.parse(localStorage.getItem(pmmdQueueKey) || "[]");
        return Array.isArray(parsed) ? parsed : [];
    } catch (error) {
        return [];
    }
}

function pmmdWriteQueue(queue) {
    localStorage.setItem(pmmdQueueKey, JSON.stringify(queue));
}

function pmmdSetConnectionState() {
    if (!pmmdOfflineMode) return;
    const box = document.getElementById("pmmdConnectionState");
    const text = document.getElementById("pmmdConnectionText");
    if (!box || !text) return;

    box.classList.toggle("online", navigator.onLine);
    box.classList.toggle("offline", !navigator.onLine);
    text.textContent = navigator.onLine
        ? "Online — actions will sync immediately"
        : "Offline — actions will be saved as Pending Sync";
}

function pmmdRefreshPendingUi() {
    if (!pmmdOfflineMode) return;
    const queue = pmmdReadQueue();
    const box = document.getElementById("pmmdPendingSync");
    if (box) {
        box.classList.toggle("show", queue.length > 0);
        box.textContent = queue.length > 0
            ? queue.length + " action" + (queue.length === 1 ? "" : "s") + " Pending Sync. It will upload automatically when internet returns."
            : "";
    }

    document.querySelectorAll(".pmmd-action-form").forEach(function (form) {
        const action = form.dataset.pmmdAction || "";
        const pouchId = form.dataset.pouchId || "";
        const pending = queue.some(item => item.action === action && String(item.pouch_id) === String(pouchId));
        const button = form.querySelector("button[type='submit']");
        if (!button) return;

        if (!button.dataset.originalText) button.dataset.originalText = button.textContent;
        button.disabled = pending;
        button.textContent = pending ? "Pending Sync" : button.dataset.originalText;
    });
}

function pmmdQueueForm(form) {
    const data = {};
    new FormData(form).forEach(function (value, key) {
        if (typeof value === "string") data[key] = value;
    });

    const queue = pmmdReadQueue();
    const duplicate = queue.some(item => item.action === data.action && String(item.pouch_id) === String(data.pouch_id));
    if (!duplicate) {
        queue.push({
            id: data.action + ":" + data.pouch_id + ":" + Date.now(),
            action: data.action,
            pouch_id: data.pouch_id,
            payload: data,
            queued_at: pmmdLocalTimestamp()
        });
        pmmdWriteQueue(queue);
    }
    pmmdRefreshPendingUi();
}

async function pmmdSyncPendingActions() {
    if (!pmmdOfflineMode || !navigator.onLine || pmmdSyncRunning) return;
    let queue = pmmdReadQueue();
    if (queue.length === 0) return;

    pmmdSyncRunning = true;
    let syncedCount = 0;

    for (const item of [...queue]) {
        try {
            const body = new URLSearchParams();
            Object.entries(item.payload || {}).forEach(([key, value]) => body.append(key, String(value)));
            body.set("pmmd_sync_request", "1");

            const response = await fetch("pouch_delivery.php", {
                method: "POST",
                credentials: "same-origin",
                headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
                body: body.toString()
            });

            if (response.url.includes("login.php")) {
                break;
            }

            let syncResult = null;
            try {
                syncResult = await response.json();
            } catch (error) {
                syncResult = null;
            }

            if (!response.ok || !syncResult || syncResult.ok !== true) {
                const box = document.getElementById("pmmdPendingSync");
                if (box) {
                    box.classList.add("show");
                    box.textContent = (syncResult && syncResult.message)
                        ? "Pending Sync: " + syncResult.message
                        : "Pending Sync could not be uploaded. Refresh your login or try again when the connection is stable.";
                }
                break;
            }

            queue = queue.filter(entry => entry.id !== item.id);
            pmmdWriteQueue(queue);
            syncedCount++;
            pmmdRefreshPendingUi();
        } catch (error) {
            break;
        }
    }

    pmmdSyncRunning = false;
    if (syncedCount > 0) {
        window.location.reload();
    }
}

function pmmdFormatDuration(seconds) {
    const absolute = Math.abs(seconds);
    const days = Math.floor(absolute / 86400);
    const hours = Math.floor((absolute % 86400) / 3600);
    const minutes = Math.floor((absolute % 3600) / 60);
    return (days > 0 ? days + "d " : "") + hours + "h " + minutes + "m";
}

function pmmdStartLiveTimers() {
    if (!pmmdOfflineMode) return;
    const timers = document.querySelectorAll('[data-pmmd-timer="1"][data-live="1"]');
    timers.forEach(function (timer) {
        if (timer.dataset.liveTimerBound === "1") return;
        timer.dataset.liveTimerBound = "1";
        const initial = Number(timer.dataset.remainingSeconds || 0);
        const started = Date.now();

        function update() {
            const elapsed = Math.floor((Date.now() - started) / 1000);
            const remaining = initial - elapsed;
            timer.classList.toggle("ontime", remaining >= 0);
            timer.classList.toggle("overdue", remaining < 0);
            const small = timer.querySelector("small");
            const mainText = pmmdFormatDuration(remaining) + (remaining >= 0 ? " remaining" : " overdue");
            timer.childNodes.forEach(function (node) {
                if (node.nodeType === Node.TEXT_NODE) node.textContent = "";
            });
            timer.insertBefore(document.createTextNode(mainText + " "), small || timer.firstChild);
        }

        update();
        window.setInterval(update, 60000);
    });
}

if (pmmdOfflineMode) {
    document.addEventListener("submit", function (event) {
        const form = event.target.closest ? event.target.closest(".pmmd-action-form") : null;
        if (!form) return;

        const timestamp = form.querySelector('[name="client_action_at"]');
        if (timestamp) timestamp.value = pmmdLocalTimestamp();

        if (!navigator.onLine) {
            event.preventDefault();
            pmmdQueueForm(form);
        }
    });

    window.addEventListener("online", function () {
        pmmdSetConnectionState();
        pmmdSyncPendingActions();
    });
    window.addEventListener("offline", pmmdSetConnectionState);
}

function setupPouchLiveControls() {
    pmmdSetConnectionState();
    pmmdRefreshPendingUi();
    pmmdStartLiveTimers();
    setupPouchTabs();
    setupBranchGroups();

    document.querySelectorAll("[data-open-tab]").forEach(function (button) {
        if (button.dataset.liveBound === "1") return;
        button.dataset.liveBound = "1";
        button.addEventListener("click", function () {
            const target = button.dataset.openTab;
            activatePouchTab(target);
            const section = document.querySelector('.tab-section[data-tab="' + target + '"]');
            if (section) {
                section.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        });
    });

    document.querySelectorAll(".signature-pad").forEach(setupSignaturePad);
}

document.addEventListener("DOMContentLoaded", function () {
    setupPouchLiveControls();
    if (navigator.onLine) pmmdSyncPendingActions();
});

document.addEventListener("ordesk:live-page-updated", setupPouchLiveControls);
