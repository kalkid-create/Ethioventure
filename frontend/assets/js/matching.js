
/* =========================================================
   ETHIO VENTURE - AI MATCHING
   File: frontend/assets/js/matching.js

   Handles:
   - AI matching
   - Match scores
   - Match filtering
   - Match recommendations
   - Match details
   ========================================================= */

(function () {
    "use strict";

    const Matching = {

        endpoints: {
            matches: "/matches",
            refresh: "/matching/refresh",
            details: "/matches"
        },

        filters: {
            industry: "",
            fundingStage: "",
            location: "",
            minScore: 0
        },

        matches: [],

        /**
         * Display a notification.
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
                "[data-matching-message]"
            );

            if (!box) {
                box = document.createElement("div");
                box.setAttribute("data-matching-message", "");
                document.body.appendChild(box);
            }

            box.textContent = message;
            box.className = `matching-message ${type}`;
        },

        /**
         * Format currency.
         */
        formatCurrency(amount, currency = "USD") {
            const value = Number(amount);

            if (!Number.isFinite(value)) return "Not specified";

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
         * Get a match score.
         */
        getScore(match) {
            const value = match.match_score ?? match.score;
            if (value === undefined || value === null || value === "") {
                return null;
            }

            const score = Number(value);

            return Number.isFinite(score)
                ? Math.min(100, Math.max(0, score))
                : null;
        },

        /**
         * Get a readable match category.
         */
        getScoreLabel(score) {
            if (score >= 85) return "Excellent Match";
            if (score >= 70) return "Strong Match";
            if (score >= 50) return "Good Match";

            return "Potential Match";
        },

        /**
         * Load AI matching results.
         */
        async loadMatches() {
            if (!window.EVApi) {
                this.showMessage(
                    "API helper is not available.",
                    "error"
                );
                return;
            }

            const container = document.querySelector(
                "[data-matching-list]"
            );

            if (!container) return;

            container.innerHTML = "<p>Loading recommended matches...</p>";

            try {
                const endpoint =
                    container.dataset.endpoint || this.endpoints.matches;

                const response = await window.EVApi.get(endpoint);

                const results =
                    response?.items ||
                    response?.data?.items ||
                    response?.matches ||
                    response?.data?.matches ||
                    response?.data ||
                    [];

                if (!Array.isArray(results)) {
                    throw new Error("Invalid matching response.");
                }

                this.matches = results;

                this.displayMatches(this.matches, container);
                this.updateSummary(this.matches);
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Matching error:", error);

                container.textContent =
                    "Unable to load matching recommendations.";
                container.setAttribute("aria-busy", "false");
            }
        },

        /**
         * Display matching results.
         */
        displayMatches(matches, container) {
            container.replaceChildren();

            if (matches.length === 0) {
                const empty = document.createElement("p");
                empty.textContent =
                    "No matching opportunities found yet.";

                container.appendChild(empty);
                return;
            }

            matches.forEach((match) => {
                const card = document.createElement("article");
                card.className = "matching-card";

                const name = document.createElement("h3");

                name.textContent =
                    match.startup_name ||
                    match.investor_name ||
                    match.name ||
                    "Recommended Match";

                const industry = document.createElement("p");
                industry.textContent =
                    "Industry: " +
                    (match.industry || "Not specified");

                const location = document.createElement("p");
                location.textContent =
                    "Location: " +
                    (match.location || "Not specified");

                const score = this.getScore(match);

                const scoreLabel = document.createElement("strong");
                scoreLabel.textContent = score === null
                    ? "Match score unavailable"
                    : `${score}% - ${this.getScoreLabel(score)}`;

                const progress = document.createElement("div");
                progress.className = "match-progress";
                progress.hidden = score === null;

                const progressBar = document.createElement("div");
                progressBar.className = "match-progress-bar";
                progressBar.style.width = `${score ?? 0}%`;
                progressBar.setAttribute("role", "progressbar");
                if (score !== null) {
                    progressBar.setAttribute("aria-valuenow", score);
                }
                progressBar.setAttribute("aria-valuemin", "0");
                progressBar.setAttribute("aria-valuemax", "100");

                progress.appendChild(progressBar);

                const reason = document.createElement("p");
                reason.textContent =
                    match.reason ||
                    match.explanation ||
                    "Match explanation not provided.";

                const button = document.createElement("button");
                button.type = "button";
                button.textContent = "View Match Details";
                button.dataset.matchId = match.id ?? "";

                card.append(
                    name,
                    industry,
                    location,
                    scoreLabel,
                    progress,
                    reason,
                    button
                );

                container.appendChild(card);
            });
        },

        /**
         * Update matching summary statistics.
         */
        updateSummary(matches) {
            const total = matches.length;

            const scoredMatches = matches.filter(
                (match) => this.getScore(match) !== null
            ).length;

            const excellent = matches.filter(
                (match) => (this.getScore(match) ?? 0) >= 85
            ).length;

            const average = scoredMatches
                ? Math.round(
                    matches.reduce(
                        (sum, match) => sum + this.getScore(match),
                        0
                    ) / scoredMatches
                )
                : "—";
            const averageDisplay = average === "—" ? average : `${average}%`;

            const stats = {
                total,
                excellent,
                average: averageDisplay
            };

            Object.entries(stats).forEach(([key, value]) => {
                document.querySelectorAll(
                    `[data-matching-stat="${key}"]`
                ).forEach((element) => {
                    element.textContent = value;
                });
            });
        },

        /**
         * Apply filters to matching results.
         */
        applyFilters() {
            const filtered = this.matches.filter((match) => {
                const industry = String(match.industry || "").toLowerCase();
                const stage = String(
                    match.funding_stage || match.investment_stage || ""
                ).toLowerCase();
                const location = String(match.location || "").toLowerCase();

                const industryMatches =
                    !this.filters.industry ||
                    industry === this.filters.industry.toLowerCase();

                const stageMatches =
                    !this.filters.fundingStage ||
                    stage === this.filters.fundingStage.toLowerCase();

                const locationMatches =
                    !this.filters.location ||
                    location.includes(this.filters.location.toLowerCase());

                const score = this.getScore(match);
                const scoreMatches = score === null
                    ? this.filters.minScore === 0
                    : score >= this.filters.minScore;

                return (
                    industryMatches &&
                    stageMatches &&
                    locationMatches &&
                    scoreMatches
                );
            });

            const container = document.querySelector(
                "[data-matching-list]"
            );

            if (container) {
                this.displayMatches(filtered, container);
            }
        },

        /**
         * Connect filter controls.
         *
         * Supported attributes:
         * data-match-filter="industry"
         * data-match-filter="fundingStage"
         * data-match-filter="location"
         * data-match-filter="minScore"
         */
        initializeFilters() {
            document.addEventListener("change", (event) => {
                const input = event.target.closest(
                    "[data-match-filter]"
                );

                if (!input) return;

                const filterName = input.dataset.matchFilter;

                if (!(filterName in this.filters)) return;

                if (filterName === "minScore") {
                    this.filters.minScore =
                        Number(input.value) || 0;
                } else {
                    this.filters[filterName] =
                        input.value.trim();
                }

                this.applyFilters();
            });

            document.addEventListener("input", (event) => {
                const input = event.target.closest(
                    '[data-match-filter="location"]'
                );

                if (!input) return;

                this.filters.location = input.value.trim();
                this.applyFilters();
            });
        },

        /**
         * Refresh AI matches.
         */
        async refreshMatches() {
            if (!window.EVApi) return;

            const button = document.querySelector(
                "[data-refresh-matches]"
            );

            if (button) button.disabled = true;

            try {
                const endpoint =
                    button?.dataset.endpoint || this.endpoints.refresh;

                const response = await window.EVApi.post(
                    endpoint,
                    {}
                );

                this.showMessage(
                    response?.message ||
                    "Matching recommendations refreshed."
                );

                await this.loadMatches();
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to refresh matches.",
                    "error"
                );
            } finally {
                if (button) button.disabled = false;
            }
        },

        /**
         * Load one match's details.
         */
        async loadMatchDetails(matchId) {
            if (!window.EVApi || !matchId) return;

            try {
                const response = await window.EVApi.get(
                    `${this.endpoints.details}/${encodeURIComponent(matchId)}`
                );

                const match =
                    response?.item ||
                    response?.data?.item ||
                    response?.match ||
                    response?.data?.match ||
                    response?.data;

                if (!match) return;

                this.displayMatchDetails(match);
            } catch (error) {
                console.error("Match details error:", error);

                this.showMessage(
                    "Unable to load match details.",
                    "error"
                );
            }
        },

        /**
         * Display match details.
         */
        displayMatchDetails(match) {
            const modal = document.querySelector(
                "[data-match-details]"
            );

            if (!modal) {
                window.location.href =
                    window.EthioVenture.resolveFrontendPath(
                        `pages/matching/details.html?id=${encodeURIComponent(match.id)}`
                    );
                return;
            }

            const fields = {
                name: match.startup_name || match.investor_name || match.name,
                industry: match.industry,
                location: match.location,
                score: this.getScore(match) === null
                    ? "Unavailable"
                    : `${this.getScore(match)}%`,
                reason: match.reason || match.explanation,
                funding_stage: match.funding_stage,
                funding_goal: this.formatCurrency(
                    match.funding_goal,
                    match.currency || "USD"
                )
            };

            Object.entries(fields).forEach(([key, value]) => {
                modal.querySelectorAll(
                    `[data-match-detail="${key}"]`
                ).forEach((element) => {
                    element.textContent = value ?? "Not specified";
                });
            });

            modal.hidden = false;
            modal.classList.add("active");
        },

        /**
         * Connect match buttons.
         */
        initializeActions() {
            document.addEventListener("click", (event) => {
                const refreshButton = event.target.closest(
                    "[data-refresh-matches]"
                );

                if (refreshButton) {
                    event.preventDefault();
                    this.refreshMatches();
                    return;
                }

                const detailsButton = event.target.closest(
                    "[data-match-id]"
                );

                if (detailsButton) {
                    event.preventDefault();

                    this.loadMatchDetails(
                        detailsButton.dataset.matchId
                    );
                }

                const closeButton = event.target.closest(
                    "[data-close-match-details]"
                );

                if (closeButton) {
                    const modal = document.querySelector(
                        "[data-match-details]"
                    );

                    if (modal) {
                        modal.hidden = true;
                        modal.classList.remove("active");
                    }
                }
            });
        },

        /**
         * Initialize matching functionality.
         */
        init() {
            this.initializeFilters();
            this.initializeActions();

            if (document.querySelector("[data-matching-list]")) {
                this.loadMatches();
            }

            console.log("Ethio Venture AI matching initialized.");
        }
    };

    window.EVMatching = Matching;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            Matching.init();
        });
    } else {
        Matching.init();
    }

})();
