
/* =========================================================
   ETHIO VENTURE - AUTHENTICATION
   File: frontend/assets/js/auth.js

   Handles:
   - Login
   - General, startup and investor registration
   - Forgot password
   - Reset password
   - Password visibility
   - Logout

   Backend endpoints can be customized using:
   data-endpoint="/your/backend/route"
   ========================================================= */

(function () {
    "use strict";

    const Auth = {
        // Default backend endpoints.
        endpoints: {
            login: "/auth/login",
            register: "/auth/register",
            startupRegister: "/auth/register",
            investorRegister: "/auth/register",
            forgotPassword: "/auth/forgot-password",
            resetPassword: "/auth/reset-password",
            logout: "/auth/logout"
        },

        /**
         * Display a message inside a form.
         * Add this element to a form:
         * <div data-form-message></div>
         */
        showMessage(form, message, type = "error") {
            let messageBox = form.querySelector("[data-form-message]");

            if (!messageBox) {
                messageBox = document.createElement("div");
                messageBox.setAttribute("data-form-message", "");
                messageBox.setAttribute("role", "alert");
                form.prepend(messageBox);
            }

            messageBox.textContent = message;
            messageBox.className = `auth-message ${type}`;
            messageBox.style.display = "block";
        },

        clearMessage(form) {
            const messageBox = form.querySelector("[data-form-message]");

            if (messageBox) {
                messageBox.textContent = "";
                messageBox.style.display = "none";
            }
        },

        /**
         * Show an error under a particular field.
         * Optional HTML:
         * <small data-field-error="email"></small>
         */
        showFieldError(form, fieldName, message) {
            const errorBox = form.querySelector(
                `[data-field-error="${fieldName}"]`
            );

            const field = form.elements.namedItem(fieldName);

            if (errorBox) {
                errorBox.textContent = message;
            }

            if (field && field.classList) {
                field.classList.toggle("is-invalid", Boolean(message));
                field.setAttribute("aria-invalid", message ? "true" : "false");
            }
        },

        clearFieldErrors(form) {
            form.querySelectorAll("[data-field-error]").forEach((element) => {
                element.textContent = "";
            });

            form.querySelectorAll(".is-invalid").forEach((field) => {
                field.classList.remove("is-invalid");
                field.removeAttribute("aria-invalid");
            });
        },

        /**
         * Get normal form values.
         * Password confirmation is checked separately.
         */
        getFormData(form) {
            const formData = new FormData(form);
            const data = {};

            formData.forEach((value, key) => {
                if (key !== "confirmPassword" && key !== "confirm_password") {
                    data[key] = value;
                }
            });

            return data;
        },

        /**
         * Get a useful error message from the API response.
         */
        getErrorMessage(error) {
            if (error && error.message) {
                return error.message;
            }

            return "Something went wrong. Please try again.";
        },

        /**
         * Disable a submit button while a request is running.
         */
        setLoading(form, isLoading) {
            const button = form.querySelector(
                'button[type="submit"], input[type="submit"]'
            );

            if (!button) return;

            if (isLoading) {
                button.dataset.originalText =
                    button.tagName === "INPUT"
                        ? button.value
                        : button.textContent;

                button.disabled = true;

                if (button.tagName === "INPUT") {
                    button.value = "Please wait...";
                } else {
                    button.textContent = "Please wait...";
                }
            } else {
                button.disabled = false;

                if (button.dataset.originalText !== undefined) {
                    if (button.tagName === "INPUT") {
                        button.value = button.dataset.originalText;
                    } else {
                        button.textContent = button.dataset.originalText;
                    }

                    delete button.dataset.originalText;
                }
            }
        },

        /**
         * Send a request using api.js.
         */
        async request(endpoint, data) {
            if (!window.EVApi || typeof window.EVApi.post !== "function") {
                throw new Error(
                    "The API helper is not loaded. Check that api.js is included before auth.js."
                );
            }

            return await window.EVApi.post(endpoint, data);
        },

        /**
         * Save an authentication token if the backend returns one.
         */
        saveToken(response) {
            if (!window.EVApi || typeof window.EVApi.saveToken !== "function") {
                return;
            }

            const token =
                response?.token ||
                response?.access_token ||
                response?.data?.token ||
                response?.data?.access_token;

            if (token) {
                window.EVApi.saveToken(token);
            }
        },

        hasConfirmedAuthentication(response) {
            const data = response?.data;
            const user = response?.user || data?.user;
            const token =
                response?.token ||
                response?.access_token ||
                data?.token ||
                data?.access_token;

            return response?.success === true ||
                data?.success === true ||
                Boolean(token) ||
                Boolean(user && typeof user === "object");
        },

        /**
         * Redirect after successful authentication.
         */
        redirectAfterLogin(response, form) {
            const customRedirect = form.dataset.successRedirect;

            if (customRedirect) {
                window.location.href = customRedirect;
                return;
            }

            const role =
                response?.user?.role ||
                response?.data?.user?.role ||
                response?.role ||
                "";
            const verificationStatus =
                response?.user?.verification_status ||
                response?.data?.user?.verification_status ||
                "INCOMPLETE";

            if (
                (role === "startup" || role === "investor") &&
                verificationStatus !== "APPROVED"
            ) {
                window.location.href = window.EthioVenture.resolveFrontendPath(
                    `pages/${role}/verification.html`
                );
                return;
            }

            if (role === "investor") {
                window.location.href = window.EthioVenture.resolveFrontendPath(
                    "pages/investor/dashboard.html"
                );
            } else if (role === "startup") {
                window.location.href = window.EthioVenture.resolveFrontendPath(
                    "pages/startup/dashboard.html"
                );
            } else if (role === "admin") {
                window.location.href = window.EthioVenture.resolveFrontendPath(
                    "pages/admin/dashboard.html"
                );
            } else {
                window.location.href = window.EthioVenture.resolveFrontendPath(
                    "pages/profile/index.html"
                );
            }
        },

        /**
         * Validate that password and confirmation match.
         */
        validatePasswordConfirmation(form) {
            const password = form.querySelector(
                '[name="password"]'
            );

            const confirmation = form.querySelector(
                '[name="confirmPassword"], [name="confirm_password"]'
            );

            if (!password || !confirmation) {
                return true;
            }

            if (password.value !== confirmation.value) {
                this.showFieldError(
                    form,
                    confirmation.name,
                    "Passwords do not match."
                );

                confirmation.focus();
                return false;
            }

            this.showFieldError(form, confirmation.name, "");
            return true;
        },

        /**
         * Login form.
         * HTML selector: form[data-auth="login"]
         */
        async login(form) {
            this.clearMessage(form);
            this.clearFieldErrors(form);

            if (!form.reportValidity()) return;

            const email = form.elements.namedItem("email");
            const password = form.elements.namedItem("password");

            if (!email || !password) {
                this.showMessage(
                    form,
                    "The login form must contain email and password fields."
                );
                return;
            }

            const endpoint = form.dataset.endpoint || this.endpoints.login;

            this.setLoading(form, true);

            try {
                const response = await this.request(endpoint, {
                    email: email.value.trim(),
                    password: password.value
                });

                if (!this.hasConfirmedAuthentication(response)) {
                    throw new Error("The login service did not return an authenticated session.");
                }

                this.saveToken(response);

                this.showMessage(
                    form,
                    response?.message || "Login successful. Redirecting...",
                    "success"
                );

                this.redirectAfterLogin(response, form);
            } catch (error) {
                this.showMessage(
                    form,
                    this.getErrorMessage(error),
                    "error"
                );
            } finally {
                this.setLoading(form, false);
            }
        },

        /**
         * Registration forms.
         *
         * Selectors:
         * form[data-auth="register"]
         * form[data-auth="startup-register"]
         * form[data-auth="investor-register"]
         */
        async register(form) {
            this.clearMessage(form);
            this.clearFieldErrors(form);

            if (!form.reportValidity()) return;

            if (!this.validatePasswordConfirmation(form)) return;

            const formType = form.dataset.auth;

            let defaultEndpoint = this.endpoints.register;

            if (formType === "startup-register") {
                defaultEndpoint = this.endpoints.startupRegister;
            }

            if (formType === "investor-register") {
                defaultEndpoint = this.endpoints.investorRegister;
            }

            const endpoint = form.dataset.endpoint || defaultEndpoint;
            const data = this.getFormData(form);

            this.setLoading(form, true);

            try {
                const response = await this.request(endpoint, data);

                if (!this.hasConfirmedAuthentication(response)) {
                    throw new Error("The registration service did not confirm account creation.");
                }

                this.saveToken(response);

                this.showMessage(
                    form,
                    response?.message ||
                        "Your account has been created successfully.",
                    "success"
                );

                const redirect =
                    form.dataset.successRedirect ||
                    window.EthioVenture.resolveFrontendPath("pages/auth/login.html");

                window.location.href = redirect;
            } catch (error) {
                this.showMessage(
                    form,
                    this.getErrorMessage(error),
                    "error"
                );
            } finally {
                this.setLoading(form, false);
            }
        },

        /**
         * Forgot password form.
         * HTML selector: form[data-auth="forgot-password"]
         */
        async forgotPassword(form) {
            this.clearMessage(form);
            this.clearFieldErrors(form);

            if (!form.reportValidity()) return;

            const email = form.elements.namedItem("email");

            if (!email) {
                this.showMessage(
                    form,
                    "Please add an email field to this form."
                );
                return;
            }

            const endpoint =
                form.dataset.endpoint || this.endpoints.forgotPassword;

            this.setLoading(form, true);

            try {
                const response = await this.request(endpoint, {
                    email: email.value.trim()
                });

                this.showMessage(
                    form,
                    response?.message ||
                        "If this email is registered, password reset instructions will be sent.",
                    "success"
                );

                form.reset();
            } catch (error) {
                this.showMessage(
                    form,
                    this.getErrorMessage(error),
                    "error"
                );
            } finally {
                this.setLoading(form, false);
            }
        },

        /**
         * Reset password form.
         * HTML selector: form[data-auth="reset-password"]
         */
        async resetPassword(form) {
            this.clearMessage(form);
            this.clearFieldErrors(form);

            if (!form.reportValidity()) return;

            if (!this.validatePasswordConfirmation(form)) return;

            const password = form.elements.namedItem("password");

            if (!password) {
                this.showMessage(
                    form,
                    "Please add a password field to this form."
                );
                return;
            }

            const urlParams = new URLSearchParams(window.location.search);

            const tokenField = form.elements.namedItem("token");
            const token =
                tokenField?.value ||
                urlParams.get("token");

            if (!token) {
                this.showMessage(
                    form,
                    "The password reset token is missing or invalid."
                );
                return;
            }

            const endpoint =
                form.dataset.endpoint || this.endpoints.resetPassword;

            this.setLoading(form, true);

            try {
                const response = await this.request(endpoint, {
                    token: token,
                    password: password.value
                });

                this.showMessage(
                    form,
                    response?.message ||
                        "Your password has been reset successfully.",
                    "success"
                );

                form.reset();

                const redirect = form.dataset.successRedirect;

                if (redirect) {
                    window.location.href = redirect;
                }
            } catch (error) {
                this.showMessage(
                    form,
                    this.getErrorMessage(error),
                    "error"
                );
            } finally {
                this.setLoading(form, false);
            }
        },

        /**
         * Toggle password visibility.
         *
         * Example:
         * <button type="button" data-password-toggle="#password">
         *     Show
         * </button>
         */
        initializePasswordToggles() {
            document.addEventListener("click", (event) => {
                const button = event.target.closest("[data-password-toggle]");

                if (!button) return;

                const selector = button.dataset.passwordToggle;

                if (!selector) return;

                const passwordInput = document.querySelector(selector);

                if (!passwordInput) return;

                const isPassword = passwordInput.type === "password";

                passwordInput.type = isPassword ? "text" : "password";

                button.textContent = isPassword ? "Hide" : "Show";
                button.setAttribute(
                    "aria-label",
                    isPassword ? "Hide password" : "Show password"
                );
            });
        },

        /**
         * Logout current user.
         *
         * Add data-logout to a button or link.
         */
        async logout() {
            try {
                if (
                    window.EVApi &&
                    typeof window.EVApi.post === "function"
                ) {
                    await window.EVApi.post(this.endpoints.logout, {});
                }
            } catch (error) {
                // Clear the local session even if the logout request fails.
                console.warn("Logout request failed:", error);
            } finally {
                if (
                    window.EVApi &&
                    typeof window.EVApi.removeToken === "function"
                ) {
                    window.EVApi.removeToken();
                } else {
                    localStorage.removeItem("ev_token");
                    localStorage.removeItem("token");
                    localStorage.removeItem("access_token");
                }

                window.location.href = window.EthioVenture.resolveFrontendPath(
                    "pages/auth/login.html"
                );
            }
        },

        /**
         * Attach all authentication form events.
         */
        initializeForms() {
            document.addEventListener("submit", (event) => {
                const form = event.target;

                if (!(form instanceof HTMLFormElement)) return;

                const authType = form.dataset.auth;

                if (!authType) return;

                event.preventDefault();

                switch (authType) {
                    case "login":
                        this.login(form);
                        break;

                    case "register":
                    case "startup-register":
                    case "investor-register":
                        this.register(form);
                        break;

                    case "forgot-password":
                        this.forgotPassword(form);
                        break;

                    case "reset-password":
                        this.resetPassword(form);
                        break;

                    default:
                        break;
                }
            });
        },

        /**
         * Validate reset tokens before the user submits a new password.
         */
        async validateResetToken() {
            const form = document.querySelector(
                'form[data-auth="reset-password"]'
            );
            if (!form || !window.EVApi) return;

            const urlParams = new URLSearchParams(window.location.search);
            const tokenField = form.elements.namedItem("token");
            const token = tokenField?.value || urlParams.get("token");
            if (!token) {
                this.showMessage(
                    form,
                    "The password reset token is missing or invalid."
                );
                return;
            }

            try {
                await window.EVApi.get(
                    `/auth/reset-password/${encodeURIComponent(token)}`
                );
            } catch (error) {
                this.showMessage(
                    form,
                    error.message || "This password reset link is invalid or expired."
                );
                const submit = form.querySelector('button[type="submit"]');
                if (submit) submit.disabled = true;
            }
        },

        /**
         * Attach logout and password visibility events.
         */
        initializeActions() {
            document.addEventListener("click", (event) => {
                const logoutButton = event.target.closest("[data-logout]");

                if (!logoutButton) return;

                event.preventDefault();
                this.logout();
            });

            this.initializePasswordToggles();
        },

        /**
         * Start authentication functionality.
         */
        init() {
            this.initializeForms();
            this.initializeActions();
            this.validateResetToken();

            console.log("Ethio Venture authentication initialized.");
        }
    };

    window.EVAuth = Auth;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            Auth.init();
        });
    } else {
        Auth.init();
    }
})();
