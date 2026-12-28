
/* =========================================
   ETHIO VENTURE - API JAVASCRIPT
   ========================================= */

"use strict";

const frontendPath = window.location.pathname;
const frontendMarker = "/frontend/";
const frontendMarkerIndex = frontendPath.indexOf(frontendMarker);
const projectPath = frontendMarkerIndex >= 0
    ? frontendPath.slice(0, frontendMarkerIndex)
    : "";

const EVApi = {

    // Backend API base URL
    baseURL: `${projectPath}/backend/api`,

    // Default request headers
    defaultHeaders: {
        "Accept": "application/json"
    },

    csrfToken: null,

    async getCsrfToken() {
        if (this.csrfToken) {
            return this.csrfToken;
        }

        const response = await fetch(`${this.baseURL}/auth/csrf`, {
            method: "GET",
            headers: {
                "Accept": "application/json"
            },
            credentials: "same-origin"
        });

        const data = await response.json();
        if (!response.ok || !data.csrfToken) {
            throw new Error("Unable to initialize secure request handling.");
        }

        this.csrfToken = data.csrfToken;
        return this.csrfToken;
    },

    // Authentication token
    getToken() {
        return localStorage.getItem("ev_token");
    },

    // Build request headers
    getHeaders(customHeaders = {}) {
        const headers = {
            ...this.defaultHeaders,
            ...customHeaders
        };

        const token = this.getToken();

        if (token) {
            headers["Authorization"] = `Bearer ${token}`;
        }

        return headers;
    },

    // Main request handler
    async request(endpoint, options = {}) {

        const url = `${this.baseURL}${endpoint}`;
        const method = (options.method || "GET").toUpperCase();
        const headers = this.getHeaders(options.headers || {});

        if (["POST", "PUT", "PATCH", "DELETE"].includes(method)) {
            const csrfToken = await this.getCsrfToken();
            headers["X-CSRF-Token"] = csrfToken;
        }

        const config = {
            method,
            headers,
            credentials: "same-origin"
        };

        if (options.body !== undefined) {
            config.body = JSON.stringify(options.body);
            config.headers["Content-Type"] = "application/json";
        }

        try {

            const response = await fetch(url, config);

            const contentType = response.headers.get("content-type") || "";

            let data;

            if (contentType.includes("application/json")) {
                data = await response.json();
            } else {
                const text = await response.text();
                const looksLikeHtml = /<(?:!doctype|html|head|body)\b/i.test(text);

                data = {
                    message: looksLikeHtml
                        ? "The requested backend service is unavailable."
                        : (text || "Unexpected server response.")
                };
            }

            if (!response.ok) {
                const validationErrors = data.errors &&
                    typeof data.errors === "object"
                    ? Object.values(data.errors)[0]
                    : null;

                const error = new Error(
                    data.message ||
                    validationErrors ||
                    data.error ||
                    `Request failed (${response.status}).`
                );

                error.status = response.status;
                error.data = data;

                if (response.status === 403 && data.error &&
                    data.error.toLowerCase().includes("csrf")) {
                    this.csrfToken = null;
                }

                if (response.status === 401) {
                    this.handleUnauthorized();
                }

                throw error;
            }

            if (data.csrfToken) {
                this.csrfToken = data.csrfToken;
            }

            return data;

        } catch (error) {

            console.error("API Error:", error);

            if (!navigator.onLine) {
                throw new Error("No internet connection. Please check your network.");
            }

            throw error;
        }
    },

    // GET request
    get(endpoint, options = {}) {
        return this.request(endpoint, {
            ...options,
            method: "GET"
        });
    },

    // POST request
    post(endpoint, body = {}, options = {}) {
        return this.request(endpoint, {
            ...options,
            method: "POST",
            body
        });
    },

    // PUT request
    put(endpoint, body = {}, options = {}) {
        return this.request(endpoint, {
            ...options,
            method: "PUT",
            body
        });
    },

    // PATCH request
    patch(endpoint, body = {}, options = {}) {
        return this.request(endpoint, {
            ...options,
            method: "PATCH",
            body
        });
    },

    // DELETE request
    delete(endpoint, options = {}) {
        return this.request(endpoint, {
            ...options,
            method: "DELETE"
        });
    },

    // Upload files using FormData
    async upload(endpoint, formData, options = {}) {

        const headers = this.getHeaders(options.headers || {});
        headers["X-CSRF-Token"] = await this.getCsrfToken();

        // Browser must set multipart Content-Type and boundary.
        delete headers["Content-Type"];

        try {

            const response = await fetch(`${this.baseURL}${endpoint}`, {
                method: "POST",
                headers,
                body: formData,
                credentials: "same-origin"
            });

            const data = await response.json();

            if (!response.ok) {
                const validationErrors = data.errors &&
                    typeof data.errors === "object"
                    ? Object.values(data.errors)[0]
                    : null;
                const error = new Error(
                    data.message ||
                    validationErrors ||
                    data.error ||
                    `File upload failed (${response.status}).`
                );
                error.status = response.status;
                error.data = data;

                if (response.status === 401) {
                    this.handleUnauthorized();
                }

                throw error;
            }

            return data;

        } catch (error) {
            console.error("Upload Error:", error);
            throw error;
        }
    },

    // Save authentication token
    saveToken(token) {
        if (!token) return;

        localStorage.setItem("ev_token", token);
    },

    // Remove authentication token
    removeToken() {
        localStorage.removeItem("ev_token");
    },

    // Handle expired or invalid authentication
    handleUnauthorized() {
        this.removeToken();

        if (!window.location.pathname.includes("/auth/")) {
            const resolvedPath = frontendMarkerIndex >= 0
                ? `${projectPath}/frontend/pages/auth/login.html`
                : "/pages/auth/login.html";
            window.location.href = resolvedPath;
        }
    },

    // Check whether user is authenticated
    isAuthenticated() {
        return Boolean(this.getToken());
    },

    // Get current user
    async getCurrentUser() {
        return this.get("/auth/me");
    }

};

// Make API available globally
window.EVApi = EVApi;
