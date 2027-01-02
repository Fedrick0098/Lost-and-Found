# RUCU Lost & Found — free hosting deployment

This deployment path uses the existing PHP + MySQL backend. It keeps the Android app and web/PWA on the same HTTPS API and database.

## Hosting target

Use the EthioDeploy Free PHP plan as the first deployment target:

- PHP 8.2 or newer, PDO MySQL and Sodium are required.
- Add the MySQL service from the hosting dashboard.
- Select this repository and the `feat/project-foundation` branch.
- **Root Directory must be the repository root (`.` or blank/default). Do not set it to `.git` or `public`.** The application front controller at `public/index.php` loads PHP code from the sibling `backend/` directory, so setting the project root to `public` would break those paths.
- EthioDeploy automatically uses the repository's top-level `public/` as the web document root when it finds `public/index.php`. This is separate from the project's Root Directory setting: keep the project Root Directory at `.` and let PHP detection choose `public/` as the served document root.
- The free plan includes a 512 MB MySQL database and 256 MB application memory. The app and database sleep after 30 minutes without traffic, so the first request after sleep may take longer.
- The free plan does not provide SSH or a server-side file manager. The first Admin is therefore created with the SQL editor workflow below, not by exposing the CLI bootstrap script.
- The host uses nginx and ignores `.htaccess`; URL routing is handled by `public/index.php`.

Do not use a static GitHub Pages or Vercel frontend preview as the API URL. Those do not run this PHP backend or connect to its MySQL database.

## 1. Create the PHP application and database

1. Sign in to EthioDeploy using the GitHub account that owns or can access this repository.
2. Create a PHP site from `Fedrick0098/Lost-and-Found`.
3. Choose branch `feat/project-foundation` for the test deployment. Do not deploy `main`.
4. Keep Root Directory at the repository root (`.` or blank/default). Do not enter `.git` or `public` there. EthioDeploy detects `public/index.php` and automatically serves `public/` as the web document root.
5. Add the MySQL database addon and wait until the database reports ready.
6. The MySQL addon supplies a private `DATABASE_URL` environment variable to the PHP app. The backend already reads this value; you do not need to copy database credentials into source files.

The file `database/hosted-schema.sql` is intended for a database that the hosting provider has already created. Import it once into that empty database using the provider's SQL editor. Do not import it into a database containing existing data.

## 2. Configure private application settings

Add these environment variables in the site's private environment settings:

- `APP_OWNERSHIP_ENCRYPTION_KEY`: a new, persistent base64 Sodium secretbox key.
- `APP_FORCE_SECURE_COOKIES`: `true`.

The MySQL addon sets `DATABASE_URL` automatically. Only if a different host does not provide `DATABASE_URL`, set the five `DB_*` values (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) instead.

Generate the encryption key on a trusted local computer with PHP:

```powershell
php -r "echo base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), PHP_EOL;"
```

Keep the generated key private and backed up. Never use the CI test key. Losing or changing this key makes existing encrypted ownership clues unrecoverable.

If the host exposes a single `DATABASE_URL` instead of separate `DB_*` settings, the backend also accepts a MySQL/MariaDB connection URL. Use either the URL or the five separate database settings, not both.

## 3. Create the first Admin without SSH

The host's SQL editor can create the initial Admin after the schema import. Generate a password hash locally; do not put a plain-text password into SQL or source control.

In PowerShell, from a local clone of this repository:

```powershell
$env:ADMIN_BOOTSTRAP_NAME = "Your Admin Name"
$env:ADMIN_BOOTSTRAP_EMAIL = "your-admin-email@example.com"
$secure = Read-Host "Admin password (12-72 characters)" -AsSecureString
$bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)

try {
    $env:ADMIN_BOOTSTRAP_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
    php backend/bin/generate-admin-sql.php
}
finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
    Remove-Item Env:ADMIN_BOOTSTRAP_PASSWORD -ErrorAction SilentlyContinue
}
```

Copy the generated SQL statement (not the password) into the hosting provider's private SQL editor and execute it. Confirm `admin_accounts_created` is `1`. The script refuses to generate an Admin record unless the supplied name, email and password meet the validation rules. The SQL itself creates an Admin only if one does not already exist.

Keep the generated SQL private because it contains the password hash. Do not commit it or upload it to the public web root.

## 4. Verify the backend before using the Android app

Open:

```text
https://YOUR-SITE-DOMAIN/api/health
```

Expected response: HTTP 200 with both `api: ok` and `database: ok`.

If it returns HTTP 503, check the database settings and whether the schema import completed. Do not proceed to login until this health check succeeds.

Then test, in order:

1. Admin login.
2. Student registration.
3. Admin approval of the pending Student account.
4. Student login.
5. Lost/found report creation and image upload.
6. Matching, notifications, claims, Admin decision and handover.

## 5. Build the Android app with the deployed API URL

The Android project now supports a build-time `API_BASE_URL`. Once the HTTPS site is live, build from the `android/` directory:

```powershell
$env:API_BASE_URL = "https://YOUR-SITE-DOMAIN"
gradle assembleDebug
Remove-Item Env:API_BASE_URL
```

The URL is the site origin only; do not append `/api`. When this value is supplied, the app hides the manual API URL field and displays the configured RUCU service message on the login screen.

The generated APK is at `android/app/build/outputs/apk/debug/app-debug.apk`. Install that new APK over the earlier test build, then sign in with the Admin account created in step 3.

## Important limits

- This is a free test deployment, not a university production service. The free host may sleep after inactivity and has limited resources.
- Keep real student personal data out of the test environment until the university approves the hosting and privacy arrangements.
- Never publish database credentials, the encryption key, Admin password, generated SQL, or private environment settings.
- The backend is not considered deployed until the host gives a working HTTPS domain and `/api/health` returns both API and database as healthy.
