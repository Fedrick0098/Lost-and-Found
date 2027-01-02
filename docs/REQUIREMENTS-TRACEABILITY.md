# Requirements and Architecture Traceability Audit

**Repository:** `Fedrick0098/Lost-and-Found`  
**Branch reviewed:** `feat/project-foundation`  
**Reference:** `PROJECT(1).docx`

This is an implementation audit, not a claim that the application is production-ready. “Present” means the corresponding implementation was found in the branch source; runtime behavior is verified only to the extent stated below. The latest CI run (`50138895963`, commit `d34efb7`) completed successfully, including PHP syntax, matching/privacy/security tests, MySQL integration, 15 browser smoke checks, 30 authenticated HTTP E2E checks, frontend JavaScript syntax and local Bootstrap 5.0.2 verification.

## 1. Architecture currently in the repository

The repository follows a **modular monolith** approach, consistent with the project document.

```text
Browser (Kiswahili UI, HTML/CSS, JavaScript, local Bootstrap 5.0.2)
                 |
                 | same-origin REST-style /api requests
                 v
PHP Front Controller (backend/public/index.php)
                 |
       +---------+----------+------------------+
       |         |          |                  |
     Auth      Reports    Matching          Admin / Case
       |         |          |               Management
       |         |          |                  |
       +---------+----------+------------------+
                 |
          Notifications / Groups /
          Claims / Verification /
          Attachments / Audit
                 |
                 v
           MySQL (PDO)
                 |
       +---------+----------------+
       |                          |
Private encrypted clues     Private file storage
outside public web root     for report attachments
```

- **Frontend:** HTML, CSS, JavaScript and locally vendored Bootstrap 5.0.2.
- **Backend:** PHP with PDO and a same-origin REST-style API.
- **Database:** MySQL with an initial schema and incremental SQL migrations.
- **Matching:** PHP service module; no separate microservice is needed for the current MVP.
- **Mobile manifestation:** installable PWA sharing the same backend. The service worker caches the app shell, not authenticated API data.
- **External communications:** in-app notifications are core. WhatsApp is a manual, Admin-confirmed share flow; no arbitrary WhatsApp group automation is claimed.

## 2. Role model clarification

The source document describes Student/University Member, Lost-and-Found Officer and System Administrator. The agreed implementation direction in this project consolidates the Officer duties into **Admin**, so the application has two active roles:

- **Student:** account, lost/found reports, own cases, group feeds, possible matches, claims and notifications.
- **Admin:** user approval, report review, match review, confidential clue/custody inspection, claim decisions, handover, internal group management and audit.

The legacy `/api/officer/` route prefix remains in the code for compatibility, but those endpoints are guarded by the `admin` role. It does not represent a separate Officer account or dashboard.

## 3. Requirements traceability

| Requirement from PROJECT(1).docx | Current implementation evidence | Audit status |
|---|---|---|
| Secure registration, login, logout and account roles | AuthController, AuthGuard, SessionManager; password hashing, server-side role checks and CSRF | Verified by HTTP E2E for registration, login, Student/Admin role checks and pending-account login denial |
| Student account approval and protected Admin provisioning | Admin user-management endpoints and CLI bootstrap | Present in source |
| Lost and found reporting with validation and reference number | ReportController validates fields, saves reports and generates LF references | Present in source |
| Secret ownership clue hidden from public views | Separate encrypted private_ownership_clues table and Admin claim review | Verified by HTTP E2E that the private clue is not returned in the report-creation response; Admin-only custody detail access and Student report-list exclusion are verified by HTTP E2E; other response paths still require audit |
| Found-item custody/collection location | Required custody_location on found report; Admin claim review reads it | Present in source |
| Optional report photographs | Authenticated attachment upload/view, MIME and size checks, private storage | Present; Admin attachment access was corrected in this audit |
| Automatic opposite-type matching | MatchingService compares central reports, same category, date window, weighted score and non-secret attributes | Present in source |
| Explainable match ranking and duplicate prevention | Non-sensitive reason list, minimum score, unique lost/found pair | Present in source |
| Recalculate after report edits | Suggested matches are refreshed when a report is updated; reviewed decisions are preserved | Present in source |
| Notify Student and Admin about possible matches | MatchingService creates Student and active Admin notifications | Present in source |
| Claims, additional information, approval/rejection | ClaimController and OfficerClaimController; claim creation is gated by Admin-confirmed match | Present in source |
| Actual handover before closing a case | Handover endpoint writes handover record and updates both reports | Verified by MySQL integration and HTTP E2E through claim approval and handover |
| Case activity and Admin audit history | case_activity_logs and admin_activity_logs | Present in source |
| Central university groups managed by Admin | PlatformGroupController, memberships, exclusions and report feeds | Present in source |
| Matching across groups | MatchingService searches the central reports table without group/course filters | Present in source |
| WhatsApp announcements | Public-safe share composer and Admin confirmation log | Partial by design; not automatic delivery |
| In-app notifications | User-scoped notification listing and read endpoints | Present in source |
| Responsive web UI and mobile application form | Responsive web UI and installable PWA; native Android app is a planned follow-up using the same API/database | PWA present; 390px browser viewport checks pass; native Android app not yet implemented |
| Free-first technology direction | PHP, MySQL, local Bootstrap, in-app notifications and optional integrations | Aligned; zero-cost hosting is not yet verified |
| Search and filtering | Admin report list and group/report views include filtering paths | Needs focused Student/Admin browser acceptance tests |
| Reliability, availability and fault tolerance | Database health endpoint; matching errors do not block report creation; external channels are optional | Partial; failure/recovery tests pending |

## 4. Architecture and implementation gaps found

These are the remaining items that must not be described as completed:

1. **University structure is only partially normalized.** The schema has a `courses` table with a text `faculty` field, but it does not yet model campuses, faculties and programmes as separate related entities. Internal groups currently target a course or the university.
2. **Matching configuration is Admin-managed and CI-verified.** Thresholds and weights are stored as validated JSON in `system_settings`; Admin-only GET/PATCH routes and the dashboard form are present. Weights must total 100%, candidate window is bounded to 1–365 days, and candidate limit to 1–500. HTTP E2E verifies Admin access, Student denial, updates and invalid-weight rejection.
3. **Rate limiting is implemented for core sensitive API writes.** MySQL-backed fixed windows now cover login (30/IP/15 min), registration (20/IP/hour), report creation (20/user+IP/hour), report updates (30/user+IP/hour), attachment uploads (10/user+IP/hour), claims (5/user+IP/hour), claim responses (10/user+IP/hour), and Admin review, user, group, communication and notification writes. HTTP login throttling and MySQL bucket expiry/reset are covered by CI. Remaining work is tuning limits against real RUCU traffic and deciding trusted-proxy handling for hosted deployments.
4. **Database-backed and HTTP integration coverage is now present but bounded.** CI loads the canonical schema into a disposable MySQL 8 service, runs the production MatchingService, and verifies persisted match notifications, claim states, Student response, Admin approval and handover. The HTTP suite exercises the actual PHP front controller and checks registration, login, role boundaries, CSRF rejection, lost/found report submission, matching, Admin review, claim, more-information response, approval and handover. It currently contains 30 assertions/checks, including Admin matching-settings access, update and validation checks. It does not replace full browser/mobile UI testing or test every API endpoint.
5. **Current automated browser and HTTP checks pass, with coverage still bounded.** The latest CI run passes all 15 Playwright browser smoke checks, including landing/theme behavior, Student/Admin login, Student navigation, 390px mobile overflow, centralized groups, WhatsApp workspace and Admin matching settings. The authenticated HTTP suite passes all 30 checks. File upload and every visible action still need broader coverage; manual acceptance on real Android devices remains outstanding.
6. **Backup and restore are not automated or tested.** Private attachment storage and encryption-key backup requirements are documented, but a repeatable backup/restore workflow still needs implementation and verification.
7. **SMS is not integrated.** In-app notifications are implemented; SMS remains optional and requires a legitimate provider/API with confirmed cost and access.
8. **WhatsApp delivery is not automatic.** The current safe workflow prepares a message and opens WhatsApp for manual group selection. The share log records Admin confirmation, not provider delivery.
9. **Native Android application is not implemented yet.** The current mobile deliverable is the PWA, which caches the app shell only; API-backed actions need network connectivity. A separate Android client is planned after the route/security audit and API contract are stabilized. It will reuse the same PHP API and MySQL database; matching and case-management logic must remain on the backend.
10. **Zero-cost live deployment is not yet verified.** The repository has local run instructions and a static preview workflow, but this audit does not establish a live PHP + MySQL production deployment.

## 5. Corrections made during this audit

- Fixed the attachment authorization check so an authenticated Admin can view another user's report image during verification. The previous condition checked the retired `officer` role, even though AuthGuard now resolves the operational role as `admin`.
- Added a security-contract assertion to prevent that legacy-role regression.
- Updated README role, matching-window, candidate-limit, claim-gating and PWA descriptions to reflect the current source.
- Kept the existing modular structure, database model and route compatibility; no modules were deleted or rewritten.
- Removed the redundant legacy `officer` role from five general API route allowlists. `AuthGuard` remains responsible for normalizing any legacy Officer account to Admin, so the two-role model is explicit at route boundaries.
- Extended the claim/security contract test to assert the two-role allowlist rule and legacy-role normalization.
- Added `backend/tests/MySqlWorkflowIntegrationTest.php` and a MySQL 8 CI service. The test loads the canonical schema, calls the production MatchingService, and verifies persisted notifications, claim lifecycle states and handover results.
- Added `backend/tests/HttpWorkflowFixture.php` and `backend/tests/HttpWorkflowE2E.mjs`. CI now runs the real PHP front controller with disposable MySQL-backed accounts and completes 30 HTTP workflow/security checks.
- The HTTP tests exposed and fixed a production issue: `backend/public/index.php` did not load `MatchingService.php`, so automatic matching was silently skipped when reports were submitted through the API. The front controller now loads the service before `ReportController`.
- The HTTP privacy audit exposed and fixed another issue: Student `/api/reports/mine` responses included `custody_location`. The field is now omitted from member report listings; Admin retains access through the protected `/api/officer/reports/{id}` detail endpoint. HTTP tests verify both sides of this boundary.
- Added `RateLimiter`, migration `009_create_rate_limit_buckets.sql`, and the corresponding canonical schema table. Sensitive API write routes now use atomic MySQL fixed-window counters, hashed identifiers, HTTP 429 responses and `Retry-After`; signed-in actions are checked against both IP and user buckets.
- Extended MySQL integration tests to verify threshold enforcement and window reset, and HTTP E2E to verify the login throttle response.
- Added `MatchingSettings` with safe defaults and validation, the Admin-only `/api/admin/settings/matching` GET/PATCH endpoints, persistent JSON settings in migration `010_create_system_settings.sql`, and a dashboard form for tuning match thresholds and scoring weights. Weights must total 100%; server-side bounds protect the candidate window and limit. Admin changes are written to the activity log.

## 6. Recommended next implementation order

1. Finish a route-by-route authorization and privacy audit, including all report, attachment, match, claim, notification and group endpoints.
2. Extend HTTP integration tests with rollback, cross-user ownership denial, attachment privacy, group membership boundaries and notification privacy cases.
3. Expand browser end-to-end coverage for file uploads and remaining visible Student/Admin actions; retain the passing 15-check smoke suite as a baseline.
4. Stabilize and document the API contract, then build the native Android application against the same API/database without duplicating backend matching or case-management logic.
5. Tune the implemented rate limits with real campus traffic and configure trusted proxy handling before production hosting.
6. Decide and implement the normalized RUCU hierarchy (faculty, programme, course and campus) without breaking existing course/group data.
7. Add and test backup/restore procedures for MySQL, attachments and the ownership-encryption key.
8. Verify a free-tier live deployment only after the full workflow and its operational constraints are tested.
9. Build the native Android client against the stable shared API, without duplicating matching or case-management business logic.

## 7. Scope guard

Do not add unrelated student-information, attendance, examination, e-commerce, social-networking, blockchain or generic AI modules. Every future change must directly support lost/found reporting, matching, notifications, ownership verification or item recovery.
