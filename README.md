# University Lost-and-Found Items Management System

A responsive, centralized platform for reporting lost and found items, identifying possible matches, notifying users, verifying ownership through the authorized Admin (who performs the Lost-and-Found Officer duties), and recording item handovers.

## Technology direction

- Frontend: HTML5, CSS3, JavaScript, Bootstrap 5.0.2 (vendored local assets; no CDN dependency).
- Backend: PHP 8.0+ with PDO and REST-style endpoints.
- Database: MySQL.
- Matching: a modular attribute-scoring engine; Python is optional and will only be introduced if testing demonstrates a clear need.
- Notifications: in-app notifications are the baseline. SMS and WhatsApp are optional integrations subject to supported APIs, permissions, availability, and cost.

## Project principles

- A possible match is not proof of ownership.
- Only Admin accounts may access confidential ownership clues and perform case verification.
- The server enforces role permissions; frontend hiding is not a security boundary.
- External messaging outages must not interrupt reporting or matching.
- Deliver the web platform as an installable Progressive Web App (PWA) for supported mobile devices, without requiring paid app-store services.
- Keep the architecture modular and avoid unnecessary microservices or unrelated features.

### Mobile applications

The project includes two mobile access options that use the same PHP API and MySQL database:

- **Installable PWA:** the responsive web application can be installed on supported phones and caches its application shell. Authenticated reporting, matching, notifications, and case updates require a network connection.
- **Native Android application:** an Android Studio project is included under `android/`, implemented in Kotlin. It connects to the same backend and database; configure its API base URL for the target deployment before building an APK. The repository's Android workflow validates the native project. A debug APK is a testing build, not a Play Store release.

Both mobile options must use HTTPS in production. The native app's development cleartext setting is not intended for production.

## Initial setup

1. Install XAMPP with PHP and MySQL.
2. Create the database by importing `database/schema.sql` using phpMyAdmin or the MySQL CLI.
3. Copy `backend/config/database.example.php` to `backend/config/local.php` and adjust the database credentials.
4. The PHP application uses PDO. Ensure the `pdo_mysql` extension is enabled.

For a **new, empty database**, import `database/schema.sql` once. It already includes the current tables, Student and Admin roles, internal groups, rate limiting, Matching Engine settings, and MySQL-backed report attachments (`file_data`). Do not run the historical migrations on top of this fresh schema.

For an **existing database**, take a backup first and apply only migrations that are missing, in numerical order, after checking the current schema. Migrations `004`–`010` update older installations for the Admin role, WhatsApp history, internal groups, membership exclusions, rate limiting, and Matching Engine settings. Migration `011_store_report_attachments_in_mysql.sql` is only for an older database whose `report_attachments` table does not yet have `file_data`; do not run it on a fresh database created from the current schema or it will try to add a column that already exists. Never re-import the full schema into a database containing real records. The Admin WhatsApp workspace prepares public-safe messages, opens WhatsApp for manual group selection, and records the group name when an Admin confirms sharing. It does not send messages automatically or verify WhatsApp delivery. Admins can register and remove group entries in the system; this does not create or delete the actual WhatsApp groups. Removing an entry leaves historical share records intact.


## Centralized in-app groups

- Admins create and remove internal platform groups from the Admin dashboard. A group may target one course or the whole university.
- Active Students are automatically added to matching groups based on their registered course when they open the Groups area. University-wide groups include all active Students.
- Every new report is linked to all active internal groups. Creating a group also links it to existing non-archived reports, so its feed is immediately useful.
- Students can read public-safe report details only in groups where they are members. Private ownership clues and custody details are never included in group feeds.
- The Matching Intelligence Engine searches the central reports table, not just one group. It can therefore identify a possible match even when the lost and found reports appear in different groups.
- Deleting an internal group removes its memberships and group-feed links, but does not delete the central reports or matching records.
- These are in-app groups, not WhatsApp groups. The separate WhatsApp feature remains an optional manual sharing workflow and is not required for reporting or matching.

## Production deployment checklist

- Follow the tested deployment sequence in [`deployment/ETHIODEPLOY.md`](deployment/ETHIODEPLOY.md). When the provider creates the database for you, import [`database/hosted-schema.sql`](database/hosted-schema.sql) into that empty database; use `database/schema.sql` only when you have permission to create/select the database yourself.
- For EthioDeploy, keep the project **Root Directory** at the repository root (`.` or blank/default), not `.git` or `public`. EthioDeploy detects the repository's `public/index.php` and automatically uses `public/` as the web document root. These are different settings: the top-level `public/` front controller loads the sibling `backend/` directory, so changing the project Root Directory to `public` would break the application. The front controller reuses the app shell and assets from `backend/public`; application source, configuration, tests, and database scripts remain outside the public root. The host must support PHP 8.2+ (PHP 8.0+ is sufficient for the application code), PDO MySQL, and the PHP Sodium extension.
- Provision a MySQL database and import `database/schema.sql` only when it is empty. For an existing database, use the migration guidance above and back up first.
- Set `DATABASE_URL` to the private MySQL connection URL, or provide `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` as environment variables. Do not commit credentials.
- Generate a random Sodium secretbox key and set it as base64 in `APP_OWNERSHIP_ENCRYPTION_KEY`. Keep the same key for the lifetime of encrypted ownership clues; changing it makes existing clues unreadable. Never use the test key from CI in production.
- Set `APP_FORCE_SECURE_COOKIES=true` when the site is served over HTTPS. Use HTTPS for both the website and the Android API endpoint.
- Create the first Admin using the SQL-editor workflow in [`deployment/ETHIODEPLOY.md`](deployment/ETHIODEPLOY.md): generate a password hash locally with `backend/bin/generate-admin-sql.php`, then execute its guarded SQL statement in the provider's private SQL editor. Do not expose the CLI bootstrap script as a web route or store a plain-text password in SQL/source control. The generator refuses invalid input and the SQL creates an Admin only when one does not already exist.
- Verify `GET /api/health`, then test registration, login, report submission, attachment upload/download, cross-group matching, notifications, claims, Admin review, and handover before sharing the production URL.
- The Android app stores its API URL in its sign-in screen. Configure it with the deployed HTTPS origin before testing the APK against production.

## Running the web application locally

The frontend is served from `backend/public` for local development. With XAMPP, configure `backend/public` as the Apache document root, start Apache and MySQL, then open `http://localhost/`. On shared hosting that requires a top-level `public/` document root, use that directory instead. The application uses local Bootstrap 5.0.2 assets under `backend/public/assets/vendor`; it does not load frontend libraries from a CDN.

For PHP's built-in development server, run this from the repository root:

```bash
php -S 127.0.0.1:8000 backend/public/index.php
```

Then open `http://127.0.0.1:8000/`. The router serves the frontend and local assets as well as API routes.

## Running the API locally

From the repository root, start PHP's built-in development server:

```bash
php -S 127.0.0.1:8000 backend/public/index.php
```

The API health endpoint is `GET http://127.0.0.1:8000/api/health`. It returns HTTP 200 when the database connection is available, or HTTP 503 when the API is running but the database is unavailable. For Apache/XAMPP, configure `backend/public` as the web document root and ensure `mod_rewrite` is enabled for the included `.htaccess` rules. For shared hosting, use the top-level `public/` directory and its PHP front controller; do not rely on `.htaccess` when the host runs Nginx.

This endpoint is a connectivity check only; it does not replace application-level tests.

## Core workflow

1. A university member registers and signs in.
2. The member submits a lost or found report.
3. The backend validates and stores the report with a unique reference.
4. The matching engine compares relevant non-secret attributes and ranks possible matches.
5. The system notifies relevant users.
6. A claimant submits an ownership claim.
7. An Admin reviews the case and confidential evidence.
8. The Admin records the decision and actual handover before the case is closed.

## Security note

Never expose private ownership clues in public reports, search results, notifications, or ordinary user API responses. Store the clue separately and protect it with encryption and Admin-only authorization in the application layer.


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

Account approval is performed by an existing Admin. Public registration creates Student accounts only; Admin accounts are provisioned out of band.

## Administrator setup

The first administrator must be created only after importing the database schema. There is no public endpoint for creating an administrator.

- **EthioDeploy or another host without secure CLI access:** use the SQL-editor workflow in [`deployment/ETHIODEPLOY.md`](deployment/ETHIODEPLOY.md). Generate a password hash locally with `backend/bin/generate-admin-sql.php`, then execute the guarded SQL statement in the provider's private SQL editor.
- **A server or local environment with trusted CLI access:** use `php backend/bin/create-admin.php` with the `ADMIN_BOOTSTRAP_NAME`, `ADMIN_BOOTSTRAP_EMAIL`, and `ADMIN_BOOTSTRAP_PASSWORD` environment variables. The script refuses to create a second Admin.

Never expose either bootstrap script as a public web route. Do not place credentials in source files, commit generated SQL, or pass the password as a command-line argument. Clear temporary environment variables after use.

Administrator API routes:

- `GET /api/admin/users/pending` — lists accounts awaiting approval.
- `PATCH /api/admin/users/{id}/status` — accepts JSON `{"account_status":"active"}` or `{"account_status":"suspended"}`.
- `PATCH /api/admin/users/{id}/role` — is retained for compatibility and accepts `student` only. Administrator roles cannot be granted through this endpoint.
- `GET /api/admin/settings/matching` — returns the active Matching Engine thresholds and scoring weights.
- `PATCH /api/admin/settings/matching` — updates the matching configuration. The minimum score is 0–100, candidate window 1–365 days, candidate limit 1–500, and all scoring weights must total exactly 100%.

These administrator routes require an authenticated active administrator. The PATCH request also requires the session CSRF token in `X-CSRF-Token`. Account status changes and their audit records are written in one database transaction. The final active administrator cannot be suspended through this endpoint. Matching settings are also Admin-only; updates require CSRF, are validated server-side, and are recorded in the Admin activity log. Matching defaults remain available until the Admin saves a custom configuration.


## Lost and Found Reports API

Before submitting a lost-item report, configure the encryption key in the PHP application environment. Generate a key once:

```powershell
php -r "echo base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), PHP_EOL;"
```

Set the generated value as `APP_OWNERSHIP_ENCRYPTION_KEY` in the server environment. Do not commit the key or store it in the public web directory. Back it up securely: losing it makes previously encrypted ownership clues unrecoverable. The PHP sodium extension is required.

- `GET /api/reports/categories` — lists active report categories.
- `POST /api/reports` — creates a lost or found report. Requires an active signed-in account and the CSRF header.
- `GET /api/reports/mine` — lists reports submitted by the signed-in user.

The report request accepts `report_type` (`lost` or `found`), `category_id`, `item_name`, `description`, `incident_date` (YYYY-MM-DD), and `location`. Optional attributes are `colour`, `brand_model`, `distinctive_features`, and `approximate_time`. A lost report must include `ownership_clue`; a found report must include `custody_location`.

Optional report images can be uploaded through the report attachment endpoint after report creation. JPG, PNG, and WEBP are accepted up to 5 MB each; no more than three attachments are accepted per report. The PHP `fileinfo` extension must be enabled. For a 5 MB upload limit, configure PHP with `upload_max_filesize=5M` and `post_max_size=6M` (then restart Apache/PHP). New uploads are stored in the MySQL `report_attachments.file_data` column, so they survive shared hosts with ephemeral application filesystems, and are served only through the authenticated attachment route. The report owner and active Admins can view them; a Student can also view a found-report image when that report is a possible match linked to their own lost report. The backend retains a legacy filesystem fallback for older records; keep any existing `backend/storage/report-attachments` files backed up until those records have been migrated.

Ownership clues are encrypted with libsodium before they are stored in `private_ownership_clues`. They are not included in report creation responses or the user's report list. The Admin-only report-detail endpoint exposes the clue only to an authenticated, active Admin.
Reports may include one optional image uploaded after the report record is created. The attachment endpoint accepts JPG, PNG, or WEBP images up to 5 MB, verifies the actual image MIME type, and stores new file contents in MySQL rather than the public web root. Direct web access to `backend/storage` is denied. The report owner and active Admins can view the attachment through the authenticated image endpoint. The PHP `fileinfo` extension must be enabled. Filesystem write permission is needed only when using the legacy filesystem fallback for older attachment records.


## Matching Engine

When a new report is submitted, the backend searches for opposite-type reports in the same category and within a 90-day date window on either side of the incident date. It evaluates non-secret attributes using a deterministic weighted score:

- Category: 5 points (a category mismatch is rejected).
- Item name: 20; brand/model: 15; colour: 10.
- Distinctive features: 15; description: 10; location: 10.
- Incident date: up to 10; approximate time: up to 5.

Text similarity uses bilingual Swahili/English normalization, synonym mapping, Dice overlap, and containment. Suggestions scoring at least 30/100 are saved in `matches` with short, non-sensitive reasons. Candidate search is limited to 200 records per submitted report. A unique lost/found pair prevents duplicate records; existing Admin review decisions are preserved when a pair is encountered again.

- `GET /api/officer/matches` — lists pending possible matches, highest score first, with pagination. Requires an active Admin session (the legacy `/api/officer/` route prefix is retained).
- `GET /api/matches/mine` — lists possible matches connected only to the signed-in student's own lost-item reports. It returns non-secret match details and never returns ownership clues.
- The matching engine never reads or uses `private_ownership_clues`. A score is only a lead for Admin review, not proof of ownership.
- Matching errors are logged without blocking a user from submitting a report.

This first version is intentionally explainable and rule-based. It is not machine learning, and the score/threshold should be evaluated against real, reviewed university cases before being treated as a reliable measure.


## Ownership Claims and Handover API

A claim may be opened only by the signed-in owner of the lost-item report after an Admin has confirmed the possible match. The server checks this ownership and confirmed-match state; the client cannot choose another claimant. Only one active claim is allowed for a match.

Student/member endpoints:

- `POST /api/claims` — accepts `match_id` and an optional `message`. Requires an active account and CSRF token.
- `GET /api/claims/mine` — lists claims submitted by the signed-in member, including their current decision and match references.
- `PATCH /api/claims/{id}/response` — accepts a new `message` after an Admin requests more information; only the original claimant may respond.

Admin endpoints (active Admin role required; legacy `/api/officer/` route prefix retained):

- `GET /api/officer/claims` — lists claims. Optional `status` filter: `pending`, `more_information_required`, `approved`, or `rejected`.
- `GET /api/officer/claims/{id}` — opens the claim, both report summaries, match reasons, claimant contact details, and the confidential ownership clue for verification.
- `PATCH /api/officer/claims/{id}/decision` — accepts `status` as `approved`, `rejected`, or `more_information_required`; rejection and requests for more information require `decision_reason`.
- `POST /api/officer/claims/{id}/handover` — accepts optional `notes`. Available only after the claim has been approved.

All state-changing claim and handover requests require `X-CSRF-Token`. Decisions and handovers are saved with case activity history. Claim decisions create an in-app notification for the claimant; claim submission and claimant responses create in-app notifications for active Admins.

Approving a claim does not close the case. The Admin must record the actual handover. Only then does the system create a unique handover record, mark both reports as `returned`, confirm the match, and notify the claimant. A rejected claim dismisses that match and returns both reports from `claim_pending` to `under_review`. A match score or claim message alone is never treated as proof of ownership.


## Frontend screens

The first responsive Swahili frontend is available at the application root:

- Student: overview, own reports, report submission, own possible matches, claims, and notifications.
- Admin: report review, possible matches, claim review, confidential ownership-clue and custody inspection, claim decisions, handover recording, user management, internal group management, and audit review.
- Registration creates Student accounts only. Admin accounts are provisioned through the protected CLI bootstrap workflow; there is no separate Officer role or dashboard.
- Authentication: registration and login; new accounts remain pending until an Administrator approves them.

The student match list is served by `GET /api/matches/mine`. It only returns matches whose lost-item report belongs to the authenticated Student. The Admin-only match endpoint remains separate (under the legacy `/api/officer/` path).

## In-app Notifications API

Notifications are private to the signed-in account. The API never returns notifications belonging to another user.

- `GET /api/notifications` — lists the current user's notifications, newest first, with pagination and an `unread_count`.
- `PATCH /api/notifications/{id}/read` — marks one of the current user's notifications as read.
- `PATCH /api/notifications/read-all` — marks all of the current user's unread notifications as read.

Both PATCH endpoints require the session CSRF token in `X-CSRF-Token`. Notification listing supports `page=1` and returns 20 records per page.


## Admin Review API (legacy route prefix)

All routes below require the `admin` role despite the historical `/api/officer/` URL prefix. The system has two application roles: `student` and `admin`; the Admin also performs Lost-and-Found Officer verification duties. Public registration cannot create Admin accounts.

- `GET /api/officer/reports` — lists reports with pagination. Optional query parameters: `type=lost|found`, `status=...`, and `page=1`.
- `GET /api/officer/reports/{id}` — opens one report and its confidential ownership clue. This endpoint is restricted to active Admins and is not available to Students.
- `PATCH /api/officer/reports/{id}/status` — updates a report's review status and records the change in case activity history. Requires the CSRF header.

The Admin report-status endpoint supports review states such as `under_review`, `possible_match`, and `verification_required`. It deliberately does not allow this endpoint to set `approved_for_handover` or `returned`; claim approval and actual handover are handled only through the dedicated claim workflow. A status transition must follow the allowed transition map in the backend.
