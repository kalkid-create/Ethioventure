
/* =========================================================
   ETHIO VENTURE - INVESTOR
   File: frontend/assets/js/investor.js

   Handles:
   - Investor profile
   - Explore startups
   - Investment opportunities
   - Investment tracking
   - Startup matches
   ========================================================= */

(function () {
    "use strict";

    const Investor = {

        endpoints: {
            profile: "/investor/profile",
            startups: "/startups",
            investments: "/investor/investments",
            matches: "/matches",
            interests: "/investor/interests"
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

            let box = document.querySelector(
                "[data-investor-message]"
            );

            if (!box) {
                box = document.createElement("div");
                box.setAttribute("data-investor-message", "");
                document.body.appendChild(box);
            }

            box.textContent = message;
            box.className = `investor-message ${type}`;
        },

        /**
         * Format currency.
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
        formatDate(value) {
            if (!value) return "Not specified";

            const date = new Date(value);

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
         * Load investor profile.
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
                console.error("Investor profile error:", error);
                document.querySelectorAll("[data-investor-field], [data-investor-name]").forEach((element) => {
                    element.textContent = "Unavailable";
                });

                this.showMessage(
                    "Unable to load investor profile.",
                    "error"
                );
            }
        },

        /**
         * Display investor information.
         */
        displayProfile(profile) {
            const fields = {
                name: profile.name || profile.full_name,
                organization: profile.organization,
                industry: profile.industry,
                location: profile.location,
                investment_range: profile.investment_range,
                investment_stage: profile.investment_stage,
                investment_interests: profile.investment_interests,
                bio: profile.bio,
                website: profile.website
            };

            Object.entries(fields).forEach(([key, value]) => {
                document.querySelectorAll(
                    `[data-investor-field="${key}"]`
                ).forEach((element) => {
                    element.textContent = value ?? "Not provided";
                });
            });

            document.querySelectorAll(
                "[data-investor-name]"
            ).forEach((element) => {
                element.textContent =
                    profile.name ||
                    profile.full_name ||
                    "Your Name";
            });

            document.querySelectorAll(
                "[data-investor-avatar]"
            ).forEach((element) => {
                if (profile.avatar) {
                    element.src = profile.avatar;
                    element.alt = "Investor profile";
                }
            });
        },

        /**
         * Update investor profile.
         *
         * HTML:
         * <form data-investor-form="profile">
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

            const button = form.querySelector(
                'button[type="submit"]'
            );

            if (button) button.disabled = true;

            try {
                const response = await window.EVApi.put(
                    endpoint,
                    data
                );

                this.showMessage(
                    response?.message ||
                    "Investor profile updated successfully."
                );

                await this.loadProfile();
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to update profile.",
                    "error"
                );
            } finally {
                if (button) button.disabled = false;
            }
        },

        /**
         * Load available startups.
         *
         * HTML:
         * <div data-investor-startups></div>
         */
        async loadStartups() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-investor-startups]"
            );

            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.startups
                );

                const startups =
                    response?.items ||
                    response?.data?.items ||
                    response?.startups ||
                    response?.data?.startups ||
                    response?.data ||
                    [];

                if (!Array.isArray(startups)) {
                    throw new Error("The startup service returned an invalid response.");
                }

                this.displayStartups(startups, container);
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Startup loading error:", error);

                container.textContent = "Unable to load startups.";
                container.setAttribute("aria-busy", "false");
            }
        },

        /**
         * Display startup cards.
         */
        displayStartups(startups, container) {
            container.replaceChildren();

            if (startups.length === 0) {
                container.textContent = "No startups available.";
                return;
            }

            startups.forEach((startup) => {
                const card = document.createElement("article");
                card.className = "startup-card";

                const name = document.createElement("h3");
                name.textContent =
                    startup.name ||
                    startup.startup_name ||
                    "Startup";

                const industry = document.createElement("p");
                industry.textContent =
                    startup.industry || "Industry not specified";

                const location = document.createElement("p");
                location.textContent =
                    startup.location || "Location not specified";

                const description = document.createElement("p");
                description.textContent =
                    startup.description || "";

                const funding = document.createElement("p");
                funding.textContent =
                    "Funding goal: " +
                    this.formatCurrency(
                        startup.funding_goal,
                        startup.currency || "USD"
                    );

                const button = document.createElement("button");
                button.type = "button";
                button.textContent = "View Startup";
                button.dataset.viewStartup = startup.id ?? "";

                card.append(
                    name,
                    industry,
                    location,
                    description,
                    funding,
                    button
                );

                container.appendChild(card);
            });
        },

        /**
         * Load investor's investments.
         *
         * HTML:
         * <div data-investor-investments></div>
         */
        async loadInvestments() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-investor-investments]"
            );

            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.investments
                );

                const investments =
                    response?.items ||
                    response?.data?.items ||
                    response?.investments ||
                    response?.data?.investments ||
                    response?.data ||
                    [];

                if (!Array.isArray(investments)) {
                    throw new Error("The investment service returned an invalid response.");
                }

                this.displayInvestments(investments, container);
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Investment loading error:", error);

                container.textContent =
                    "Unable to load investment records.";
                container.setAttribute("aria-busy", "false");
            }
        },

        /**
         * Display investment records.
         */
        displayInvestments(investments, container) {
            container.replaceChildren();

            if (investments.length === 0) {
                container.textContent = "No investments recorded yet.";
                return;
            }

            investments.forEach((investment) => {
                const card = document.createElement("article");
                card.className = "investment-card";

                const startup = document.createElement("h3");
                startup.textContent =
                    investment.startup_name || "Startup";

                const amount = document.createElement("p");
                amount.textContent = this.formatCurrency(
                    investment.amount,
                    investment.currency || "USD"
                );

                const status = document.createElement("span");
                status.textContent =
                    investment.status || "Pending";

                status.className = `status-badge ${
                    String(investment.status || "pending").toLowerCase()
                }`;

                const date = document.createElement("small");
                date.textContent =
                    "Date: " + this.formatDate(investment.created_at);

                card.append(startup, amount, status, date);
                container.appendChild(card);
            });
        },

        /**
         * Load AI startup matches.
         *
         * HTML:
         * <div data-investor-matches></div>
         */
        async loadMatches() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-investor-matches]"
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
                console.error("Investor matches error:", error);

                container.textContent = "Unable to load matches.";
                container.setAttribute("aria-busy", "false");
            }
        },

        /**
         * Display matched startups.
         */
        displayMatches(matches, container) {
            container.replaceChildren();

            if (matches.length === 0) {
                container.textContent = "No startup matches found yet.";
                return;
            }

            matches.forEach((match) => {
                const card = document.createElement("article");
                card.className = "match-card";

                const name = document.createElement("h3");
                name.textContent =
                    match.startup_name ||
                    match.name ||
                    "Startup";

                const scoreValue = Number(
                    match.match_score ?? match.score
                );

                const score = document.createElement("p");
                score.textContent = Number.isFinite(scoreValue)
                    ? `Match score: ${scoreValue}%`
                    : "Match score unavailable";

                const reason = document.createElement("p");
                reason.textContent =
                    match.reason || match.explanation || "";

                card.append(name, score, reason);
                container.appendChild(card);
            });
        },

        /**
         * Send an investment interest.
         *
         * HTML:
         * <button data-investment-interest="STARTUP_ID">
         *   Express Interest
         * </button>
         */
        async expressInterest(startupId) {
            if (!window.EVApi) {
                this.showMessage("API helper is not available.", "error");
                return;
            }

            if (!startupId) {
                this.showMessage("Startup ID is missing.", "error");
                return;
            }

            try {
                const response = await window.EVApi.post(
                    this.endpoints.interests,
                    {
                        startup_id: startupId
                    }
                );

                this.showMessage(
                    response?.message ||
                    "Your interest has been sent successfully."
                );
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to send interest.",
                    "error"
                );
            }
        },

        /**
         * Open startup details.
         */
        initializeStartupActions() {
            document.addEventListener("click", (event) => {
                const viewButton = event.target.closest(
                    "[data-view-startup]"
                );

                if (viewButton) {
                    const startupId = viewButton.dataset.viewStartup;

                    if (startupId) {
                        window.location.href =
                            window.EthioVenture.resolveFrontendPath(
                                `pages/startup/profile.html?id=${encodeURIComponent(startupId)}`
                            );
                    }

                    return;
                }

                const interestButton = event.target.closest(
                    "[data-investment-interest]"
                );

                if (interestButton) {
                    event.preventDefault();

                    const startupId =
                        interestButton.dataset.investmentInterest;

                    this.expressInterest(startupId);
                }
            });
        },

        /**
         * Initialize investor forms.
         */
        initializeForms() {
            document.addEventListener("submit", (event) => {
                const form = event.target;

                if (!(form instanceof HTMLFormElement)) return;

                if (form.dataset.investorForm !== "profile") return;

                event.preventDefault();
                this.updateProfile(form);
            });
        },

        /**
         * Initialize investor pages.
         */
        init() {
            this.initializeForms();
            this.initializeStartupActions();

            if (document.querySelector("[data-investor-field]")) {
                this.loadProfile();
            }

            if (document.querySelector("[data-investor-startups]")) {
                this.loadStartups();
            }

            if (document.querySelector("[data-investor-investments]")) {
                this.loadInvestments();
            }

            if (document.querySelector("[data-investor-matches]")) {
                this.loadMatches();
            }

            console.log("Ethio Venture investor module initialized.");
        }
    };

    window.EVInvestor = Investor;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            Investor.init();
        });
    } else {
        Investor.init();
    }

})();
