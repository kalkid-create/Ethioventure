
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
        currentUser: null,

        filters: {
            industry: "",
            fundingStage: "",
            location: "",
            minScore: 0,
            search: ""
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
        formatCurrency(amount, currency = "ETB") {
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
                name.textContent = match.counterparty_type === "investor"
                    ? match.investor_name || match.name || "Investor"
                    : match.startup_name || match.name || "Startup";

                const industry = document.createElement("p");
                industry.textContent =
                    "Industry: " +
                    (match.industry || "Not specified");

                const location = document.createElement("p");
                location.textContent =
                    "Location: " +
                    ((match.counterparty_type === "investor"
                        ? match.investor_location
                        : match.location) || "Not specified");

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
                reason.className = "match-reason";
                reason.textContent = this.matchReason(match);

                const button = document.createElement("button");
                button.type = "button";
                button.textContent = "View Match Details";
                button.dataset.matchId = match.id ?? "";

                const compatibility = document.createElement("p");
                compatibility.className = "match-compatibility-summary";
                compatibility.textContent = this.compatibilitySummary(match);
                card.append(name, industry, location, scoreLabel, progress);
                if (reason.textContent) card.appendChild(reason);
                if (compatibility.textContent) card.appendChild(compatibility);
                const actions = document.createElement("div");
                actions.className = "matching-card-actions";
                const profileLink = this.counterpartyLink(match);
                if (profileLink) actions.appendChild(profileLink);
                actions.appendChild(button);
                this.appendConnectionActions(actions, match);
                card.appendChild(actions);

                container.appendChild(card);
            });
        },

        matchReason(match) {
            if (match.reasons && typeof match.reasons === "object") {
                return Object.entries(match.reasons)
                    .map(([criterion, reason]) =>
                        `${this.criterionLabel(criterion)}: ${reason}`
                    )
                    .join(" ");
            }

            return match.reason || match.explanation || "";
        },

        criterionLabel(criterion) {
            return ({
                industry: "Industry",
                stage: "Funding stage",
                investment: "Investment amount",
                location: "Location"
            })[criterion] || criterion;
        },

        compatibilitySummary(match) {
            const values = match.compatibility || {
                industry: match.industry_score ?? match.industry_compatibility,
                stage: match.stage_score,
                investment: match.investment_score,
                location: match.location_score ?? match.location_compatibility
            };
            return Object.entries(values)
                .filter(([, value]) => value !== null && value !== undefined)
                .map(([criterion, value]) =>
                    `${this.criterionLabel(criterion)} ${Number(value)}%`
                )
                .join(" · ");
        },

        counterpartyLink(match) {
            let path;
            let label;
            if (match.counterparty_type === "startup" && match.startup_id) {
                path = `pages/startup/profile.html?id=${encodeURIComponent(match.startup_id)}`;
                label = "View startup";
            } else if (match.counterparty_type === "investor" && match.investor_id) {
                path = `pages/investor/profile.html?id=${encodeURIComponent(match.investor_id)}`;
                label = "View investor";
            } else if (match.startup_name && match.startup_id) {
                path = `pages/startup/profile.html?id=${encodeURIComponent(match.startup_id)}`;
                label = "View startup";
            } else if (match.investor_id) {
                path = `pages/investor/profile.html?id=${encodeURIComponent(match.investor_id)}`;
                label = "View investor";
            }
            if (!path) return null;

            const link = document.createElement("a");
            link.className = "btn btn-outline btn-sm";
            link.href = window.EthioVenture.resolveFrontendPath(path);
            link.textContent = label;
            return link;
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
                const searchText = [
                    match.startup_name,
                    match.investor_name,
                    match.firm,
                    match.investor_type,
                    match.industry,
                    match.location,
                    match.reason,
                    JSON.stringify(match.reasons || {})
                ].join(" ").toLowerCase();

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
                const searchMatches = !this.filters.search ||
                    searchText.includes(this.filters.search.toLowerCase());

                return (
                    industryMatches &&
                    stageMatches &&
                    locationMatches &&
                    scoreMatches &&
                    searchMatches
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
                    "[data-match-search], [data-match-filter='location'], [data-match-filter='minScore']"
                );
                if (!input) return;

                if (input.matches("[data-match-search]")) {
                    this.filters.search = input.value.trim();
                } else if (input.dataset.matchFilter === "location") {
                    this.filters.location = input.value.trim();
                } else {
                    this.filters.minScore = Number(input.value) || 0;
                    const output = document.querySelector("#match-score-value");
                    if (output) {
                        output.value = input.value;
                        output.textContent = input.value;
                    }
                }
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

                if (Array.isArray(response?.items)) {
                    this.matches = response.items;
                    this.updateSummary(this.matches);
                    this.applyFilters();
                } else {
                    await this.loadMatches();
                }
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
                name: match.counterparty_type === "investor"
                    ? match.investor_name || match.name
                    : match.startup_name || match.name,
                industry: match.industry,
                location: match.location,
                score: this.getScore(match) === null
                    ? "Unavailable"
                    : `${this.getScore(match)}%`,
                reason: this.matchReason(match),
                funding_stage: match.funding_stage,
                funding_goal: this.formatCurrency(
                    match.funding_goal,
                    match.currency || "ETB"
                )
            };

            const profileLink = modal.querySelector(
                "[data-match-detail-profile], [data-match-detail-startup]"
            );
            if (profileLink) {
                const link = this.counterpartyLink(match);
                profileLink.hidden = !link;
                if (link) {
                    profileLink.href = link.href;
                    profileLink.textContent = link.textContent;
                } else {
                    profileLink.removeAttribute("href");
                }
            }

            const context = {
                startup_name: match.startup?.name || match.startup_name,
                industry: match.startup?.industry || match.industry,
                location: match.startup?.location || match.location,
                investor_name: match.investor?.name || match.investor_name,
                investment_interests: match.investor?.interests || match.investment_interests,
                investor_location: match.investor?.location || match.investor_location,
                investment_capacity: this.investmentCapacity(match.investor?.investment_capacity)
            };
            Object.entries(context).forEach(([key, value]) => {
                document.querySelectorAll(`[data-match-context="${key}"]`).forEach((element) => {
                    element.textContent = value || "Not provided";
                });
            });

            Object.entries(match.compatibility || {}).forEach(([criterion, value]) => {
                document.querySelectorAll(`[data-match-compatibility="${criterion}"]`).forEach((output) => {
                    const progress = output.previousElementSibling;
                    const percentage = Number(value);
                    if (!Number.isFinite(percentage)) return;
                    progress.value = Math.max(0, Math.min(100, percentage));
                    output.textContent = `${percentage}%`;
                });
            });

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

        investmentCapacity(range) {
            if (!range || typeof range !== "object") return "";
            const minimum = range.minimum;
            const maximum = range.maximum;
            const hasMinimum = Number(minimum) > 0;
            const hasMaximum = Number(maximum) > 0;
            if (!hasMinimum && !hasMaximum) return "";
            const lower = hasMinimum
                ? this.formatCurrency(minimum, "USD")
                : "No minimum";
            const upper = !hasMaximum
                ? "No maximum"
                : this.formatCurrency(maximum, "USD");
            return `${lower} – ${upper}`;
        },

        appendConnectionActions(container, match) {
            if (!this.currentUser) return;

            const status = String(match.status || "suggested");
            const role = this.currentUser.role;

            if (role === "startup") {
                if (status === "suggested" || status === "declined") {
                    const button = document.createElement("button");
                    button.type = "button";
                    button.className = "btn btn-primary";
                    button.textContent =
                        status === "declined"
                            ? "Send Another Request"
                            : "Request Connection";
                    button.dataset.requestMatch = match.id;
                    container.appendChild(button);
                } else if (status === "connection_requested") {
                    const label = document.createElement("span");
                    label.className = "match-detail-state";
                    label.textContent = "Request pending";
                    container.appendChild(label);
                } else if (status === "accepted" || status === "connected") {
                    const link = document.createElement("a");
                    link.className = "btn btn-outline";
                    link.href = window.EthioVenture
                        ? window.EthioVenture.resolveFrontendPath("pages/messages/index.html")
                        : "../messages/index.html";
                    link.textContent = "Open Messages";
                    container.appendChild(link);
                }
            }

            if (role === "investor" && status === "connection_requested") {
                const accept = document.createElement("button");
                accept.type = "button";
                accept.className = "btn btn-primary";
                accept.textContent = "Accept";
                accept.dataset.acceptMatch = match.id;

                const decline = document.createElement("button");
                decline.type = "button";
                decline.className = "btn btn-outline";
                decline.textContent = "Decline";
                decline.dataset.declineMatch = match.id;

                container.append(accept, decline);
            }
        },

        async requestConnection(matchId) {
            const message = window.prompt(
                "Write a short introduction to this investor:"
            );
            if (!message || !message.trim()) return;

            try {
                await window.EVApi.post(
                    `/matches/${encodeURIComponent(matchId)}/request`,
                    { message: message.trim() }
                );
                this.showMessage("Connection request sent.");
                await this.loadMatches();
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to send connection request.",
                    "error"
                );
            }
        },

        async acceptConnection(matchId) {
            try {
                await window.EVApi.post(
                    `/matches/${encodeURIComponent(matchId)}/accept`,
                    {}
                );
                this.showMessage("Connection request accepted.");
                await this.loadMatches();
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to accept connection request.",
                    "error"
                );
            }
        },

        async declineConnection(matchId) {
            try {
                await window.EVApi.post(
                    `/matches/${encodeURIComponent(matchId)}/decline`,
                    {}
                );
                this.showMessage("Connection request declined.");
                await this.loadMatches();
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to decline connection request.",
                    "error"
                );
            }
        },

        /**
         * Connect match buttons.
         */
        initializeActions() {
            document.addEventListener("click", (event) => {
                const requestButton = event.target.closest("[data-request-match]");
                if (requestButton) {
                    event.preventDefault();
                    this.requestConnection(requestButton.dataset.requestMatch);
                    return;
                }

                const acceptButton = event.target.closest("[data-accept-match]");
                if (acceptButton) {
                    event.preventDefault();
                    this.acceptConnection(acceptButton.dataset.acceptMatch);
                    return;
                }

                const declineButton = event.target.closest("[data-decline-match]");
                if (declineButton) {
                    event.preventDefault();
                    this.declineConnection(declineButton.dataset.declineMatch);
                    return;
                }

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

            if (window.EVApi && typeof window.EVApi.getCurrentUser === "function") {
                window.EVApi.getCurrentUser()
                    .then((response) => {
                        this.currentUser =
                            response?.user ||
                            response?.data?.user ||
                            response?.data ||
                            null;
                        if (document.querySelector("[data-matching-list]")) {
                            this.loadMatches();
                        }
                    })
                    .catch(() => {
                        if (document.querySelector("[data-matching-list]")) {
                            this.loadMatches();
                        }
                    });
            } else if (document.querySelector("[data-matching-list]")) {
                this.loadMatches();
            }

            console.log("Ethio Venture saved matches initialized.");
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
