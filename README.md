# Ethio Venture

Ethio Venture is a startup-investor matching platform for discovering opportunities, managing funding requests, messaging, documents, analytics, and administration.

## Structure

- `frontend/` — HTML, CSS, JavaScript interface
- `backend/` — PHP API and application modules
- `docs/` — project documentation

## Quick start

1. Import `backend/database/ethio_venture.sql` into MySQL.
2. The base schema already contains the 2026-12-24 profile and matching
   migrations. Apply `20261227_messaging_notifications.sql`, then
   `20261227_password_reset.sql`, once each.
3. Copy `backend/.env.example` to `backend/.env`, set database credentials,
   and configure `FRONTEND_URL` for the URL where the frontend is served.
4. Serve the project under one origin so the browser can use the session-based
   API. With XAMPP, start Apache and MySQL and open
   `http://localhost/Ethio%20Venture/frontend/index.html`.

See `docs/setup-guide.md` for details.
