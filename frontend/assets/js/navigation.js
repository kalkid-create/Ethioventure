
/* =========================================
   ETHIO VENTURE - NAVIGATION JAVASCRIPT
   ========================================= */

"use strict";

const EVNavigation = {

    init() {
        this.initializeSidebar();
        this.initializeMobileMenu();
        this.initializeActiveLinks();
        this.initializeDropdowns();
        this.initializeOutsideClick();
    },

    /* Sidebar toggle */
    initializeSidebar() {
        const sidebar = document.querySelector(".sidebar");
        const toggleButtons = document.querySelectorAll(
            ".menu-toggle, [data-sidebar-toggle]"
        );

        if (!sidebar) return;

        toggleButtons.forEach((button) => {
            button.setAttribute(
                "aria-expanded",
                String(sidebar.classList.contains("active"))
            );

            button.addEventListener("click", () => {
                const isOpen = sidebar.classList.toggle("active");
                button.setAttribute("aria-expanded", String(isOpen));

                document.body.classList.toggle(
                    "sidebar-open",
                    isOpen
                );
            });
        });
    },

    /* Mobile navigation */
    initializeMobileMenu() {
        const navbarToggle = document.querySelector(
            ".navbar-toggle"
        );

        const navbarMenu = document.querySelector(
            ".navbar-menu"
        );

        if (!navbarToggle || !navbarMenu) return;

        navbarToggle.addEventListener("click", () => {
            const isOpen = navbarMenu.classList.toggle("active");

            navbarToggle.classList.toggle("active", isOpen);

            navbarToggle.setAttribute(
                "aria-expanded",
                String(isOpen)
            );
        });
    },

    /* Automatically highlight current page */
    initializeActiveLinks() {
        const currentPath = window.location.pathname;

        const links = document.querySelectorAll(
            ".sidebar .nav-link, .navbar-link"
        );

        links.forEach((link) => {
            const href = link.getAttribute("href");

            if (!href || href === "#") return;

            try {
                const linkUrl = new URL(
                    href,
                    window.location.href
                );

                const currentHash = window.location.hash || "#home";
                const isCurrentPage =
                    linkUrl.pathname === currentPath &&
                    (!linkUrl.hash || linkUrl.hash === currentHash);

                link.classList.toggle("active", isCurrentPage);

                if (isCurrentPage) {
                    link.setAttribute("aria-current", "page");
                } else {
                    link.removeAttribute("aria-current");
                }

            } catch (error) {
                console.warn("Invalid navigation link:", href);
            }
        });
    },

    /* Sidebar submenu dropdowns */
    initializeDropdowns() {
        const dropdownButtons = document.querySelectorAll(
            "[data-nav-dropdown]"
        );

        dropdownButtons.forEach((button) => {
            button.addEventListener("click", (event) => {
                event.preventDefault();

                const targetId = button.dataset.navDropdown;
                const submenu = document.getElementById(targetId);

                if (!submenu) return;

                const isOpen = submenu.classList.contains("show");

                submenu.classList.toggle("show", !isOpen);

                button.classList.toggle("active", !isOpen);

                button.setAttribute(
                    "aria-expanded",
                    String(!isOpen)
                );
            });
        });
    },

    /* Close mobile menus when clicking outside */
    initializeOutsideClick() {
        document.addEventListener("click", (event) => {
            const sidebar = document.querySelector(".sidebar");
            const sidebarToggle = event.target.closest(
                ".menu-toggle, [data-sidebar-toggle]"
            );

            if (
                sidebar &&
                window.innerWidth <= 768 &&
                !sidebar.contains(event.target) &&
                !sidebarToggle
            ) {
                sidebar.classList.remove("active");
                document.body.classList.remove("sidebar-open");
                document.querySelectorAll(
                    ".menu-toggle, [data-sidebar-toggle]"
                ).forEach((button) => {
                    button.setAttribute("aria-expanded", "false");
                });
            }

            const navbarMenu = document.querySelector(".navbar-menu");
            const navbarToggle = document.querySelector(".navbar-toggle");

            if (
                navbarMenu &&
                navbarToggle &&
                !navbarMenu.contains(event.target) &&
                !navbarToggle.contains(event.target)
            ) {
                navbarMenu.classList.remove("active");
                navbarToggle.classList.remove("active");
                navbarToggle.setAttribute("aria-expanded", "false");
            }
        });
    },

    /* Navigate to a page */
    navigateTo(url) {
        if (!url) return;

        window.location.href = url;
    },

    /* Close sidebar manually */
    closeSidebar() {
        const sidebar = document.querySelector(".sidebar");

        if (sidebar) {
            sidebar.classList.remove("active");
        }

        document.body.classList.remove("sidebar-open");
    }

};

/* Initialize navigation when page is ready */
if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => {
        EVNavigation.init();
    });
} else {
    EVNavigation.init();
}

/* Make navigation available globally */
window.EVNavigation = EVNavigation;
