# Ethio Venture

Ethio Venture is a startup-investor matching platform for discovering opportunities, managing funding requests, messaging, documents, analytics, and administration.

## Structure

- `frontend/` — HTML, CSS, JavaScript interface
- `backend/` — PHP API and application modules
- `docs/` — project documentation

## Quick start

1. Import `backend/database/ethio_venture.sql` into MySQL.
2. Copy `backend/.env.example` to `backend/.env` and update database credentials.
3. Run a PHP server:
   ```bash
   cd backend
   php -S localhost:8080
   ```
4. Open `frontend/index.html`, or serve `frontend/` with an HTTP server.

See `docs/setup-guide.md` for details.
