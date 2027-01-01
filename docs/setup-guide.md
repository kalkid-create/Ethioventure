# Local Setup Guide

Follow the [project README](../README.md) for the full XAMPP installation,
demo credentials, SQL import, and configuration steps.

## Database import order

Create and select a new, empty `utf8mb4` database before importing:

1. `backend/database/ethio_venture.sql`
2. `backend/database/demo_data.sql`

The schema export is complete for a fresh installation. The SQL files do not
create, select, or drop a database. The migration scripts are for upgrades from
older installations; applying them after the complete schema will try to add
columns that are already present.

The demo SQL contains synthetic records and public local-only demo credentials.
Do not import it into a live or shared database.

## Storage and email

The sample PDF files are included in `backend/storage/documents/`. Documents
are downloaded through the authenticated API; the storage directory blocks
direct web access. New uploads are written there at runtime.

SMTP is optional for local password-reset testing. When it is not configured,
reset links are written outside the web root under the current user's local
application-data directory or system temporary directory.

## Upgrade migrations

Existing installations should back up their database before applying upgrade
migrations. Review the migration files and database version first; do not apply
the fresh-install schema on top of an existing database.
