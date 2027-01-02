(function () {
    "use strict";

    const container = document.querySelector("#verification-applications");
    const roleFilter = document.querySelector("#role-filter");
    const statusFilter = document.querySelector("#status-filter");

    function escapeHtml(value) {
        const element = document.createElement("div");
        element.textContent = value == null ? "" : String(value);
        return element.innerHTML;
    }

    async function loadApplications() {
        container.textContent = "Loading applications...";
        const params = new URLSearchParams();
        if (roleFilter.value) params.set("role", roleFilter.value);
        if (statusFilter.value) params.set("status", statusFilter.value);
        try {
            const response = await window.EVApi.get(
                "/admin/verification-applications?" + params.toString()
            );
            render(response.items || []);
        } catch (error) {
            container.textContent = error.message || "Unable to load applications.";
        }
    }

    function render(items) {
        if (!items.length) {
            container.textContent = "No applications match the selected filters.";
            return;
        }
        container.innerHTML = items.map((item) => {
            const data = item.application_data || {};
            const details = Object.entries(data)
                .filter(([key]) => key !== "password")
                .map(([key, value]) => `<dt>${escapeHtml(key)}</dt><dd>${escapeHtml(value)}</dd>`)
                .join("");
            const rejection = item.status === "REJECTED"
                ? `<p><strong>Rejection reason:</strong> ${escapeHtml(item.rejection_reason)}</p>`
                : "";
            const documents = (item.documents || []).map((document) =>
                `<li><a href="${escapeHtml(window.EVApi.baseURL + "/documents/" + document.id + "/download")}" target="_blank" rel="noopener">${escapeHtml(document.title)}</a> (${escapeHtml(document.document_category || "document")})</li>`
            ).join("");
            const actions = item.status === "PENDING"
                ? `<button data-review="${item.id}" data-status="APPROVED">Approve</button>
                   <button data-review="${item.id}" data-status="REJECTED">Reject</button>`
                : "";
            return `<article class="admin-card" style="padding:18px;margin:14px 0;">
                <h2>${escapeHtml(item.name)} — ${escapeHtml(item.role)}</h2>
                <p>${escapeHtml(item.email)} | ${escapeHtml(item.status)}</p>
                ${rejection}
                <dl>${details}</dl>
                <h3>Documents</h3><ul>${documents || "<li>No documents</li>"}</ul>
                ${actions}
            </article>`;
        }).join("");

        container.querySelectorAll("[data-review]").forEach((button) => {
            button.addEventListener("click", () => review(button));
        });
    }

    async function review(button) {
        const status = button.dataset.status;
        let rejectionReason = "";
        if (status === "REJECTED") {
            rejectionReason = window.prompt("Enter the rejection reason:");
            if (!rejectionReason?.trim()) return;
        }
        try {
            await window.EVApi.put(
                `/admin/verification-applications/${button.dataset.review}/review`,
                {
                    status,
                    rejection_reason: rejectionReason
                }
            );
            await loadApplications();
        } catch (error) {
            window.alert(error.message || "Unable to review application.");
        }
    }

    roleFilter.addEventListener("change", loadApplications);
    statusFilter.addEventListener("change", loadApplications);
    loadApplications();
})();
