# Setup Guide

## Requirements

- PHP 8.1+
- MySQL 8+
- A modern web browser

## Setup

1. Import `backend/database/ethio_venture.sql`.
2. The base SQL already includes the 2026-12-24 profile and matching changes.
   Do not apply those migration files again after importing it.
3. Apply each remaining migration once, in this order:
   ```sh
   mysql -u <database-user> -p < backend/database/migrations/20261227_messaging_notifications.sql
   mysql -u <database-user> -p < backend/database/migrations/20261227_password_reset.sql
   ```
4. Copy `backend/.env.example` to `backend/.env` and set database values.
   Configure `FRONTEND_URL` to the browser-visible frontend URL.
5. Serve the project under one origin so session cookies and the API are
   same-origin. With XAMPP, place the project under `htdocs`, start Apache and
   MySQL, and open
   `http://localhost/Ethio%20Venture/frontend/index.html`.

The demo seeder requires the messaging migration and checks its schema
prerequisites before writing records. It is CLI-only and must be run only in
local, development, or testing environments.

When SMTP is not configured, password-reset links are written under the
current user's local application-data directory (or the system temporary
directory), outside the backend document root.
