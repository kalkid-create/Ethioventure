
/* =========================================================
   ETHIO VENTURE - NOTIFICATIONS
   File: frontend/assets/js/notifications.js

   Handles:
   - Loading notifications
   - Displaying notifications
   - Marking notifications as read
   - Marking all as read
   - Deleting notifications
   - Filtering notifications
   ========================================================= */

(function () {
    "use strict";

    const Notifications = {

        endpoints: {
            list: "/notifications",
            markRead: "/notifications/read",
            markAllRead: "/notifications/read-all",
            delete: "/notifications"
        },

        items: [],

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
                "[data-notification-message]"
            );

            if (!box) {
                box = document.createElement("div");
                box.setAttribute("data-notification-message", "");
                document.body.appendChild(box);
            }

            box.textContent = message;
            box.className = `notification-message ${type}`;
        },

        /**
         * Format notification date.
         */
        formatDate(value) {
            if (!value) return "";

            const date = new Date(value);

            if (Number.isNaN(date.getTime())) return "";

            return date.toLocaleString(undefined, {
                dateStyle: "medium",
                timeStyle: "short"
            });
        },

        /**
         * Load notifications from backend.
         *
         * HTML:
         * <div data-notification-list></div>
         */
        async load() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-notification-list]"
            );

            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.list
                );

                const items =
                    response?.items ||
                    response?.data?.items ||
                    response?.notifications ||
                    response?.data?.notifications ||
                    response?.data ||
                    [];

                if (!Array.isArray(items)) {
                    throw new Error("The notification service returned an invalid response.");
                }

                this.items = items;

                this.display(items, container);
                this.updateUnreadCount(items);
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Notification loading error:", error);

                container.textContent =
                    "Unable to load notifications.";
                container.setAttribute("aria-busy", "false");
            }
        },

        /**
         * Display notification records safely.
         */
        display(items, container) {
            container.replaceChildren();

            if (items.length === 0) {
                const empty = document.createElement("p");
                empty.textContent = "You have no notifications.";
                container.appendChild(empty);
                return;
            }

            items.forEach((notification) => {
                const card = document.createElement("article");

                const isRead = Boolean(
                    notification.is_read ||
                    notification.read_at
                );

                card.className = isRead
                    ? "notification-card read"
                    : "notification-card unread";

                card.dataset.notificationItem =
                    notification.id ?? "";

                const title = document.createElement("h3");
                title.textContent =
                    notification.title || "Notification";

                const message = document.createElement("p");
                message.textContent =
                    notification.message ||
                    notification.description ||
                    "";

                const date = document.createElement("small");
                date.textContent = this.formatDate(
                    notification.created_at
                );

                const actions = document.createElement("div");
                actions.className = "notification-actions";

                if (!isRead) {
                    const readButton = document.createElement("button");
                    readButton.type = "button";
                    readButton.textContent = "Mark as read";
                    readButton.dataset.markNotificationRead =
                        notification.id ?? "";

                    actions.appendChild(readButton);
                }

                const deleteButton = document.createElement("button");
                deleteButton.type = "button";
                deleteButton.textContent = "Delete";
                deleteButton.dataset.deleteNotification =
                    notification.id ?? "";

                actions.appendChild(deleteButton);

                card.append(title, message, date, actions);

                container.appendChild(card);
            });
        },

        /**
         * Update unread notification counters.
         */
        updateUnreadCount(items = this.items) {
            const unreadCount = items.filter((item) => {
                return !item.is_read && !item.read_at;
            }).length;

            document.querySelectorAll(
                "[data-notification-count]"
            ).forEach((element) => {
                element.textContent = unreadCount;
                element.hidden = unreadCount === 0;
            });

            document.querySelectorAll(
                "[data-unread-notifications]"
            ).forEach((element) => {
                element.textContent = unreadCount;
            });
        },

        /**
         * Mark one notification as read.
         */
        async markAsRead(id) {
            if (!window.EVApi || !id) return;

            try {
                await window.EVApi.post(
                    this.endpoints.markRead,
                    {
                        notification_id: id
                    }
                );

                const item = this.items.find(
                    (notification) =>
                        String(notification.id) === String(id)
                );

                if (item) {
                    item.is_read = true;
                }

                this.refreshDisplay();

                this.showMessage("Notification marked as read.");
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to update notification.",
                    "error"
                );
            }
        },

        /**
         * Mark all notifications as read.
         */
        async markAllAsRead() {
            if (!window.EVApi) return;

            try {
                await window.EVApi.post(
                    this.endpoints.markAllRead,
                    {}
                );

                this.items.forEach((item) => {
                    item.is_read = true;
                });

                this.refreshDisplay();

                this.showMessage("All notifications marked as read.");
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to update notifications.",
                    "error"
                );
            }
        },

        /**
         * Delete a notification.
         */
        async deleteNotification(id) {
            if (!window.EVApi || !id) return;

            try {
                await window.EVApi.delete(
                    `${this.endpoints.delete}/${encodeURIComponent(id)}`
                );

                this.items = this.items.filter(
                    (item) => String(item.id) !== String(id)
                );

                this.refreshDisplay();

                this.showMessage("Notification deleted.");
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to delete notification.",
                    "error"
                );
            }
        },

        /**
         * Re-render notifications and counters.
         */
        refreshDisplay() {
            const container = document.querySelector(
                "[data-notification-list]"
            );

            if (container) {
                this.display(this.items, container);
            }

            this.updateUnreadCount(this.items);
        },

        /**
         * Filter notifications.
         *
         * HTML:
         * <select data-notification-filter>
         *   <option value="all">All</option>
         *   <option value="unread">Unread</option>
         *   <option value="read">Read</option>
         * </select>
         */
        initializeFilters() {
            document.addEventListener("change", (event) => {
                const filter = event.target.closest(
                    "[data-notification-filter]"
                );

                if (!filter) return;

                const value = filter.value;

                let filtered = this.items;

                if (value === "unread") {
                    filtered = this.items.filter(
                        (item) => !item.is_read && !item.read_at
                    );
                } else if (value === "read") {
                    filtered = this.items.filter(
                        (item) => item.is_read || item.read_at
                    );
                }

                const container = document.querySelector(
                    "[data-notification-list]"
                );

                if (container) {
                    this.display(filtered, container);
                }
            });
        },

        /**
         * Connect notification action buttons.
         */
        initializeActions() {
            document.addEventListener("click", (event) => {
                const readButton = event.target.closest(
                    "[data-mark-notification-read]"
                );

                if (readButton) {
                    event.preventDefault();

                    this.markAsRead(
                        readButton.dataset.markNotificationRead
                    );

                    return;
                }

                const deleteButton = event.target.closest(
                    "[data-delete-notification]"
                );

                if (deleteButton) {
                    event.preventDefault();

                    const id =
                        deleteButton.dataset.deleteNotification;

                    if (window.confirm(
                        "Are you sure you want to delete this notification?"
                    )) {
                        this.deleteNotification(id);
                    }

                    return;
                }

                const markAllButton = event.target.closest(
                    "[data-mark-all-read]"
                );

                if (markAllButton) {
                    event.preventDefault();
                    this.markAllAsRead();
                }

                const refreshButton = event.target.closest(
                    "[data-refresh-notifications]"
                );

                if (refreshButton) {
                    event.preventDefault();
                    this.load();
                }
            });
        },

        /**
         * Initialize notifications.
         */
        init() {
            this.initializeFilters();
            this.initializeActions();

            if (document.querySelector("[data-notification-list]")) {
                this.load();
            }

            console.log("Ethio Venture notifications initialized.");
        }
    };

    window.EVNotifications = Notifications;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            Notifications.init();
        });
    } else {
        Notifications.init();
    }

})();
