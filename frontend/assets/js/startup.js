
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
            profile: "/startup/profile",
            investors: "/investors",
            fundingRequests: "/startup/funding-requests",
            matches: "/matches"
        },

        /**
         * Display a message.
         */
        showMessage(message, type = "success") {
            if (
                window.EthioVenture &&
                typeof window.EthioVenture.showToast === "function"
            ) {
                window.EthioVenture.showToast(message, type);
                return;
            }

            let messageBox = document.querySelector(
                "[data-startup-message]"
            );

            if (!messageBox) {
                messageBox = document.createElement("div");
                messageBox.setAttribute("data-startup-message", "");
                document.body.appendChild(messageBox);
            }

            messageBox.textContent = message;
            messageBox.className = `startup-message ${type}`;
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

            try {
                const response = await window.EVApi.get(
                    this.endpoints.profile
                );

                const profile =
                    response?.profile ||
                    response?.data?.profile ||
                    response?.data;

                if (!profile || typeof profile !== "object") return;

                this.displayProfile(profile);

                return profile;
            } catch (error) {
                console.error("Startup profile loading error:", error);
                document.querySelectorAll("[data-startup-field], [data-startup-name]").forEach((element) => {
                    element.textContent = "Unavailable";
                });
                this.showMessage(
                    "Unable to load startup profile.",
                    "error"
                );
            }
        },

        /**
         * Display startup profile information.
         */
        displayProfile(profile) {
            const fields = {
                name: profile.name || profile.startup_name,
                industry: profile.industry,
                description: profile.description,
                location: profile.location,
                website: profile.website,
                funding_stage: profile.funding_stage,
                funding_goal: profile.funding_goal,
                founded_year: profile.founded_year,
                team_size: profile.team_size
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
                    "Your Startup";
            });

            document.querySelectorAll(
                "[data-startup-logo]"
            ).forEach((element) => {
                if (profile.logo) {
                    element.src = profile.logo;
                    element.alt = "Startup logo";
                }
            });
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

            const formData = new FormData(form);
            const data = {};

            formData.forEach((value, key) => {
                data[key] = value;
            });

            const endpoint =
                form.dataset.endpoint || this.endpoints.profile;

            const submitButton = form.querySelector(
                'button[type="submit"]'
            );

            if (submitButton) {
                submitButton.disabled = true;
            }

            try {
                const response = await window.EVApi.put(
                    endpoint,
                    data
                );

                this.showMessage(
                    response?.message ||
                    "Startup profile updated successfully."
                );

                await this.loadProfile();
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to update profile.",
                    "error"
                );
            } finally {
                if (submitButton) {
                    submitButton.disabled = false;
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
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Funding requests error:", error);
                container.textContent =
                    "Unable to load funding requests.";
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
                    request.currency || "USD"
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
                form.dataset.endpoint || this.endpoints.fundingRequests;

            const button = form.querySelector(
                'button[type="submit"]'
            );

            if (button) button.disabled = true;

            try {
                const response = await window.EVApi.post(
                    endpoint,
                    data
                );

                this.showMessage(
                    response?.message ||
                    "Funding request submitted successfully."
                );

                form.reset();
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
                reason.textContent =
                    match.reason || match.explanation || "";

                card.append(name, score, reason);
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
        },

        /**
         * Initialize startup pages.
         */
        init() {
            this.initializeForms();
            this.initializeInvestorActions();

            if (document.querySelector("[data-startup-field]")) {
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
