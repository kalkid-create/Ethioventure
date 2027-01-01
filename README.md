# Ethio Venture

Ethio Venture is a local-development platform for startup and investor
profiles, compatibility matching, connection requests, messaging, notifications,
funding requests, investments, private documents, analytics, and administration.
It uses PHP, MySQL/MariaDB, HTML, CSS, and vanilla JavaScript.

## Requirements

- Windows with XAMPP (Apache, PHP 8.1+, and MySQL/MariaDB)
- PHP extensions `pdo_mysql`, `mbstring`, and `fileinfo` enabled in XAMPP
- A modern browser

No Node.js build step or external package installation is required.

## Download and install

1. Download and extract the GitHub ZIP into a short folder path under XAMPP,
   for example `C:\xampp\htdocs\EthioVenture`. Keep the `frontend`, `backend`,
   and `docs` folders together.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Visit `http://localhost/phpmyadmin/`. Create a **new empty database** named
   `ethio_venture_local` with the `utf8mb4_unicode_ci` collation. Do not select
   or import into a database that contains existing data.
4. Select `ethio_venture_local` in phpMyAdmin and import these two files, in
   order:
   - `backend/database/ethio_venture.sql` — complete schema for a fresh install,
     including profile, matching, connection, messaging, notifications, and
     password-reset tables.
   - `backend/database/demo_data.sql` — synthetic local demo accounts and
     interconnected sample business records.
5. Copy `backend/.env.example` to `backend/.env`. Configure `DB_HOST`,
   `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` for your local
   MySQL account. The example uses XAMPP's common `root`/blank-password
   defaults and the isolated `ethio_venture_local` database; change these if
   your local setup differs.
6. Set `FRONTEND_URL` in `backend/.env` to the frontend URL matching the
   extracted folder. For the example folder above, use
   `http://localhost/EthioVenture/frontend`. The API route detects the project
   folder automatically.
7. Open `http://localhost/EthioVenture/frontend/` in your browser and sign in
   with one of the demo accounts below.

The application expects the frontend and backend to be served by the same
Apache origin so that session cookies and CSRF protection work. The sample
documents are included under `backend/storage/documents/`; document downloads
go through authenticated API endpoints and the storage directory denies direct
web access.

### Optional command-line SQL import

From a Windows Command Prompt in the project directory, create the database
once and import the selected database's schema and fixtures:

```bat
C:\xampp\mysql\bin\mysql.exe -u root -p -e "CREATE DATABASE ethio_venture_local CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" && C:\xampp\mysql\bin\mysql.exe -u root -p ethio_venture_local < backend\database\ethio_venture.sql && C:\xampp\mysql\bin\mysql.exe -u root -p ethio_venture_local < backend\database\demo_data.sql
```

Omit `-p` only if your local MySQL account has no password. Use a new database
name if `ethio_venture_local` already exists; neither SQL import file selects,
drops, or creates a database.

## Local demo accounts

All of these synthetic accounts use the password
**`EthioVentureDemo2026!`**:

| Role | Email |
| --- | --- |
| Admin | `demo.admin@example.test` |
| Startup — Blue Nile AgriTech | `demo.startup1@example.test` |
| Startup — Lemat Learning | `demo.startup2@example.test` |
| Startup — Walia Solar Works | `demo.startup3@example.test` |
| Investor — Rift Valley Impact Partners | `demo.investor1@example.test` |
| Investor — Addis Frontier Ventures | `demo.investor2@example.test` |

These are public demonstration credentials for a local development database
only. Never expose a locally seeded instance to the public internet or reuse
these credentials in a real deployment.

## What's included in the demo data

The SQL fixtures connect the six demo accounts to startup/investor profiles,
industries, scored matches in suggested/requested/accepted/declined states,
funding requests, investments, an accepted-match conversation, read and unread
messages, notifications with consistent read timestamps, and document metadata
for the included fictional PDF examples. All names, email addresses, URLs, and
business details are fictional test data; the email domain is reserved as
`.test`.

## Configuration and development notes

- `.env` is local-only and ignored by Git. Never commit it or real credentials.
- `backend/.env.example` contains placeholders and XAMPP-oriented local
  defaults, not production credentials.
- SMTP is optional for local use. Without SMTP configuration, password-reset
  links are saved outside the web root under the current user's local
  application-data directory (or the system temporary directory).
- Uploaded documents are stored outside the public uploads directory and served
  only after authentication and ownership checks. Do not add real documents to
  the demo fixtures.
- The database migration files under `backend/database/migrations/` are for
  upgrading older databases. Do not run them after importing the complete
  fresh-install schema.
- `backend/database/seeders/seed_demo.php` is an optional CLI seeder for
  developers with an existing local active admin account. The two SQL imports
  above are the recommended fresh-install path.

For further project details, see [docs/setup-guide.md](docs/setup-guide.md),
[docs/project-overview.md](docs/project-overview.md), and
[docs/api-documentation.md](docs/api-documentation.md).
