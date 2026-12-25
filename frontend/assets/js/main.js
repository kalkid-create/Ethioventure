
/* =========================================
   ETHIO VENTURE - MAIN JAVASCRIPT
   ========================================= */

"use strict";

/* Global application configuration */
const EthioVenture = {
    appName: "Ethio Venture",
    version: "1.0.0",

    config: {
        apiBaseUrl: "/backend/api",
        debug: true
    },

    currentUser: null,

    init() {
        console.log(`${this.appName} v${this.version} initialized.`);

        this.initializeGlobalEvents();
        this.initializeTooltips();
        this.initializeDropdowns();
        this.initializeAlerts();
        this.updateCurrentYear();
    },

    /* Global event listeners */
    initializeGlobalEvents() {
        document.addEventListener("DOMContentLoaded", () => {
            this.initializePage();
        });

        document.addEventListener("click", (event) => {
            const closeButton = event.target.closest("[data-dismiss-alert]");

            if (closeButton) {
                const alert = closeButton.closest(".alert, .auth-alert");

                if (alert) {
                    alert.remove();
                }
            }
        });
    },

    /* Initialize page components */
    initializePage() {
        this.initializeDropdowns();
        this.initializeAlerts();
        this.initializeTooltips();
        this.updateCurrentYear();

        document.dispatchEvent(
            new CustomEvent("ethioVentureReady")
        );
    },

    /* Dropdown functionality */
    initializeDropdowns() {
        const dropdownButtons = document.querySelectorAll(
            "[data-dropdown-toggle]"
        );

        dropdownButtons.forEach((button) => {
            if (button.dataset.initialized === "true") return;

            button.dataset.initialized = "true";

            button.addEventListener("click", (event) => {
                event.stopPropagation();

                const targetId = button.dataset.dropdownToggle;
                const dropdown = document.getElementById(targetId);

                if (!dropdown) return;

                const isOpen = dropdown.classList.contains("show");

                document.querySelectorAll(".dropdown-menu.show").forEach((menu) => {
                    menu.classList.remove("show");
                });

                if (!isOpen) {
                    dropdown.classList.add("show");
                }
            });
        });

        document.addEventListener("click", (event) => {
            if (!event.target.closest(".dropdown")) {
                document.querySelectorAll(".dropdown-menu.show").forEach((menu) => {
                    menu.classList.remove("show");
                });
            }
        });
    },

    /* Tooltip functionality */
    initializeTooltips() {
        const tooltipElements = document.querySelectorAll("[data-tooltip]");

        tooltipElements.forEach((element) => {
            element.setAttribute(
                "title",
                element.dataset.tooltip
            );
        });
    },

    /* Initialize dismissible alerts */
    initializeAlerts() {
        const alerts = document.querySelectorAll("[data-auto-dismiss]");

        alerts.forEach((alert) => {
            if (alert.dataset.initialized === "true") return;

            alert.dataset.initialized = "true";

            const duration = Number(alert.dataset.autoDismiss) || 5000;

            window.setTimeout(() => {
                if (alert.isConnected) {
                    alert.remove();
                }
            }, duration);
        });
    },

    /* Update footer copyright year */
    updateCurrentYear() {
        document.querySelectorAll("[data-current-year]").forEach((element) => {
            element.textContent = new Date().getFullYear();
        });
    },

    /* Show a notification message */
    showToast(message, type = "success", duration = 3500) {
        let container = document.getElementById("toast-container");

        if (!container) {
            container = document.createElement("div");
            container.id = "toast-container";
            container.className = "toast-container";

            container.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 99999;
                display: flex;
                flex-direction: column;
                gap: 10px;
                max-width: 350px;
            `;

            document.body.appendChild(container);
        }

        const toast = document.createElement("div");

        const colors = {
            success: "#079665",
            error: "#dc3545",
            warning: "#d99a16",
            info: "#2463a6"
        };

        toast.style.cssText = `
            padding: 14px 18px;
            border-radius: 10px;
            color: white;
            background: ${colors[type] || colors.info};
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
            font-size: 13px;
            line-height: 1.5;
            animation: toastSlideIn 0.25s ease;
        `;

        toast.textContent = message;

        container.appendChild(toast);

        window.setTimeout(() => {
            toast.style.opacity = "0";
            toast.style.transform = "translateX(15px)";
            toast.style.transition = "0.3s ease";

            window.setTimeout(() => toast.remove(), 300);
        }, duration);
    },

    /* Format currency */
    formatCurrency(amount, currency = "ETB") {
        const number = Number(amount);

        if (!Number.isFinite(number)) return "—";

        return new Intl.NumberFormat("en-US", {
            style: "currency",
            currency: currency,
            maximumFractionDigits: 2
        }).format(number);
    },

    /* Format date */
    formatDate(date, options = {}) {
        const parsedDate = new Date(date);

        if (Number.isNaN(parsedDate.getTime())) {
            return "Invalid date";
        }

        return new Intl.DateTimeFormat("en-GB", {
            day: "2-digit",
            month: "short",
            year: "numeric",
            ...options
        }).format(parsedDate);
    },

    /* Resolve frontend routes in both deployed and static-preview layouts */
    resolveFrontendPath(path) {
        if (!path) return "";

        const normalizedPath = String(path).replace(/^\/+/, "");
        const pathname = window.location.pathname.replace(/\\/g, "/");

        const frontendIndex = pathname.indexOf("/frontend/");
        if (frontendIndex >= 0) {
            const projectPath = pathname.slice(0, frontendIndex);
            return `${projectPath}/frontend/${normalizedPath}`;
        }

        if (normalizedPath.startsWith("frontend/")) {
            return `/${normalizedPath}`;
        }

        return `/${normalizedPath}`;
    },

    /* Capitalize text */
    capitalize(text) {
        if (!text) return "";

        return String(text)
            .charAt(0)
            .toUpperCase() + String(text).slice(1);
    },

    /* Safely get an element */
    getElement(selector, parent = document) {
        return parent.querySelector(selector);
    },

    /* Safely get multiple elements */
    getElements(selector, parent = document) {
        return Array.from(parent.querySelectorAll(selector));
    },

    /* Check whether a value is empty */
    isEmpty(value) {
        return (
            value === null ||
            value === undefined ||
            String(value).trim() === ""
        );
    }
};

/* Add toast animation */
const toastAnimation = document.createElement("style");

toastAnimation.textContent = `
    @keyframes toastSlideIn {
        from {
            opacity: 0;
            transform: translateX(15px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
`;

document.head.appendChild(toastAnimation);

/* Initialize application */
EthioVenture.initializeGlobalEvents();

/* Make utilities available to other scripts */
window.EthioVenture = EthioVenture;
