(function () {
    "use strict";

    const page = document.querySelector("[data-verification-role]");
    if (!page || !window.EVApi) return;

    const role = page.dataset.verificationRole;
    const form = document.querySelector("[data-verification-form]");
    const statusBadge = document.querySelector("[data-verification-status]");
    const message = document.querySelector("[data-verification-message]");
    let applicationId = null;

    function showMessage(text, type = "success") {
        message.textContent = text;
        message.className = `verification-message ${type}`;
    }

    function formData() {
        const data = {};
        new FormData(form).forEach((value, key) => {
            if (!(value instanceof File)) {
                data[key] = value;
            }
        });
        return data;
    }

    function populate(data) {
        Object.entries(data || {}).forEach(([key, value]) => {
            const field = form.elements.namedItem(key);
            if (field) field.value = value == null ? "" : value;
        });
    }

    async function load() {
        try {
            const response = await window.EVApi.get("/verification");
            const item = response.item || {};
            applicationId = item.id || null;
            statusBadge.textContent = item.status || "INCOMPLETE";
            populate(item.application_data || {});
            if (item.status === "APPROVED") {
                showMessage("Your verification application is approved.");
            } else if (item.status === "PENDING") {
                showMessage("Your application is waiting for administrator review.");
            } else if (item.status === "REJECTED") {
                showMessage(
                    item.rejection_reason ||
                        "Your application was rejected. Correct your details and resubmit.",
                    "error"
                );
            }
        } catch (error) {
            showMessage(error.message || "Unable to load verification progress.", "error");
        }
    }

    async function saveDraft(event) {
        event?.preventDefault();
        try {
            const response = await window.EVApi.put("/verification", formData());
            applicationId = response.application_id;
            statusBadge.textContent = response.status || "INCOMPLETE";
            showMessage(response.message || "Progress saved.");
            return true;
        } catch (error) {
            showMessage(error.message || "Unable to save progress.", "error");
            return false;
        }
    }

    async function uploadDocument(category, file) {
        if (!applicationId) {
            const saved = await saveDraft();
            if (!saved) return false;
        }
        const upload = new FormData();
        upload.append("document", file);
        upload.append("title", file.name);
        upload.append("category", category);
        upload.append("application_id", String(applicationId));
        await window.EVApi.upload("/documents", upload);
        return true;
    }

    async function submitApplication(event) {
        event.preventDefault();
        const pitchDeck = form.elements.namedItem("pitch_deck");
        const supporting = form.elements.namedItem("supporting_documents");
        const requiredDocument = role === "startup"
            ? pitchDeck
            : supporting;

        if (!requiredDocument || requiredDocument.files.length < 1) {
            showMessage(
                role === "startup"
                    ? "Choose a pitch deck before submitting."
                    : "Choose at least one supporting document before submitting.",
                "error"
            );
            return;
        }

        try {
            await saveDraft();
            if (pitchDeck?.files?.length) {
                await uploadDocument("pitch_deck", pitchDeck.files[0]);
            }
            if (supporting?.files?.length) {
                for (const file of supporting.files) {
                    await uploadDocument("supporting", file);
                }
            }
            const response = await window.EVApi.post("/verification/submit", formData());
            statusBadge.textContent = response.status;
            showMessage(response.message);
        } catch (error) {
            showMessage(error.message || "Unable to submit verification.", "error");
        }
    }

    form.addEventListener("submit", submitApplication);

    document.querySelector("[data-save-draft]").addEventListener("click", saveDraft);
    load();
})();
