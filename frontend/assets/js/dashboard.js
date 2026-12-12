
/* =========================================================
   ETHIO VENTURE - DASHBOARD
   File: frontend/assets/js/dashboard.js

   Handles shared dashboard functionality for:
   - Startups
   - Investors
   - Admin users
   ========================================================= */

(function () {
    "use strict";

    const Dashboard = {

        config: {
            statsEndpoint: "/dashboard/stats",
            activityEndpoint: "/dashboard/activity",
            notificationsEndpoint: "/notifications"
        },

        /**
         * Display a toast notification.
         */
        showToast(message, type = "success") {
            if (
                window.EthioVenture &&
                typeof window.EthioVenture.showToast === "function"
            ) {
                window.EthioVenture.showToast(message, type);
                return;
            }

            let toast = document.querySelector("[data-dashboard-toast]");

            if (!toast) {
                toast = document.createElement("div");
                toast.setAttribute("data-dashboard-toast", "");
                toast.className = "dashboard-toast";
                document.body.appendChild(toast);
            }

            toast.textContent = message;
            toast.className = `dashboard-toast ${type}`;
            toast.style.display = "block";

            window.setTimeout(() => {
                toast.style.display = "none";
            }, 3000);
        },

        /**
         * Format numbers for dashboard statistics.
         */
        formatNumber(value) {
            const number = Number(value);

            if (!Number.isFinite(number)) return "0";

            return new Intl.NumberFormat().format(number);
        },

        /**
         * Format money values.
         */
        formatCurrency(value, currency = "USD") {
            const number = Number(value);

            if (!Number.isFinite(number)) return "$0.00";

            try {
                return new Intl.NumberFormat("en-US", {
                    style: "currency",
                    currency: currency,
                    maximumFractionDigits: 2
                }).format(number);
            } catch (error) {
                return `${currency} ${number.toFixed(2)}`;
            }
        },

        /**
         * Update an element with a dashboard value.
         *
         * Example:
         * <span data-stat="total-startups"></span>
         */
        updateStat(name, value) {
            const elements = document.querySelectorAll(
                `[data-stat="${name}"]`
            );

            elements.forEach((element) => {
                element.textContent =
                    typeof value === "number"
                        ? this.formatNumber(value)
                        : value ?? "0";
            });
        },

        /**
         * Update several dashboard statistics.
         */
        updateStats(stats) {
            if (!stats || typeof stats !== "object") return;

            Object.entries(stats).forEach(([key, value]) => {
                this.updateStat(key, value);
            });
        },

        /**
         * Initialize sidebar toggle.
         *
         * Works with:
         * [data-sidebar-toggle]
         * .sidebar
         */
        initializeSidebar() {
            const toggleButtons = document.querySelectorAll(
                "[data-sidebar-toggle], .menu-toggle"
            );
            const sidebar = document.querySelector(
                "[data-dashboard-sidebar], .sidebar"
            );

            toggleButtons.forEach((button) => {
                button.setAttribute(
                    "aria-expanded",
                    String(sidebar?.classList.contains("active") || false)
                );
            });

            document.addEventListener("click", (event) => {
                const toggle = event.target.closest(
                    "[data-sidebar-toggle], .menu-toggle"
                );

                if (!toggle) return;

                const sidebar = document.querySelector(
                    "[data-dashboard-sidebar], .sidebar"
                );

                if (!sidebar) return;

                const isOpen = sidebar.classList.toggle("active");
                toggle.setAttribute("aria-expanded", String(isOpen));

                document.body.classList.toggle(
                    "sidebar-open",
                    isOpen
                );
            });

            document.addEventListener("click", (event) => {
                const sidebar = document.querySelector(
                    "[data-dashboard-sidebar], .sidebar"
                );

                if (!sidebar || window.innerWidth > 768) return;

                const clickedInsideSidebar = sidebar.contains(event.target);
                const clickedToggle = event.target.closest(
                    "[data-sidebar-toggle], .menu-toggle"
                );

                if (
                    !clickedInsideSidebar &&
                    !clickedToggle &&
                    sidebar.classList.contains("active")
                ) {
                    sidebar.classList.remove("active");
                    document.body.classList.remove("sidebar-open");
                    toggleButtons.forEach((button) => {
                        button.setAttribute("aria-expanded", "false");
                    });
                }
            });
        },

        /**
         * Set active sidebar link based on current page.
         */
        initializeActiveNavigation() {
            const currentPath = window.location.pathname;

            document.querySelectorAll(
                ".sidebar a, [data-dashboard-nav] a"
            ).forEach((link) => {
                const linkPath = new URL(
                    link.href,
                    window.location.origin
                ).pathname;

                if (linkPath === currentPath) {
                    link.classList.add("active");
                    link.setAttribute("aria-current", "page");
                } else {
                    link.classList.remove("active");
                    link.removeAttribute("aria-current");
                }
            });
        },

        /**
         * Search dashboard content.
         *
         * Add:
         * <input data-dashboard-search>
         *
         * And:
         * <div data-search-item>...</div>
         */
        initializeSearch() {
            document.addEventListener("input", (event) => {
                const searchInput = event.target.closest(
                    "[data-dashboard-search]"
                );

                if (!searchInput) return;

                const searchTerm = searchInput.value
                    .toLowerCase()
                    .trim();

                const containerSelector =
                    searchInput.dataset.searchContainer;

                const container = containerSelector
                    ? document.querySelector(containerSelector)
                    : document;

                if (!container) return;

                container.querySelectorAll("[data-search-item]").forEach(
                    (item) => {
                        const text = item.textContent.toLowerCase();

                        item.style.display = text.includes(searchTerm)
                            ? ""
                            : "none";
                    }
                );
            });
        },

        /**
         * Filter dashboard items.
         *
         * Add:
         * <select data-dashboard-filter="status">
         *
         * And items:
         * <div data-filter-item data-status="active">
         */
        initializeFilters() {
            document.addEventListener("change", (event) => {
                const filter = event.target.closest(
                    "[data-dashboard-filter]"
                );

                if (!filter) return;

                const filterName = filter.dataset.dashboardFilter;
                const selectedValue = filter.value.toLowerCase();

                document.querySelectorAll("[data-filter-item]").forEach(
                    (item) => {
                        const itemValue = (
                            item.dataset[filterName] || ""
                        ).toLowerCase();

                        const matches =
                            selectedValue === "" ||
                            selectedValue === "all" ||
                            itemValue === selectedValue;

                        item.style.display = matches ? "" : "none";
                    }
                );
            });
        },

        /**
         * Load dashboard statistics from the backend.
         */
        async loadStats(endpoint) {
            if (!window.EVApi) return false;

            try {
                const response = await window.EVApi.get(
                    endpoint || this.config.statsEndpoint
                );

                const stats = response?.stats || response?.data?.stats || response?.data;

                if (!stats || typeof stats !== "object" || Array.isArray(stats)) {
                    document.querySelectorAll("[data-stat]").forEach((element) => {
                        element.textContent = "—";
                    });
                    return false;
                }

                this.updateStats(stats);
                return true;
            } catch (error) {
                console.error("Dashboard statistics error:", error);
                document.querySelectorAll("[data-stat]").forEach((element) => {
                    element.textContent = "—";
                });
                return false;
            }
        },

        /**
         * Load recent activity.
         *
         * The page should contain:
         * <div data-recent-activity></div>
         */
        async loadActivity(endpoint) {
            if (!window.EVApi) return false;

            const container = document.querySelector(
                "[data-recent-activity]"
            );

            if (!container) return true;

            try {
                const response = await window.EVApi.get(
                    endpoint || this.config.activityEndpoint
                );

                const activities =
                    response?.items ||
                    response?.data?.items ||
                    response?.activities ||
                    response?.data?.activities ||
                    response?.data ||
                    [];

                if (!Array.isArray(activities)) return false;

                if (activities.length === 0) {
                    container.textContent = "No recent activity.";
                    return true;
                }

                container.replaceChildren();

                activities.forEach((activity) => {
                    const item = document.createElement("div");
                    item.className = "activity-item";

                    const title = document.createElement("h4");
                    title.textContent =
                        activity.title ||
                        activity.description ||
                        "Activity";

                    const date = document.createElement("small");
                    date.textContent = activity.created_at
                        ? new Date(activity.created_at).toLocaleString()
                        : "";

                    item.append(title, date);
                    container.appendChild(item);
                });
                return true;
            } catch (error) {
                console.error("Activity loading error:", error);
                container.textContent = "Unable to load recent activity.";
                return false;
            }
        },

        /**
         * Load notification count.
         *
         * Add:
         * <span data-notification-count></span>
         */
        async loadNotificationCount(endpoint) {
            if (!window.EVApi) return false;

            try {
                const response = await window.EVApi.get(
                    endpoint || this.config.notificationsEndpoint
                );

                const notifications =
                    response?.items ||
                    response?.data?.items ||
                    response?.notifications ||
                    response?.data?.notifications;

                const reportedCount =
                    response?.unread_count ??
                    response?.data?.unread_count;
                const count = reportedCount ??
                    (Array.isArray(notifications)
                        ? notifications.filter((item) => !item.is_read && !item.read_at).length
                        : null);

                if (count === null || !Number.isFinite(Number(count))) return false;

                document.querySelectorAll(
                    "[data-notification-count]"
                ).forEach((element) => {
                    element.textContent = this.formatNumber(count);
                    element.hidden = Number(count) <= 0;
                });
                return true;
            } catch (error) {
                console.error("Notification count error:", error);
                document.querySelectorAll("[data-notification-count]").forEach((element) => {
                    element.textContent = "—";
                    element.hidden = false;
                });
                document.querySelectorAll("[data-unread-notifications]").forEach((element) => {
                    element.textContent = "—";
                });
                return false;
            }
        },

        /**
         * Refresh dashboard data.
         *
         * Add:
         * <button data-dashboard-refresh>Refresh</button>
         */
        initializeRefresh() {
            document.addEventListener("click", async (event) => {
                const button = event.target.closest(
                    "[data-dashboard-refresh]"
                );

                if (!button) return;

                event.preventDefault();

                button.disabled = true;

                try {
                    const refreshTasks = [];
                    if (document.querySelector("[data-stat]")) refreshTasks.push(this.loadStats());
                    if (document.querySelector("[data-recent-activity]")) refreshTasks.push(this.loadActivity());
                    if (document.querySelector("[data-notification-count]")) refreshTasks.push(this.loadNotificationCount());
                    const results = await Promise.all(refreshTasks);
                    if (results.length && results.every(Boolean)) {
                        this.showToast("Dashboard refreshed successfully.", "success");
                    } else {
                        this.showToast("Some dashboard data could not be refreshed.", "error");
                    }
                } finally {
                    button.disabled = false;
                }
            });
        },

        /**
         * Set the current dashboard date.
         *
         * Add:
         * <span data-current-date></span>
         */
        initializeDate() {
            const date = new Date();

            document.querySelectorAll("[data-current-date]").forEach(
                (element) => {
                    element.textContent = date.toLocaleDateString(
                        undefined,
                        {
                            weekday: "long",
                            year: "numeric",
                            month: "long",
                            day: "numeric"
                        }
                    );
                }
            );
        },

        /**
         * Initialize all shared dashboard features.
         */
        init() {
            this.initializeSidebar();
            this.initializeActiveNavigation();
            this.initializeSearch();
            this.initializeFilters();
            this.initializeRefresh();
            this.initializeDate();

            // Load backend data only when the relevant elements exist.
            if (document.querySelector("[data-stat]")) {
                this.loadStats();
            }

            if (document.querySelector("[data-recent-activity]")) {
                this.loadActivity();
            }

            if (document.querySelector("[data-notification-count]")) {
                this.loadNotificationCount();
            }

            console.log("Ethio Venture dashboard initialized.");
        }
    };

    window.EVDashboard = Dashboard;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            Dashboard.init();
        });
    } else {
        Dashboard.init();
    }

})();
