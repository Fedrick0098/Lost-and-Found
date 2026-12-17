# University Lost-and-Found Items Management System

A responsive, centralized platform for reporting lost and found items, identifying possible matches, notifying users, verifying ownership through an authorized Lost-and-Found Officer, and recording item handovers.

## Technology direction

- Frontend: HTML5, CSS3, JavaScript, Bootstrap 5 (local assets; no CDN dependency).
- Backend: PHP 8.0+ with PDO and REST-style endpoints.
- Database: MySQL.
- Matching: a modular attribute-scoring engine; Python is optional and will only be introduced if testing demonstrates a clear need.
- Notifications: in-app notifications are the baseline. SMS and WhatsApp are optional integrations subject to supported APIs, permissions, availability, and cost.

## Project principles

- A possible match is not proof of ownership.
- Only authorized officers may access confidential ownership clues.
- The server enforces role permissions; frontend hiding is not a security boundary.
- External messaging outages must not interrupt reporting or matching.
- Build the core responsive web workflow before considering native mobile applications.
- Keep the architecture modular and avoid unnecessary microservices or unrelated features.

## Initial setup

1. Install XAMPP with PHP and MySQL.
2. Create the database by importing `database/schema.sql` using phpMyAdmin or the MySQL CLI.
3. Copy `backend/config/database.example.php` to `backend/config/local.php` and adjust the database credentials.
4. The PHP application uses PDO. Ensure the `pdo_mysql` extension is enabled.

The initial database schema is a foundation; application modules and API endpoints will be added incrementally. For an existing database created before the administrator audit log was added, run `database/migrations/001_create_admin_activity_logs.sql` once instead of importing the full schema again.

## Running the API locally

From the repository root, start PHP's built-in development server:

```bash
php -S 127.0.0.1:8000 backend/public/index.php
```

The API health endpoint is `GET http://127.0.0.1:8000/api/health`. It returns HTTP 200 when the database connection is available, or HTTP 503 when the API is running but the database is unavailable. For Apache/XAMPP, configure `backend/public` as the web document root and ensure `mod_rewrite` is enabled for the included `.htaccess` rules.

This endpoint is a connectivity check only; it does not replace application-level tests.

## Core workflow

1. A university member registers and signs in.
2. The member submits a lost or found report.
3. The backend validates and stores the report with a unique reference.
4. The matching engine compares relevant non-secret attributes and ranks possible matches.
5. The system notifies relevant users.
6. A claimant submits an ownership claim.
7. An authorized officer reviews the case and confidential evidence.
8. The officer records the decision and actual handover before the case is closed.

## Security note

Never expose private ownership clues in public reports, search results, notifications, or ordinary user API responses. Store the clue separately and protect it with encryption and officer-only authorization in the application layer.


## Authentication API

All authentication endpoints use JSON. Before sending a state-changing request, obtain a CSRF token:

\`\`\`http
GET /api/auth/csrf
\`\`\`

Send the returned token in the \`X-CSRF-Token\` header for registration, login, and logout.

- \`POST /api/auth/register\` — accepts \`full_name\`, \`email\`, \`password\`, and optional \`phone\`. New accounts are assigned the \`student\` role by the server and start as \`pending\`.
- \`POST /api/auth/login\` — accepts \`email\` and \`password\`. Only active accounts can sign in.
- \`GET /api/auth/me\` — returns the current authenticated user's public profile.
- \`POST /api/auth/logout\` — ends the authenticated session.

The session cookie is HttpOnly and SameSite=Lax. HTTPS is detected directly; when TLS terminates at a trusted reverse proxy, set \`APP_FORCE_SECURE_COOKIES=true\` in the application environment. Do not enable cross-origin credential access without a deliberate CORS and CSRF review.

Account approval and officer/admin account provisioning are separate privileged workflows and are not exposed by public registration.

## Administrator setup

The first administrator must be created from the command line after importing the database schema and configuring `backend/config/local.php`. There is no public endpoint for creating an administrator.

Set these environment variables only in the local terminal session:

- `ADMIN_BOOTSTRAP_NAME`
- `ADMIN_BOOTSTRAP_EMAIL`
- `ADMIN_BOOTSTRAP_PASSWORD` (12-72 bytes)

Then run `php backend/bin/create-admin.php`. The script refuses to run if any administrator account already exists. Clear the variables from the terminal session immediately after use. Do not place credentials in source files, commit them, or pass the password as a command-line argument.

Administrator API routes:

- `GET /api/admin/users/pending` — lists accounts awaiting approval.
- `PATCH /api/admin/users/{id}/status` — accepts JSON `{"account_status":"active"}` or `{"account_status":"suspended"}`.

Both routes require an authenticated active administrator. The PATCH request also requires the session CSRF token in `X-CSRF-Token`. Account status changes and their audit records are written in one database transaction. The final active administrator cannot be suspended through this endpoint.
