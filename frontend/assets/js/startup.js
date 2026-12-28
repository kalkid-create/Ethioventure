
/* =========================================================
   ETHIO VENTURE - STARTUP
   File: frontend/assets/js/startup.js

   Handles startup-specific functionality:
   - Startup profile
   - Explore investors
   - Funding requests
   - Startup matches
   - Profile updates
   - Funding request status
   ========================================================= */

(function () {
    "use strict";

    const Startup = {

        endpoints: {
            profile: "/startups/profile",
            createProfile: "/startups/create",
            updateProfile: "/startups/update",
            uploadLogo: "/startups/logo",
            investors: "/investors",
            fundingRequests: "/startups/funding-requests",
            submitFundingRequest: "/startups/funding-requests",
            matches: "/matches"
        },

        currentProfile: null,
        isPublicProfileView: false,

        /**
         * Display a message.
         */
        showMessage(message, type = "success") {
            let messageBox = document.querySelector(
                "[data-startup-message]"
            );

            if (messageBox) {
                messageBox.textContent = message;
                messageBox.className = `alert alert-${type === "error" ? "danger" : type}`;
                messageBox.hidden = false;
                return;
            }

            if (
                window.EthioVenture &&
                typeof window.EthioVenture.showToast === "function"
            ) {
                window.EthioVenture.showToast(message, type);
                return;
            }

            if (!messageBox) {
                messageBox = document.createElement("div");
                messageBox.setAttribute("data-startup-message", "");
                document.body.appendChild(messageBox);
            }

            messageBox.textContent = message;
            messageBox.className = `alert alert-${type === "error" ? "danger" : type}`;
            messageBox.hidden = false;
        },

        /**
         * Format currency values.
         */
        formatCurrency(amount, currency = "USD") {
            const value = Number(amount);

            if (!Number.isFinite(value)) return "N/A";

            try {
                return new Intl.NumberFormat("en-US", {
                    style: "currency",
                    currency: currency,
                    maximumFractionDigits: 2
                }).format(value);
            } catch (error) {
                return `${currency} ${value.toLocaleString()}`;
            }
        },

        /**
         * Format dates.
         */
        formatDate(dateValue) {
            if (!dateValue) return "Not specified";

            const date = new Date(dateValue);

            if (Number.isNaN(date.getTime())) {
                return "Not specified";
            }

            return date.toLocaleDateString(undefined, {
                year: "numeric",
                month: "short",
                day: "numeric"
            });
        },

        /**
         * Load startup profile.
         */
        async loadProfile() {
            if (!window.EVApi) return;

            const isEditPage = Boolean(
                document.querySelector('[data-startup-form="profile"]')
            );
            const startupId = isEditPage
                ? null
                : new URLSearchParams(window.location.search).get("id");
            this.isPublicProfileView = Boolean(startupId);
            this.configureProfileView();

            try {
                const response = await window.EVApi.get(
                    startupId
                        ? `/startups/${encodeURIComponent(startupId)}`
                        : this.endpoints.profile
                );

                const profile =
                    response?.profile ||
                    response?.item ||
                    response?.data?.profile ||
                    response?.data?.item ||
                    response?.data;

                if (!profile || typeof profile !== "object") {
                    throw new Error("The startup profile service returned an invalid response.");
                }

                this.currentProfile = profile;
                this.displayProfile(profile);
                this.populateProfileForm(profile);

                return profile;
            } catch (error) {
                if (error.status === 404) {
                    this.currentProfile = null;
                    this.displayEmptyProfile();
                    this.populateProfileForm({});
                    this.showMessage(
                        startupId
                            ? "Startup profile not found."
                            : "No startup profile exists yet. Complete the form to create one.",
                        startupId ? "error" : "info"
                    );
                    return null;
                }

                console.error("Startup profile loading error:", error);
                this.displayEmptyProfile("Unavailable");
                this.showMessage(
                    error.message || "Unable to load startup profile.",
                    "error"
                );
                return null;
            }
        },

        /**
         * Display startup profile information.
         */
        displayProfile(profile) {
            const industryLabels = {
                agriculture: "Agriculture",
                "climate-energy": "Climate and energy",
                education: "Education",
                finance: "Financial services",
                healthcare: "Healthcare",
                technology: "Technology",
                other: "Other"
            };
            const stageLabels = {
                idea: "Idea / validation",
                "pre-seed": "Pre-seed",
                seed: "Seed",
                "series-a": "Series A",
                growth: "Growth"
            };
            const fields = {
                name: profile.name || profile.startup_name,
                industry: industryLabels[profile.industry] || profile.industry,
                description: profile.description,
                location: profile.location,
                website: profile.website,
                funding_stage: stageLabels[profile.funding_stage] || profile.funding_stage,
                funding_goal: Number(profile.funding_goal) > 0
                    ? this.formatCurrency(profile.funding_goal, "ETB")
                    : "Not provided",
                founded_year: profile.founded_year,
                team_size: profile.team_size,
                contact_email: profile.contact_email,
                contact_phone: profile.contact_phone
            };

            Object.entries(fields).forEach(([key, value]) => {
                document.querySelectorAll(
                    `[data-startup-field="${key}"]`
                ).forEach((element) => {
                    element.textContent = value ?? "Not provided";
                });
            });

            document.querySelectorAll(
                "[data-startup-name]"
            ).forEach((element) => {
                element.textContent =
                    profile.name ||
                    profile.startup_name ||
                    "Your startup";
            });

            document.querySelectorAll(
                "[data-startup-logo]"
            ).forEach((element) => {
                if (profile.logo_path) {
                    const uploadRoot = window.EVApi.baseURL.replace(
                        /\/api\/?$/,
                        "/public/uploads/startup-logos/"
                    );
                    element.src = uploadRoot +
                        encodeURIComponent(profile.logo_path);
                    element.alt = "Startup logo";
                    element.hidden = false;
                } else {
                    element.removeAttribute("src");
                    element.hidden = true;
                }
            });

            document.querySelectorAll(
                "[data-startup-stat='profile_completion']"
            ).forEach((element) => {
                element.textContent = `${Number(profile.profile_completion) || 0}%`;
            });
            document.querySelectorAll(
                "[data-startup-stat='funding_goal']"
            ).forEach((element) => {
                element.textContent = Number(profile.funding_goal) > 0
                    ? this.formatCurrency(profile.funding_goal, "ETB")
                    : "Not set";
            });
        },

        displayEmptyProfile(value = "Not provided") {
            document.querySelectorAll(
                "[data-startup-field]"
            ).forEach((element) => {
                element.textContent = value;
            });
            document.querySelectorAll("[data-startup-name]").forEach((element) => {
                element.textContent = value === "Unavailable"
                    ? value
                    : "Your startup";
            });
            document.querySelectorAll("[data-startup-logo]").forEach((element) => {
                element.removeAttribute("src");
                element.hidden = true;
            });
            document.querySelectorAll(
                "[data-startup-stat='profile_completion']"
            ).forEach((element) => {
                element.textContent = "0%";
            });
            document.querySelectorAll(
                "[data-startup-stat='funding_goal']"
            ).forEach((element) => {
                element.textContent = "Not set";
            });
        },

        configureProfileView() {
            document.querySelectorAll("[data-startup-owner-only]").forEach((element) => {
                element.hidden = this.isPublicProfileView;
            });
            document.querySelectorAll("[data-startup-private-contact]").forEach((element) => {
                element.hidden = this.isPublicProfileView;
            });
        },

        populateProfileForm(profile) {
            const form = document.querySelector(
                '[data-startup-form="profile"]'
            );
            if (!form) return;

            const values = {
                name: profile.name || "",
                industry: profile.industry || "",
                location: profile.location || "",
                website: profile.website || "",
                founded_year: profile.founded_year || "",
                team_size: profile.team_size || "",
                description: profile.description || "",
                funding_stage: profile.funding_stage || "",
                funding_goal: Number(profile.funding_goal) > 0
                    ? profile.funding_goal
                    : "",
                contact_email: profile.contact_email || "",
                contact_phone: profile.contact_phone || ""
            };

            Object.entries(values).forEach(([name, value]) => {
                const field = form.elements.namedItem(name);
                if (field && field.type !== "file") {
                    field.value = value;
                }
            });

            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton) {
                submitButton.textContent = this.currentProfile
                    ? "Save changes"
                    : "Create profile";
            }

            this.updateLogoPreview(profile.logo_path);
        },

        updateLogoPreview(filename) {
            const preview = document.querySelector(
                "[data-startup-logo-preview]"
            );
            if (!preview) return;

            if (!filename) {
                preview.removeAttribute("src");
                preview.hidden = true;
                return;
            }

            const uploadRoot = window.EVApi.baseURL.replace(
                /\/api\/?$/,
                "/public/uploads/startup-logos/"
            );
            preview.src = uploadRoot + encodeURIComponent(filename);
            preview.hidden = false;
        },

        /**
         * Update startup profile.
         *
         * HTML:
         * <form data-startup-form="profile">
         */
        async updateProfile(form) {
            if (!window.EVApi) {
                this.showMessage("API helper is not available.", "error");
                return;
            }

            if (!form.reportValidity()) return;

            const data = {};

            new FormData(form).forEach((value, key) => {
                if (!(value instanceof File)) {
                    data[key] = value;
                }
            });

            const submitButton = form.querySelector(
                'button[type="submit"]'
            );
            const originalButtonText = submitButton?.textContent || "";

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = "Saving…";
            }

            let profileSaved = false;
            try {
                const response = this.currentProfile
                    ? await window.EVApi.put(this.endpoints.updateProfile, data)
                    : await window.EVApi.post(this.endpoints.createProfile, data);
                this.currentProfile = response?.profile || null;
                profileSaved = true;

                const logoInput = form.elements.namedItem("logo");
                if (logoInput?.files?.[0]) {
                    const logoData = new FormData();
                    logoData.append("logo", logoInput.files[0]);
                    const logoResponse = await window.EVApi.upload(
                        this.endpoints.uploadLogo,
                        logoData
                    );
                    this.currentProfile = logoResponse?.profile || this.currentProfile;
                    logoInput.value = "";
                }

                if (!this.currentProfile) {
                    throw new Error("The startup profile was saved but the response was incomplete.");
                }

                this.displayProfile(this.currentProfile);
                this.populateProfileForm(this.currentProfile);

                this.showMessage(
                    response?.message ||
                    "Startup profile saved successfully.",
                    "success"
                );
            } catch (error) {
                this.showMessage(
                    profileSaved
                        ? `Profile saved, but a follow-up operation failed: ${error.message}`
                        : error.message || "Unable to save profile.",
                    "error"
                );
            } finally {
                if (submitButton) {
                    submitButton.disabled = false;
                    submitButton.textContent = this.currentProfile
                        ? "Save changes"
                        : originalButtonText;
                }
            }
        },

        /**
         * Load available investors.
         *
         * HTML:
         * <div data-investor-list></div>
         */
        async loadInvestors() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-investor-list]"
            );

            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.investors
                );

                const investors =
                    response?.items ||
                    response?.data?.items ||
                    response?.investors ||
                    response?.data?.investors ||
                    response?.data ||
                    [];

                if (!Array.isArray(investors)) {
                    throw new Error("The investor service returned an invalid response.");
                }

                this.displayInvestors(investors, container);
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Investor loading error:", error);
                container.textContent = "Unable to load investors.";
                container.setAttribute("aria-busy", "false");
                this.showMessage(
                    error.message || "Unable to load investors.",
                    "error"
                );
            }
        },

        /**
         * Display investor cards.
         */
        displayInvestors(investors, container) {
            container.replaceChildren();

            if (investors.length === 0) {
                container.textContent = "No investors available.";
                return;
            }

            investors.forEach((investor) => {
                const card = document.createElement("article");
                card.className = "investor-card";

                const name = document.createElement("h3");
                name.textContent =
                    investor.name || investor.full_name || "Investor";

                const organization = document.createElement("p");
                organization.textContent =
                    investor.organization || investor.company || "";

                const interests = document.createElement("p");
                interests.textContent =
                    investor.industry || investor.investment_interests || "";

                const location = document.createElement("p");
                location.textContent = investor.location || "";

                const button = document.createElement("button");
                button.type = "button";
                button.textContent = "View Profile";
                button.dataset.viewInvestor = investor.id ?? "";

                card.append(name, organization, interests, location, button);
                container.appendChild(card);
            });
        },

        /**
         * Load startup funding requests.
         */
        async loadFundingRequests() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-funding-requests]"
            );

            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.fundingRequests
                );

                const requests =
                    response?.items ||
                    response?.data?.items ||
                    response?.requests ||
                    response?.data?.requests ||
                    response?.data ||
                    [];

                if (!Array.isArray(requests)) {
                    throw new Error("The funding request service returned an invalid response.");
                }

                this.displayFundingRequests(requests, container);
                const totalAmount = requests.reduce(
                    (sum, request) => sum + (Number(request.amount) || 0),
                    0
                );
                document.querySelectorAll(
                    "[data-startup-stat='funding_request_count']"
                ).forEach((element) => {
                    element.textContent = String(requests.length);
                });
                document.querySelectorAll(
                    "[data-startup-stat='funding_request_total']"
                ).forEach((element) => {
                    element.textContent = this.formatCurrency(totalAmount, "ETB");
                });
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                if (error.status === 404) {
                    container.textContent =
                        "Create your startup profile to view its funding requests.";
                    document.querySelectorAll(
                        "[data-startup-stat='funding_request_count']"
                    ).forEach((element) => {
                        element.textContent = "0";
                    });
                } else {
                    console.error("Funding requests error:", error);
                    container.textContent =
                        error.message || "Unable to load funding requests.";
                    this.showMessage(
                        error.message || "Unable to load funding requests.",
                        "error"
                    );
                }
                container.setAttribute("aria-busy", "false");
            }
        },

        /**
         * Display funding request records.
         */
        displayFundingRequests(requests, container) {
            container.replaceChildren();

            if (requests.length === 0) {
                container.textContent = "No funding requests found.";
                return;
            }

            requests.forEach((request) => {
                const item = document.createElement("article");
                item.className = "funding-request-card";

                const title = document.createElement("h3");
                title.textContent =
                    request.title ||
                    request.purpose ||
                    "Funding Request";

                const amount = document.createElement("p");
                amount.textContent = this.formatCurrency(
                    request.amount || request.funding_amount,
                    request.currency || "ETB"
                );

                const status = document.createElement("span");
                status.textContent = request.status || "Pending";
                status.className = `status-badge ${
                    String(request.status || "pending").toLowerCase()
                }`;

                const date = document.createElement("small");
                date.textContent =
                    "Submitted: " + this.formatDate(request.created_at);

                item.append(title, amount, status, date);
                if (["draft", "open"].includes(
                    String(request.status || "").toLowerCase()
                )) {
                    const editButton = document.createElement("button");
                    editButton.type = "button";
                    editButton.className = "btn btn-outline btn-sm";
                    editButton.textContent = "Edit";
                    editButton.dataset.editFundingRequest =
                        String(request.id || "");
                    editButton.addEventListener("click", () => {
                        const form = document.querySelector(
                            '[data-startup-form="funding"]'
                        );
                        if (!form) return;
                        form.dataset.editingId = String(request.id || "");
                        form.elements.namedItem("title").value =
                            request.title || "";
                        form.elements.namedItem("amount").value =
                            request.amount || "";
                        form.elements.namedItem("purpose").value =
                            request.description || "";
                        form.querySelector('button[type="submit"]').textContent =
                            "Save funding request";
                    });
                    item.appendChild(editButton);
                }
                container.appendChild(item);
            });
        },

        /**
         * Submit a new funding request.
         *
         * HTML:
         * <form data-startup-form="funding">
         */
        async submitFundingRequest(form) {
            if (!window.EVApi) {
                this.showMessage("API helper is not available.", "error");
                return;
            }

            if (!form.reportValidity()) return;

            const formData = new FormData(form);
            const data = {};

            formData.forEach((value, key) => {
                data[key] = value;
            });

            const endpoint =
                form.dataset.endpoint || this.endpoints.submitFundingRequest;

            const button = form.querySelector(
                'button[type="submit"]'
            );

            if (button) button.disabled = true;

            try {
                const editingId = form.dataset.editingId;
                const response = editingId
                    ? await window.EVApi.put(
                        `${endpoint}/${encodeURIComponent(editingId)}`,
                        data
                    )
                    : await window.EVApi.post(endpoint, data);

                this.showMessage(
                    response?.message ||
                    "Funding request submitted successfully."
                );

                form.reset();
                delete form.dataset.editingId;
                const submitButton = form.querySelector('button[type="submit"]');
                if (submitButton) submitButton.textContent =
                    "Submit funding request";
                await this.loadFundingRequests();
            } catch (error) {
                this.showMessage(
                    error.message || "Funding request failed.",
                    "error"
                );
            } finally {
                if (button) button.disabled = false;
            }
        },

        /**
         * Load AI startup matches.
         */
        async loadMatches() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-startup-matches]"
            );

            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.matches
                );

                const matches =
                    response?.items ||
                    response?.data?.items ||
                    response?.matches ||
                    response?.data?.matches ||
                    response?.data ||
                    [];

                if (!Array.isArray(matches)) {
                    throw new Error("The matching service returned an invalid response.");
                }

                this.displayMatches(matches, container);
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Startup matches error:", error);
                container.textContent = "Unable to load matches.";
                container.setAttribute("aria-busy", "false");
                this.showMessage(
                    error.message || "Unable to load matches.",
                    "error"
                );
            }
        },

        /**
         * Display matched investors.
         */
        displayMatches(matches, container) {
            container.replaceChildren();

            if (matches.length === 0) {
                container.textContent = "No matches found yet.";
                return;
            }

            matches.forEach((match) => {
                const card = document.createElement("article");
                card.className = "match-card";

                const name = document.createElement("h3");
                name.textContent =
                    match.investor_name ||
                    match.name ||
                    "Investor";

                const score = document.createElement("p");
                const percentage = Number(
                    match.match_score ?? match.score
                );

                score.textContent = Number.isFinite(percentage)
                    ? `Match score: ${percentage}%`
                    : "Match score unavailable";

                const reason = document.createElement("p");
                reason.textContent = match.reasons &&
                    typeof match.reasons === "object"
                    ? Object.entries(match.reasons)
                        .map(([criterion, explanation]) =>
                            `${criterion}: ${explanation}`
                        )
                        .join(" ")
                    : match.reason || match.explanation || "";

                const compatibility = match.compatibility || {};
                const breakdown = document.createElement("p");
                breakdown.textContent = Object.entries(compatibility)
                    .map(([criterion, value]) => `${criterion}: ${Number(value)}%`)
                    .join(" · ");
                card.append(name, score);
                if (reason.textContent) card.appendChild(reason);
                if (breakdown.textContent) card.appendChild(breakdown);
                if (match.investor_id) {
                    const link = document.createElement("a");
                    link.className = "btn btn-outline btn-sm";
                    link.href = window.EthioVenture.resolveFrontendPath(
                        `pages/investor/profile.html?id=${encodeURIComponent(match.investor_id)}`
                    );
                    link.textContent = "View investor";
                    card.appendChild(link);
                }
                container.appendChild(card);
            });
        },

        /**
         * Handle investor profile button.
         */
        initializeInvestorActions() {
            document.addEventListener("click", (event) => {
                const button = event.target.closest(
                    "[data-view-investor]"
                );

                if (!button) return;

                const investorId = button.dataset.viewInvestor;

                if (!investorId) return;

                window.location.href =
                    window.EthioVenture.resolveFrontendPath(
                        `pages/investor/profile.html?id=${encodeURIComponent(investorId)}`
                    );
            });
        },

        /**
         * Connect startup forms and page actions.
         */
        initializeForms() {
            document.addEventListener("submit", (event) => {
                const form = event.target;

                if (!(form instanceof HTMLFormElement)) return;

                const formType = form.dataset.startupForm;

                if (!formType) return;

                event.preventDefault();

                if (formType === "profile") {
                    this.updateProfile(form);
                }

                if (formType === "funding") {
                    this.submitFundingRequest(form);
                }
            });

            document.addEventListener("change", (event) => {
                const input = event.target;
                if (!(input instanceof HTMLInputElement) || input.name !== "logo") {
                    return;
                }

                if (!input.files?.[0]) {
                    this.updateLogoPreview(this.currentProfile?.logo_path);
                    return;
                }

                const preview = document.querySelector(
                    "[data-startup-logo-preview]"
                );
                if (preview) {
                    if (preview.dataset.objectUrl) {
                        URL.revokeObjectURL(preview.dataset.objectUrl);
                    }
                    const objectUrl = URL.createObjectURL(input.files[0]);
                    preview.dataset.objectUrl = objectUrl;
                    preview.src = objectUrl;
                    preview.hidden = false;
                }
            });
        },

        /**
         * Initialize startup pages.
         */
        init() {
            this.initializeForms();
            this.initializeInvestorActions();

            const foundedYearInput = document.querySelector(
                '[data-startup-form="profile"] [name="founded_year"]'
            );
            if (foundedYearInput) {
                foundedYearInput.max = String(new Date().getFullYear());
            }

            if (document.querySelector(
                "[data-startup-field], [data-startup-name], [data-startup-stat], [data-startup-form='profile']"
            )) {
                this.loadProfile();
            }

            if (document.querySelector("[data-investor-list]")) {
                this.loadInvestors();
            }

            if (document.querySelector("[data-funding-requests]")) {
                this.loadFundingRequests();
            }

            if (document.querySelector("[data-startup-matches]")) {
                this.loadMatches();
            }

            document.querySelectorAll(
                "[data-startup-logo-preview]"
            ).forEach((preview) => {
                preview.addEventListener("load", () => {
                    if (preview.dataset.objectUrl) {
                        URL.revokeObjectURL(preview.dataset.objectUrl);
                        delete preview.dataset.objectUrl;
                    }
                }, { once: true });
            });

            console.log("Ethio Venture startup module initialized.");
        }
    };

    window.EVStartup = Startup;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            Startup.init();
        });
    } else {
        Startup.init();
    }

})();
