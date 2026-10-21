
function updateUserFormVisibility(form) {
    const roleSelect = form.querySelector(".role-select");
    const departmentField = form.querySelector(".department-field");
    const departmentSelect = form.querySelector(".department-select");
    const branchField = form.querySelector(".branch-field");
    const branchSelect = branchField ? branchField.querySelector("select") : null;
    const scField = form.querySelector(".sc-field");
    const scSelect = scField ? scField.querySelector("select") : null;

    if (!roleSelect) return;

    const role = roleSelect.value;

    if (departmentField) departmentField.style.display = "";
    if (branchField) branchField.style.display = "none";
    if (scField) scField.style.display = "none";

    if (role === "RETAIL") {
        if (departmentSelect) departmentSelect.value = "RETAIL";
        if (branchField) branchField.style.display = "";
        if (scSelect) scSelect.value = "";
    } else if (role === "TC") {
        // V2.686: Team Coordinator is Audit only (the server checks it too).
        if (departmentSelect) departmentSelect.value = "AUDIT";
    } else if (role === "CEO") {
        if (departmentSelect) departmentSelect.value = "EXECUTIVE";
        if (departmentField) departmentField.style.display = "none";
        if (branchSelect) branchSelect.value = "";
        if (scSelect) scSelect.value = "";
    } else if (role === "STOCK_CONTROL") {
        if (departmentSelect) departmentSelect.value = "STOCK MANAGEMENT";
        if (departmentField) departmentField.style.display = "none";
        if (scField) scField.style.display = "";
        if (branchSelect) branchSelect.value = "";
    } else if (role === "STOCK_CONTROL_VIEWER") {
        if (departmentSelect) departmentSelect.value = "STOCK MANAGEMENT";
        if (departmentField) departmentField.style.display = "none";
        if (branchSelect) branchSelect.value = "";
        if (scSelect) scSelect.value = "";
    } else {
        if (branchSelect) branchSelect.value = "";
        if (scSelect) scSelect.value = "";
    }

    const preview = form.querySelector("[data-access-preview]");
    if (preview) {
        const dep = preview.querySelector("[data-preview-department]");
        const access = preview.querySelector("[data-preview-access]");
        const tag = preview.querySelector("[data-preview-tag]");
        if (role === "CEO") {
            dep.textContent = "Workspace: CEO / Executive";
            access.textContent = "Access: Home, Notifications, System Support, and Profile only for now";
            tag.textContent = "Approval modules will be added separately.";
        } else if (role === "STOCK_CONTROL_VIEWER") {
            dep.textContent = "Department: Stock Management";
            access.textContent = "Access: Jobs Reports only • Read only • CSV / Excel / Print allowed";
            tag.textContent = "SC Tag: None";
        } else if (role === "STOCK_CONTROL") {
            dep.textContent = "Department: Stock Management";
            access.textContent = "Access: Operational Stock Control + Jobs Reports";
            tag.textContent = "SC Tag: " + (scSelect && scSelect.value ? (scSelect.value === "__NEXT__" ? "Next new tag" : scSelect.value) : "Select a unique tag");
        } else if (role === "RETAIL") {
            dep.textContent = "Access: Branch workspace";
            access.textContent = branchSelect && branchSelect.value ? "Branch: " + branchSelect.value : "Select a branch";
            tag.textContent = "";
        } else if (role) {
            dep.textContent = "Department: " + (departmentSelect && departmentSelect.value ? departmentSelect.value : "Select department");
            access.textContent = "Access follows the selected department and role.";
            tag.textContent = "";
        } else {
            dep.textContent = "Choose a role to preview access.";
            access.textContent = "";
            tag.textContent = "";
        }
    }
}

document.querySelectorAll("[data-module-access-box]").forEach(function(box){
    const toggle = box.querySelector("[data-custom-access-toggle]");
    const grid = box.querySelector("[data-module-access-grid]");
    if (!toggle || !grid) return;
    function sync(){ grid.classList.toggle("is-disabled", !toggle.checked); }
    toggle.addEventListener("change", sync);
    sync();
});

document.querySelectorAll(".user-form").forEach(function(form) {
    updateUserFormVisibility(form);

    const roleSelect = form.querySelector(".role-select");
    if (roleSelect) {
        roleSelect.addEventListener("change", function() { updateUserFormVisibility(form); });
    }
    const scSelect = form.querySelector(".sc-field select");
    if (scSelect) scSelect.addEventListener("change", function() { updateUserFormVisibility(form); });
    const createNextSc = form.querySelector(".create-next-sc");
    if (createNextSc && scSelect) {
        createNextSc.addEventListener("click", function() {
            scSelect.value = "__NEXT__";
            updateUserFormVisibility(form);
            createNextSc.textContent = "Selected " + (createNextSc.getAttribute("data-next-sc") || "next SC tag");
        });
    }
    const branchSelect = form.querySelector(".branch-field select");
    if (branchSelect) branchSelect.addEventListener("change", function() { updateUserFormVisibility(form); });
    const departmentSelect = form.querySelector(".department-select");
    if (departmentSelect) departmentSelect.addEventListener("change", function() { updateUserFormVisibility(form); });
});

function openDetailsTarget(hash) {
    if (!hash) return;
    const target = document.querySelector(hash);
    if (target && target.tagName === "DETAILS") {
        target.open = true;
        target.scrollIntoView({ behavior: "smooth", block: "start" });
    }
}

document.querySelectorAll('a[href^="#"]').forEach(function(link) {
    link.addEventListener("click", function() {
        window.setTimeout(function() {
            openDetailsTarget(link.getAttribute("href"));
        }, 0);
    });
});

openDetailsTarget(window.location.hash);

document.querySelectorAll(".toggle-edit").forEach(function(btn) {
    btn.addEventListener("click", function() {
        const row = btn.closest("tr");
        const next = row.nextElementSibling;
        const editBox = next.querySelector(".edit-box");
        const passwordBox = next.querySelector(".password-box");

        if (passwordBox) passwordBox.classList.remove("open");
        if (editBox) editBox.classList.toggle("open");
    });
});

document.querySelectorAll(".toggle-password").forEach(function(btn) {
    btn.addEventListener("click", function() {
        const row = btn.closest("tr");
        const next = row.nextElementSibling;
        const editBox = next.querySelector(".edit-box");
        const passwordBox = next.querySelector(".password-box");

        if (editBox) editBox.classList.remove("open");
        if (passwordBox) passwordBox.classList.toggle("open");
    });
});
