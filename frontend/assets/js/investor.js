/* =========================================================
   ETHIO VENTURE - INVESTOR
   Handles investor profiles, startup discovery, investments,
   and database-backed matches.
   ========================================================= */

(function () {
    "use strict";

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
    const typeLabels = {
        angel: "Angel investor",
        "venture-capital": "Venture capital",
        "private-equity": "Private equity",
        impact: "Impact investor",
        corporate: "Corporate investor",
        other: "Other"
    };

    const Investor = {
        endpoints: {
            profile: "/investors/profile",
            createProfile: "/investors/create",
            updateProfile: "/investors/update",
            profileImage: "/investors/profile-image",
            dashboard: "/investors/dashboard",
            startups: "/startups",
            investments: "/investors/investments",
            fundingRequests: "/investors/funding-requests",
            matches: "/investors/matches"
        },

        currentProfile: null,
        publicProfileView: false,
        startupSearchTimer: null,

        showMessage(message, type = "success") {
            let box = document.querySelector("[data-investor-message]");
            if (box) {
                box.textContent = message;
                box.className = `alert alert-${type === "error" ? "danger" : type}`;
                box.hidden = false;
                return;
            }

            if (
                window.EthioVenture &&
                typeof window.EthioVenture.showToast === "function"
            ) {
                window.EthioVenture.showToast(message, type);
            }
        },

        formatCurrency(amount, currency = "ETB") {
            const value = Number(amount);
            if (!Number.isFinite(value)) return "Not specified";

            return new Intl.NumberFormat("en-US", {
                style: "currency",
                currency,
                maximumFractionDigits: 2
            }).format(value);
        },

        formatRange(profile) {
            const minimum = Number(profile.investment_range_min);
            const maximum = profile.investment_range_max;
            if (!Number.isFinite(minimum)) return "Not specified";

            const lower = this.formatCurrency(minimum, "USD");
            return maximum === null || maximum === ""
                ? `${lower}+`
                : `${lower} – ${this.formatCurrency(maximum, "USD")}`;
        },

        formatDate(value) {
            if (!value) return "Not specified";
            const date = new Date(value);
            if (Number.isNaN(date.getTime())) return "Not specified";

            return date.toLocaleDateString(undefined, {
                year: "numeric",
                month: "short",
                day: "numeric"
            });
        },

        imageUrl(filename) {
            const root = window.EVApi.baseURL.replace(
                /\/api\/?$/,
                "/public/uploads/investor-logos/"
            );
            return root + encodeURIComponent(filename);
        },

        async loadProfile() {
            if (!window.EVApi) return null;

            const form = document.querySelector('[data-investor-form="profile"]');
            const profileId = form
                ? null
                : new URLSearchParams(window.location.search).get("id");
            this.publicProfileView = Boolean(profileId);
            this.configureProfileView();

            try {
                const response = await window.EVApi.get(
                    profileId
                        ? `/investors/${encodeURIComponent(profileId)}`
                        : this.endpoints.profile
                );
                const profile = response?.profile || response?.item;

                if (!profile || typeof profile !== "object") {
                    throw new Error("The investor profile service returned an invalid response.");
                }

                this.currentProfile = profile;
                this.displayProfile(profile);
                this.populateProfileForm(profile);
                return profile;
            } catch (error) {
                if (error.status === 404) {
                    this.currentProfile = null;
                    this.displayEmptyProfile();
                    this.populateProfileForm(error.data?.profile || {});
                    this.showMessage(
                        profileId
                            ? "Investor profile not found."
                            : "Set up your investor profile to continue.",
                        profileId ? "error" : "info"
                    );
                    return null;
                }

                console.error("Investor profile error:", error);
                this.displayEmptyProfile("Unavailable");
                this.showMessage(error.message || "Unable to load investor profile.", "error");
                return null;
            }
        },

        configureProfileView() {
            document.querySelectorAll("[data-investor-owner-only]").forEach((element) => {
                element.hidden = this.publicProfileView;
            });
            document.querySelectorAll("[data-investor-private]").forEach((element) => {
                element.hidden = this.publicProfileView;
            });
        },

        displayProfile(profile) {
            const industries = (profile.preferred_industries || [])
                .map((industry) => industryLabels[industry] || industry);
            const stages = (profile.preferred_stages || [])
                .map((stage) => stageLabels[stage] || stage);
            const fields = {
                name: profile.name,
                organization: profile.firm,
                investor_type: typeLabels[profile.investor_type] || profile.investor_type,
                location: profile.location,
                website: profile.website,
                email: profile.email,
                contact_phone: profile.contact_phone,
                industry: industries.join(", "),
                preferred_industries: industries.join(", "),
                investment_stage: stages.join(", "),
                preferred_stages: stages.join(", "),
                preferred_locations: (profile.preferred_locations || []).join(", "),
                investment_range: this.formatRange(profile),
                investment_interests: profile.investment_interests,
                bio: profile.description
            };

            Object.entries(fields).forEach(([key, value]) => {
                document.querySelectorAll(
                    `[data-investor-field="${key}"]`
                ).forEach((element) => {
                    element.textContent = value || "Not provided";
                });
            });

            document.querySelectorAll("[data-investor-name]").forEach((element) => {
                element.textContent = profile.name || "Your name";
            });

            document.querySelectorAll("[data-investor-avatar]").forEach((element) => {
                if (profile.profile_image_path) {
                    element.src = this.imageUrl(profile.profile_image_path);
                    element.alt = "Investor profile image";
                    element.hidden = false;
                } else {
                    element.removeAttribute("src");
                    element.hidden = true;
                }
            });

            document.querySelectorAll(
                "[data-investor-stat='profile_completion']"
            ).forEach((element) => {
                element.textContent = `${Number(profile.profile_completion) || 0}%`;
            });
            document.querySelectorAll("[data-investor-website]").forEach((element) => {
                if (profile.website) {
                    element.href = profile.website;
                    element.hidden = false;
                } else {
                    element.removeAttribute("href");
                    element.hidden = true;
                }
            });
        },

        displayEmptyProfile(value = "Not provided") {
            document.querySelectorAll("[data-investor-field]").forEach((element) => {
                element.textContent = value;
            });
            document.querySelectorAll("[data-investor-name]").forEach((element) => {
                element.textContent = value === "Unavailable" ? value : "Your name";
            });
            document.querySelectorAll("[data-investor-avatar]").forEach((element) => {
                element.removeAttribute("src");
                element.hidden = true;
            });
            document.querySelectorAll(
                "[data-investor-stat='profile_completion']"
            ).forEach((element) => {
                element.textContent = "0%";
            });
        },

        populateProfileForm(profile) {
            const form = document.querySelector('[data-investor-form="profile"]');
            if (!form) return;

            const values = {
                name: profile.name || "",
                organization: profile.firm || "",
                email: profile.email || "",
                contact_phone: profile.contact_phone || "",
                location: profile.location || "",
                website: profile.website || "",
                investor_type: profile.investor_type || "",
                description: profile.description || "",
                investment_interests: profile.investment_interests || "",
                investment_range_min: profile.investment_range_min ?? "",
                investment_range_max: profile.investment_range_max ?? "",
                preferred_locations: (profile.preferred_locations || []).join("; ")
            };
            Object.entries(values).forEach(([name, value]) => {
                const field = form.elements.namedItem(name);
                if (field && field.type !== "file") field.value = value;
            });

            this.setCheckboxValues(form, "preferred_industries[]", profile.preferred_industries || []);
            this.setCheckboxValues(form, "preferred_stages[]", profile.preferred_stages || []);

            const submit = form.querySelector('button[type="submit"]');
            if (submit) {
                submit.textContent = this.currentProfile
                    ? "Save changes"
                    : "Create investor profile";
            }

            const preview = form.querySelector("[data-investor-image-preview]");
            if (preview) {
                if (profile.profile_image_path) {
                    preview.src = this.imageUrl(profile.profile_image_path);
                    preview.hidden = false;
                } else {
                    preview.removeAttribute("src");
                    preview.hidden = true;
                }
            }
        },

        setCheckboxValues(form, name, selectedValues) {
            const selected = new Set(selectedValues);
            form.querySelectorAll(`input[name="${name}"]`).forEach((input) => {
                input.checked = selected.has(input.value);
            });
        },

        async updateProfile(form) {
            if (!window.EVApi || !form.reportValidity()) return;

            const data = {};
            new FormData(form).forEach((value, key) => {
                if (value instanceof File) return;

                if (key.endsWith("[]")) {
                    const field = key.slice(0, -2);
                    data[field] = data[field] || [];
                    data[field].push(value);
                } else {
                    data[key] = value;
                }
            });
            data.preferred_locations = String(data.preferred_locations || "")
                .split(";")
                .map((value) => value.trim())
                .filter(Boolean);

            const button = form.querySelector('button[type="submit"]');
            const originalLabel = button?.textContent || "";
            if (button) {
                button.disabled = true;
                button.textContent = "Saving…";
            }

            let saved = false;
            try {
                const response = this.currentProfile
                    ? await window.EVApi.put(this.endpoints.updateProfile, data)
                    : await window.EVApi.post(this.endpoints.createProfile, data);
                this.currentProfile = response?.profile || null;
                saved = true;

                const imageInput = form.elements.namedItem("profile_image");
                if (imageInput?.files?.[0]) {
                    const imageData = new FormData();
                    imageData.append("profile_image", imageInput.files[0]);
                    const imageResponse = await window.EVApi.upload(
                        this.endpoints.profileImage,
                        imageData
                    );
                    this.currentProfile = imageResponse?.profile || this.currentProfile;
                    imageInput.value = "";
                }

                if (!this.currentProfile) {
                    throw new Error("The investor profile was saved but the response was incomplete.");
                }

                this.displayProfile(this.currentProfile);
                this.populateProfileForm(this.currentProfile);
                this.showMessage(
                    response?.message || "Investor profile saved successfully.",
                    "success"
                );
            } catch (error) {
                this.showMessage(
                    saved
                        ? `Profile saved, but a follow-up operation failed: ${error.message}`
                        : error.message || "Unable to save investor profile.",
                    "error"
                );
            } finally {
                if (button) {
                    button.disabled = false;
                    button.textContent = this.currentProfile
                        ? "Save changes"
                        : originalLabel;
                }
            }
        },

        async loadDashboard() {
            try {
                const response = await window.EVApi.get(this.endpoints.dashboard);
                if (response.profile) {
                    this.currentProfile = response.profile;
                    this.displayProfile(response.profile);
                } else {
                    this.displayEmptyProfile();
                    if (response.user?.name) {
                        document.querySelectorAll("[data-investor-name]").forEach((element) => {
                            element.textContent = response.user.name;
                        });
                    }
                    this.showMessage(
                        "Complete your investor profile to personalize your dashboard.",
                        "info"
                    );
                }

                const stats = response.stats || {};
                const formatted = {
                    profile_completion: `${Number(stats.profile_completion) || 0}%`,
                    total_invested: this.formatCurrency(stats.total_invested || 0),
                    investment_count: String(Number(stats.investment_count) || 0),
                    match_count: String(Number(stats.match_count) || 0),
                    funding_opportunity_count: String(
                        Number(stats.funding_opportunity_count) || 0
                    )
                };
                Object.entries(formatted).forEach(([key, value]) => {
                    document.querySelectorAll(
                        `[data-investor-stat="${key}"]`
                    ).forEach((element) => {
                        element.textContent = value;
                    });
                });
                if (document.querySelector("[data-investor-matches]")) {
                    await this.loadMatches();
                }
            } catch (error) {
                console.error("Investor dashboard error:", error);
                this.showMessage(error.message || "Unable to load investor dashboard.", "error");
            }
        },

        async loadStartups() {
            if (!window.EVApi) return;
            const container = document.querySelector("[data-investor-startups]");
            if (!container) return;

            const params = new URLSearchParams();
            const filters = {
                search: document.querySelector("[data-investor-filter='search']")?.value.trim(),
                industry: document.querySelector("[data-investor-filter='industry']")?.value,
                location: document.querySelector("[data-investor-filter='location']")?.value.trim(),
                stage: document.querySelector("[data-investor-filter='stage']")?.value
            };
            Object.entries(filters).forEach(([key, value]) => {
                if (value && value !== "all") params.set(key, value);
            });

            container.setAttribute("aria-busy", "true");
            container.textContent = "Loading startup profiles…";
            try {
                const endpoint = params.size
                    ? `${this.endpoints.startups}?${params.toString()}`
                    : this.endpoints.startups;
                const response = await window.EVApi.get(endpoint);
                const startups = response?.items;
                if (!Array.isArray(startups)) {
                    throw new Error("The startup discovery service returned an invalid response.");
                }

                this.displayStartups(startups, container);
            } catch (error) {
                console.error("Startup loading error:", error);
                container.textContent = error.message || "Unable to load startups.";
            } finally {
                container.setAttribute("aria-busy", "false");
            }
        },

        displayStartups(startups, container) {
            container.replaceChildren();
            if (startups.length === 0) {
                container.textContent = "No startups match these filters.";
                return;
            }

            startups.forEach((startup) => {
                const card = document.createElement("article");
                card.className = "startup-card";

                const heading = document.createElement("h3");
                heading.textContent = startup.name || "Startup";
                const industry = document.createElement("p");
                industry.textContent =
                    industryLabels[startup.industry] || startup.industry || "Industry not specified";
                const location = document.createElement("p");
                location.textContent = startup.location || "Location not specified";
                const stage = document.createElement("p");
                stage.textContent =
                    stageLabels[startup.funding_stage] || startup.funding_stage || "Stage not specified";
                const description = document.createElement("p");
                description.className = "startup-card-description";
                description.textContent = startup.description || "No description provided.";
                const funding = document.createElement("p");
                funding.textContent = Number(startup.funding_goal) > 0
                    ? `Funding goal: ${this.formatCurrency(startup.funding_goal)}`
                    : "Funding goal not specified";
                const button = document.createElement("button");
                button.type = "button";
                button.className = "btn btn-outline btn-sm";
                button.textContent = "View startup";
                button.dataset.viewStartup = startup.id;

                card.append(heading, industry, location, stage, description, funding, button);
                container.appendChild(card);
            });
        },

        async loadInvestments() {
            const container = document.querySelector("[data-investor-investments]");
            if (!container) return;

            try {
                const response = await window.EVApi.get(this.endpoints.investments);
                if (!Array.isArray(response?.items)) {
                    throw new Error("The investment service returned an invalid response.");
                }
                this.displayInvestments(response.items, container);
                const completed = response.items
                    .filter((investment) => investment.status === "completed")
                    .reduce((sum, investment) => sum + (Number(investment.amount) || 0), 0);
                const pendingOrApproved = response.items.filter((investment) =>
                    ["pending", "approved"].includes(
                        String(investment.status || "").toLowerCase()
                    )
                ).length;
                this.setStats({
                    total_invested: this.formatCurrency(completed),
                    investment_count: String(response.items.length),
                    pending_investment_count: String(pendingOrApproved)
                });
            } catch (error) {
                console.error("Investment loading error:", error);
                container.textContent = error.message || "Unable to load investment records.";
            } finally {
                container.setAttribute("aria-busy", "false");
            }
        },

        async loadFundingRequests() {
            const container = document.querySelector(
                "[data-investor-funding-requests]"
            );
            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.fundingRequests
                );
                const requests = Array.isArray(response?.items)
                    ? response.items
                    : [];
                container.replaceChildren();

                if (requests.length === 0) {
                    container.textContent =
                        "No open funding requests are available.";
                    return;
                }

                requests.forEach((request) => {
                    const card = document.createElement("article");
                    card.className = "funding-request-card";
                    const title = document.createElement("h3");
                    title.textContent =
                        request.title || "Funding request";
                    const startup = document.createElement("p");
                    startup.textContent =
                        `${request.startup_name || "Startup"} · ${request.industry || "Industry not specified"}`;
                    const amount = document.createElement("p");
                    amount.textContent =
                        this.formatCurrency(request.amount);
                    const purpose = document.createElement("p");
                    purpose.textContent =
                        request.description || "No purpose provided.";
                    card.append(title, startup, amount, purpose);
                    container.appendChild(card);
                });
            } catch (error) {
                container.textContent =
                    error.message || "Unable to load funding requests.";
            }
        },

        async recordInvestment(form) {
            if (!form.reportValidity()) return;
            const data = Object.fromEntries(new FormData(form));
            const button = form.querySelector('button[type="submit"]');
            if (button) button.disabled = true;

            try {
                const response = await window.EVApi.post(
                    this.endpoints.investments,
                    data
                );
                if (typeof this.showMessage === "function") {
                    this.showMessage(
                        response?.message ||
                        "Investment activity recorded.",
                        "success"
                    );
                }
                form.reset();
                await this.loadInvestments();
            } catch (error) {
                if (typeof this.showMessage === "function") {
                    this.showMessage(
                        error.message || "Unable to record investment activity.",
                        "error"
                    );
                }
            } finally {
                if (button) button.disabled = false;
            }
        },

        displayInvestments(investments, container) {
            container.replaceChildren();
            if (investments.length === 0) {
                container.textContent = "No investments recorded yet.";
                return;
            }

            investments.forEach((investment) => {
                const card = document.createElement("article");
                card.className = "investment-card";
                const heading = document.createElement("h3");
                heading.textContent = investment.startup_name || "Startup";
                const amount = document.createElement("p");
                amount.textContent = this.formatCurrency(investment.amount);
                const status = document.createElement("span");
                status.className = `status-badge ${String(investment.status || "pending").toLowerCase()}`;
                status.textContent = investment.status || "Pending";
                const date = document.createElement("small");
                date.textContent = `Date: ${this.formatDate(investment.created_at)}`;
                card.append(heading, amount, status, date);
                container.appendChild(card);
            });
        },

        async loadMatches() {
            const container = document.querySelector("[data-investor-matches]");
            if (!container) return;

            try {
                const response = await window.EVApi.get(this.endpoints.matches);
                if (!Array.isArray(response?.items)) {
                    throw new Error("The matches service returned an invalid response.");
                }
                this.displayMatches(response.items, container);
            } catch (error) {
                console.error("Investor matches error:", error);
                container.textContent = error.message || "Unable to load matches.";
            } finally {
                container.setAttribute("aria-busy", "false");
            }
        },

        displayMatches(matches, container) {
            container.replaceChildren();
            if (matches.length === 0) {
                container.textContent = "No saved startup matches found.";
                return;
            }

            matches.forEach((match) => {
                const card = document.createElement("article");
                card.className = "match-card";
                const heading = document.createElement("h3");
                heading.textContent = match.startup_name || "Startup";
                const details = document.createElement("p");
                details.textContent = [
                    industryLabels[match.industry] || match.industry || "Industry not specified",
                    match.location || "Location not specified",
                    stageLabels[match.funding_stage] || match.funding_stage || "Stage not specified"
                ].join(" · ");
                const score = document.createElement("p");
                score.textContent = match.score === null || match.score === ""
                    ? "Match score unavailable"
                    : `Compatibility: ${Number(match.score)}%`;
                const compatibility = document.createElement("p");
                compatibility.textContent = Object.entries(match.compatibility || {})
                    .map(([criterion, value]) => `${criterion}: ${Number(value)}%`)
                    .join(" · ");
                const reason = document.createElement("p");
                reason.textContent = match.reasons &&
                    typeof match.reasons === "object"
                    ? Object.entries(match.reasons)
                        .map(([criterion, explanation]) =>
                            `${criterion}: ${explanation}`
                        )
                        .join(" ")
                    : match.reason || "";
                const status = document.createElement("p");
                status.textContent = `Status: ${match.status || "suggested"}`;
                const link = document.createElement("a");
                link.className = "btn btn-outline btn-sm";
                link.href = window.EthioVenture.resolveFrontendPath(
                    `pages/startup/profile.html?id=${encodeURIComponent(match.startup_id)}`
                );
                link.textContent = "View startup";
                card.append(heading, details, score);
                if (compatibility.textContent) card.appendChild(compatibility);
                if (reason.textContent) card.appendChild(reason);
                card.append(status, link);
                container.appendChild(card);
            });
        },

        setStats(values) {
            Object.entries(values).forEach(([key, value]) => {
                document.querySelectorAll(
                    `[data-investor-stat="${key}"]`
                ).forEach((element) => {
                    element.textContent = value;
                });
            });
        },

        initializeForms() {
            document.addEventListener("submit", (event) => {
                const form = event.target;
                if (!(form instanceof HTMLFormElement)) return;
                event.preventDefault();
                if (form.dataset.investorForm === "profile") {
                    this.updateProfile(form);
                } else if (form.dataset.investorForm === "investment") {
                    this.recordInvestment(form);
                }
            });

            document.addEventListener("change", (event) => {
                const input = event.target;
                if (!(input instanceof HTMLInputElement) ||
                    input.name !== "profile_image" ||
                    !input.files?.[0]) {
                    return;
                }
                const preview = document.querySelector("[data-investor-image-preview]");
                if (preview) {
                    preview.src = URL.createObjectURL(input.files[0]);
                    preview.hidden = false;
                }
            });
        },

        initializeStartupActions() {
            document.addEventListener("click", (event) => {
                const button = event.target.closest("[data-view-startup]");
                if (!button) return;

                const startupId = button.dataset.viewStartup;
                if (startupId) {
                    window.location.href = window.EthioVenture.resolveFrontendPath(
                        `pages/startup/profile.html?id=${encodeURIComponent(startupId)}`
                    );
                }
            });
        },

        initializeStartupFilters() {
            document.addEventListener("input", (event) => {
                if (!event.target.matches("[data-investor-filter='search'], [data-investor-filter='location']")) {
                    return;
                }
                window.clearTimeout(this.startupSearchTimer);
                this.startupSearchTimer = window.setTimeout(() => {
                    this.loadStartups();
                }, 250);
            });
            document.addEventListener("change", (event) => {
                if (event.target.matches("[data-investor-filter='industry'], [data-investor-filter='stage']")) {
                    this.loadStartups();
                }
            });
        },

        init() {
            this.initializeForms();
            this.initializeStartupActions();
            this.initializeStartupFilters();

            if (document.querySelector(
                "[data-investor-field], [data-investor-form='profile']"
            )) {
                this.loadProfile();
            }
            if (document.querySelector("[data-investor-dashboard]")) {
                this.loadDashboard();
            }
            if (document.querySelector("[data-investor-startups]")) {
                this.loadStartups();
            }
            if (document.querySelector("[data-investor-investments]")) {
                this.loadInvestments();
            }
            if (document.querySelector("[data-investor-funding-requests]")) {
                this.loadFundingRequests();
            }
            if (document.querySelector("[data-investor-matches]") &&
                !document.querySelector("[data-investor-dashboard]")) {
                this.loadMatches();
            }
        }
    };

    window.EVInvestor = Investor;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => Investor.init());
    } else {
        Investor.init();
    }
})();
