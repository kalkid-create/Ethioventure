
/* =========================================================
   ETHIO VENTURE - MESSAGING
   File: frontend/assets/js/messaging.js

   Handles:
   - Conversations
   - Sending messages
   - Message history
   - Unread messages
   - Conversation search
   ========================================================= */

(function () {
    "use strict";

    const Messaging = {

        endpoints: {
            conversations: "/conversations",
            messages: "/conversations",
            send: "/messages",
            markRead: "/conversations"
        },

        currentConversationId: null,
        currentUserId: null,
        conversations: [],
        messages: [],
        isLoading: false,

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
                "[data-messaging-message]"
            );

            if (!box) {
                box = document.createElement("div");
                box.setAttribute("data-messaging-message", "");
                document.body.appendChild(box);
            }

            box.textContent = message;
            box.className = `messaging-message ${type}`;
        },

        /**
         * Format a message timestamp.
         */
        formatTime(value) {
            if (!value) return "";

            const date = new Date(value);

            if (Number.isNaN(date.getTime())) return "";

            return date.toLocaleTimeString([], {
                hour: "2-digit",
                minute: "2-digit"
            });
        },

        /**
         * Format conversation date.
         */
        formatDate(value) {
            if (!value) return "";

            const date = new Date(value);

            if (Number.isNaN(date.getTime())) return "";

            return date.toLocaleDateString();
        },

        /**
         * Load all conversations.
         *
         * HTML:
         * <div data-conversation-list></div>
         */
        async loadConversations() {
            if (!window.EVApi) return;

            const container = document.querySelector(
                "[data-conversation-list]"
            );

            if (!container) return;

            try {
                const response = await window.EVApi.get(
                    this.endpoints.conversations
                );

                const conversations =
                    response?.items ||
                    response?.data?.items ||
                    response?.conversations ||
                    response?.data?.conversations ||
                    response?.data ||
                    [];

                if (!Array.isArray(conversations)) {
                    throw new Error("The conversations service returned an invalid response.");
                }

                this.conversations = conversations;

                this.displayConversations(
                    conversations,
                    container
                );
                container.setAttribute("aria-busy", "false");
            } catch (error) {
                console.error("Conversation loading error:", error);

                container.textContent =
                    "Unable to load conversations.";
                container.setAttribute("aria-busy", "false");
            }
        },

        /**
         * Display conversation list.
         */
        displayConversations(conversations, container) {
            container.replaceChildren();

            if (conversations.length === 0) {
                container.textContent =
                    "No conversations yet.";
                return;
            }

            conversations.forEach((conversation) => {
                const item = document.createElement("button");
                item.type = "button";
                item.className = "conversation-item";
                item.dataset.conversationId =
                    conversation.id ?? "";

                if (
                    String(conversation.id) ===
                    String(this.currentConversationId)
                ) {
                    item.classList.add("active");
                }

                const name = document.createElement("strong");
                name.textContent =
                    (
                        this.currentUserId !== null &&
                        Number(conversation.startup_user_id) === Number(this.currentUserId)
                    )
                        ? (conversation.investor_name || "Investor")
                        : (
                            this.currentUserId !== null &&
                            Number(conversation.investor_user_id) === Number(this.currentUserId)
                        )
                            ? (conversation.startup_name || "Startup")
                            : (
                                conversation.name ||
                                conversation.other_user_name ||
                                conversation.participant_name ||
                                "User"
                            );

                const preview = document.createElement("p");
                preview.textContent =
                    conversation.last_message ||
                    "Start a conversation";

                const time = document.createElement("small");
                time.textContent = this.formatTime(
                    conversation.updated_at
                );

                item.append(name, preview, time);

                const unread = Number(
                    conversation.unread_count || 0
                );

                if (unread > 0) {
                    const badge = document.createElement("span");
                    badge.className = "unread-badge";
                    badge.textContent = unread;
                    item.appendChild(badge);
                }

                container.appendChild(item);
            });
        },

        /**
         * Open a conversation.
         */
        async openConversation(conversationId) {
            if (!window.EVApi || !conversationId) return;

            this.currentConversationId = conversationId;

            const container = document.querySelector(
                "[data-message-list]"
            );

            if (container) {
                container.textContent = "Loading messages...";
                container.setAttribute("aria-busy", "true");
            }

            try {
                const endpoint =
                    `${this.endpoints.messages}/${encodeURIComponent(conversationId)}/messages`;

                const response = await window.EVApi.get(endpoint);

                const messages =
                    response?.items ||
                    response?.data?.items ||
                    response?.messages ||
                    response?.data?.messages ||
                    response?.data ||
                    [];

                if (!Array.isArray(messages)) {
                    throw new Error("The messages service returned an invalid response.");
                }

                this.messages = messages;

                this.displayMessages(messages);
                await this.markAsRead(conversationId);
                if (container) container.setAttribute("aria-busy", "false");

                const conversationList = document.querySelector(
                    "[data-conversation-list]"
                );
                if (conversationList) {
                    this.displayConversations(
                        this.conversations,
                        conversationList
                    );
                }
            } catch (error) {
                console.error("Message loading error:", error);

                if (container) {
                    container.textContent =
                        "Unable to load messages.";
                    container.setAttribute("aria-busy", "false");
                }
            }
        },

        /**
         * Display message history.
         */
        displayMessages(messages) {
            const container = document.querySelector(
                "[data-message-list]"
            );

            if (!container) return;

            container.replaceChildren();

            if (messages.length === 0) {
                container.textContent =
                    "No messages in this conversation yet.";
                return;
            }

            messages.forEach((message) => {
                const item = document.createElement("div");

                const isMine = Boolean(
                    message.is_mine ||
                    message.is_sender ||
                    (
                        this.currentUserId !== null &&
                        Number(message.sender_id) === Number(this.currentUserId)
                    )
                );

                item.className = isMine
                    ? "message-item sent"
                    : "message-item received";

                const content = document.createElement("p");
                content.textContent =
                    message.body ||
                    message.content ||
                    message.message ||
                    "";

                const time = document.createElement("small");
                time.textContent = this.formatTime(
                    message.created_at
                );

                item.append(content, time);
                container.appendChild(item);
            });

            container.scrollTop = container.scrollHeight;
        },

        /**
         * Send a message.
         *
         * HTML:
         * <form data-send-message>
         *   <textarea name="message"></textarea>
         * </form>
         */
        async sendMessage(form) {
            if (!window.EVApi) {
                this.showMessage("API helper is not available.", "error");
                return;
            }

            if (!this.currentConversationId) {
                this.showMessage(
                    "Please select a conversation first.",
                    "error"
                );
                return;
            }

            const messageField = form.elements.namedItem("message");

            if (!messageField) return;

            const content = messageField.value.trim();

            if (!content) {
                messageField.focus();
                return;
            }

            const button = form.querySelector(
                'button[type="submit"]'
            );

            if (button) button.disabled = true;

            try {
                const response = await window.EVApi.post(
                    this.endpoints.send,
                    {
                        conversation_id: this.currentConversationId,
                        body: content
                    }
                );

                const newMessage =
                    response?.item ||
                    response?.data?.item ||
                    (typeof response?.message === "object" ? response.message : null) ||
                    (typeof response?.data?.message === "object" ? response.data.message : null);

                if (!newMessage || typeof newMessage !== "object") {
                    throw new Error("The messaging service did not return a saved message record.");
                }

                messageField.value = "";
                this.messages.push(newMessage);
                this.displayMessages(this.messages);
                await this.loadConversations();
            } catch (error) {
                this.showMessage(
                    error.message || "Unable to send message.",
                    "error"
                );
            } finally {
                if (button) button.disabled = false;
            }
        },

        /**
         * Mark a conversation as read.
         */
        async markAsRead(conversationId) {
            if (!window.EVApi || !conversationId) return;

            try {
                await window.EVApi.post(
                    `${this.endpoints.markRead}/${encodeURIComponent(conversationId)}/read`,
                    {}
                );
            } catch (error) {
                console.error("Mark as read error:", error);
            }
        },

        /**
         * Search conversations.
         *
         * HTML:
         * <input data-conversation-search>
         */
        initializeSearch() {
            document.addEventListener("input", (event) => {
                const input = event.target.closest(
                    "[data-conversation-search]"
                );

                if (!input) return;

                const term = input.value.toLowerCase().trim();

                const filtered = this.conversations.filter(
                    (conversation) => {
                        const name = (
                            conversation.name ||
                            conversation.other_user_name ||
                            conversation.participant_name ||
                            ""
                        ).toLowerCase();

                        const message = (
                            conversation.last_message || ""
                        ).toLowerCase();

                        return (
                            name.includes(term) ||
                            message.includes(term)
                        );
                    }
                );

                const container = document.querySelector(
                    "[data-conversation-list]"
                );

                if (container) {
                    this.displayConversations(filtered, container);
                }
            });
        },

        /**
         * Connect conversation clicks.
         */
        initializeConversationActions() {
            document.addEventListener("click", (event) => {
                const item = event.target.closest(
                    "[data-conversation-id]"
                );

                if (!item) return;

                const conversationId =
                    item.dataset.conversationId;

                this.openConversation(conversationId);
            });
        },

        /**
         * Connect message form.
         */
        initializeMessageForm() {
            document.addEventListener("submit", (event) => {
                const form = event.target;

                if (!(form instanceof HTMLFormElement)) return;

                if (!form.matches("[data-send-message]")) return;

                event.preventDefault();
                this.sendMessage(form);
            });
        },

        /**
         * Refresh current conversation.
         */
        initializeRefresh() {
            document.addEventListener("click", (event) => {
                const button = event.target.closest(
                    "[data-refresh-messages]"
                );

                if (!button) return;

                event.preventDefault();

                if (this.currentConversationId) {
                    this.openConversation(
                        this.currentConversationId
                    );
                } else {
                    this.loadConversations();
                }
            });
        },

        /**
         * Initialize messaging.
         */
        init() {
            this.initializeSearch();
            this.initializeConversationActions();
            this.initializeMessageForm();
            this.initializeRefresh();

            if (window.EVApi && typeof window.EVApi.getCurrentUser === "function") {
                window.EVApi.getCurrentUser()
                    .then((response) => {
                        const user = response?.user || response?.data?.user || response?.data;
                        if (user && user.id) {
                            this.currentUserId = Number(user.id);
                            this.loadConversations();
                        }
                    })
                    .catch(() => {});
            }

            if (document.querySelector("[data-conversation-list]")) {
                this.loadConversations();
            }

            const params = new URLSearchParams(
                window.location.search
            );

            const conversationId =
                params.get("conversation");

            if (conversationId) {
                this.openConversation(conversationId);
            }

            console.log("Ethio Venture messaging initialized.");
        }
    };

    window.EVMessaging = Messaging;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            Messaging.init();
        });
    } else {
        Messaging.init();
    }

})();
