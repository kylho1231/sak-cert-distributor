# Academic Certificate Distributor & Verification System (`@sac.edu.ph`)

[![CI](https://github.com/kylho1231/sak-cert-distributor/actions/workflows/ci.yml/badge.svg)](https://github.com/kylho1231/sak-cert-distributor/actions/workflows/ci.yml)
[![Deploy to Render](https://render.com/images/deploy-to-render-button.svg)](https://render.com/deploy?repo=https://github.com/kylho1231/sak-cert-distributor)

A production-ready PHP 8.2+ web application built with Composer, PHPMailer, and FPDI for directly uploading and bulk-sending St. Anthony's College (SAC) **Career Ready Seminar** certificates to 60+ classmates via Gmail or `@sac.edu.ph`, alongside optional public QR verification and admin roster tools.

## Direct Career Ready Seminar Certificate Sender (`/`)

Open the home page (`/`) with **zero login required**:

1. **Certificate PDF & Mode:** Use the pre-loaded official St. Anthony's College *"Career Ready: Creating Resumes and Application Letters."* US Letter Landscape PDF (stamping each classmate's name automatically), upload your own custom blank PDF (automatically normalized via `qpdf` when needed for PDF 1.5+/Canva exports), or choose **Direct Attach Mode** to attach any finished PDF as-is with zero modification. Preview the rendered PDF live before sending.
2. **Classmate Recipients (60+ Ready):** Paste `Full Name, email@gmail.com` or `email@gmail.com` lines (accepts Gmail, `@sac.edu.ph`, and all valid emails) or load from a CSV file with live validation and duplicate filtering.
3. **Thank-You Message:** Customize the email subject and thank-you body.
4. **PHPMailer SMTP & Batched Dispatch:** Test your Gmail + Google App Password (or `.env` SMTP defaults) and dispatch all classmates in safe batches of 5 with live progress, Stop, and Retry Failed controls.

## Additional Platform Capabilities

- **Public Authenticity & QR Verification (`/verify.php`):** Verifies issued certificate codes (`VALID`, `REVOKED`, or `NOT FOUND`) when QR codes are enabled.
- **Admin Roster & Coordinate Tools (`/admin/login.php`, `/admin/dashboard.php`, `/admin/calibrate.php`):** Optional bcrypt-authenticated admin dashboard for `@sac.edu.ph` roster CSV management, audit logging, and interactive 10mm PDF coordinate calibration.
- **Dynamic PDF Stamping (`setasign/fpdi` + `setasign/fpdf` + `endroid/qr-code` + `qpdf`):** Overlays recipient full names (with auto-scaling and `Ñ`/`ñ` Windows-1252 transliteration), optional award/date/QR elements, and automatic PDF 1.5+ normalization.

---

## Project Structure

```text
sak-cert-distributor/
├── .devcontainer/
│   └── devcontainer.json       # GitHub Codespaces PHP 8.2 setup
├── .github/workflows/
│   └── ci.yml                  # GitHub Actions (PHPUnit, MySQL, Docker CI)
├── .env.example                # Documented environment variables template
├── .gitignore                  # Excludes secrets, vendor/, generated PDFs
├── .htaccess                   # Root Apache defense-in-depth guard
├── Dockerfile                  # Production php:8.2-apache container image
├── docker-compose.yml          # Local App + MariaDB 10.11 + Mailpit stack
├── docker/
│   ├── apache-vhost.conf       # Hardened Apache VirtualHost (-> public/)
│   └── entrypoint.sh           # Dynamic PORT binding for Render/Railway
├── render.yaml                 # 1-click Render Blueprint deployment
├── railway.json                # Railway Dockerfile deployment config
├── composer.json               # PHP 8.2+ dependencies & PSR-4 autoloading
├── phpunit.xml                 # Automated PHPUnit test configuration
├── database/
│   └── schema.sql              # MySQL/MariaDB InnoDB utf8mb4 schema
├── public/                     # Web-accessible document root
│   ├── index.php               # Student self-service claim portal
│   ├── verify.php              # Public certificate & QR verification page
│   ├── health.php              # JSON healthcheck endpoint (HTTP 200)
│   ├── admin/
│   │   ├── login.php           # Admin login & CSRF logout handler
│   │   ├── dashboard.php       # Roster CSV upload, bulk send, audit feed
│   │   └── calibrate.php       # Live 10mm grid coordinate calibrator
│   └── api/
│       ├── request-otp.php     # POST: issue & email 6-digit OTP
│       ├── verify-otp.php      # POST: verify OTP, generate PDF, issue token
│       ├── download.php        # GET: secure signed/admin PDF streaming
│       ├── upload-csv.php      # POST: admin CSV roster import & upsert
│       └── bulk-send.php       # GET/POST: roster query, chunked send, revoke
├── src/                        # PSR-4 App\ backend classes (.htaccess denied)
│   ├── Config.php
│   ├── Database.php
│   ├── Validator.php
│   ├── OtpService.php
│   ├── CertificateBuilder.php
│   └── Mailer.php
├── storage/
│   ├── .htaccess               # Blocks all direct HTTP access
│   └── generated/              # Private cached certificate PDFs
├── templates/
│   ├── .htaccess               # Blocks all direct HTTP access
│   ├── README.md               # Custom template export & calibration guide
│   └── certificate_base.pdf    # Official SAC ITE Seminar template (US Letter Landscape)
└── tests/                      # PHPUnit unit & integration tests
```

---

## Prerequisites

- **PHP 8.2+** with extensions: `pdo`, `pdo_mysql`, `iconv`, `mbstring`, `openssl`, `json` (`ext-gd` is optional; QR rendering works cleanly without it)
- **Composer 2.x**
- **MySQL 8.0+** or **MariaDB 10.4+**
- **Apache 2.4+** (recommended for production) or PHP built-in server for local development

---

## Installation & Setup

### 1. Install Dependencies

```bash
cd sak-cert-distributor
composer install --no-interaction
```

### 2. Configure `.env`

Copy `.env.example` to `.env`:

```bash
# macOS / Linux
cp .env.example .env

# Windows PowerShell
Copy-Item .env.example .env
```

Generate a strong 64-character hex `APP_SECRET`:

```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Generate a bcrypt hash for your admin password (`ADMIN_PASSWORD_HASH`):

```bash
php -r "echo password_hash('your-strong-admin-password', PASSWORD_BCRYPT, ['cost' => 12]) . PHP_EOL;"
```

> **Important:** Always wrap `ADMIN_PASSWORD_HASH` in **single quotes** in `.env` (for example `ADMIN_PASSWORD_HASH='$2y$12$...'`) so `vlucas/phpdotenv` does not attempt to interpolate `$2y` or `$12` as environment variables.

Edit `.env` to set `APP_URL`, `APP_SECRET`, `DB_*`, `SMTP_*`, `ADMIN_USERNAME`, and `ADMIN_PASSWORD_HASH`.

### 3. Import the Database Schema

Create the `sak_cert_distributor` database and tables (`recipients`, `otp_verifications`, `audit_logs`):

```bash
mysql -u root -p < database/schema.sql
```

On Windows PowerShell:

```powershell
Get-Content database/schema.sql | mysql -u root -p
```

### 4. Configure Outbound SMTP

#### Option A: Gmail / Google Workspace (App Password)
1. Enable 2-Step Verification on the sending Google account.
2. Create an **App Password** under Google Account Security.
3. Set in `.env`:
   ```dotenv
   SMTP_HOST=smtp.gmail.com
   SMTP_PORT=587
   SMTP_ENCRYPTION=tls
   SMTP_USERNAME=certificates@sac.edu.ph
   SMTP_PASSWORD=xxxx-xxxx-xxxx-xxxx
   SMTP_FROM_EMAIL=certificates@sac.edu.ph
   SMTP_FROM_NAME="SAC Registrar & Certificates Office"
   ```

#### Option B: Microsoft 365 / Exchange Online
```dotenv
SMTP_HOST=smtp.office365.com
SMTP_PORT=587
SMTP_ENCRYPTION=tls
SMTP_USERNAME=certificates@sac.edu.ph
SMTP_PASSWORD=your-mailbox-or-app-password
SMTP_FROM_EMAIL=certificates@sac.edu.ph
SMTP_FROM_NAME="SAC Registrar & Certificates Office"
```

#### Option C: Local Development with Mailpit (Zero Real Emails Sent)
Run [Mailpit](https://mailpit.axllent.org/) locally (SMTP on `1025`, Web UI on `http://localhost:8025`) and set:
```dotenv
SMTP_HOST=127.0.0.1
SMTP_PORT=1025
SMTP_ENCRYPTION=none
SMTP_USERNAME=
SMTP_PASSWORD=
SMTP_FROM_EMAIL=certificates@sac.edu.ph
SMTP_FROM_NAME="SAC Registrar (Local Dev)"
```

### 5. Run the Application

#### Local Development (PHP Built-In Server)

Serve strictly from the `public/` directory so `.env`, `src/`, `storage/`, and `templates/` are never exposed:

```bash
php -S localhost:8000 -t public
```

Open:
- Student Claim Portal: `http://localhost:8000/`
- Public Verification Page: `http://localhost:8000/verify.php`
- Admin Login: `http://localhost:8000/admin/login.php`

#### Production Deployment (Apache VirtualHost)

Point `DocumentRoot` directly to the `public/` subdirectory and enable HTTPS:

```apache
<VirtualHost *:443>
    ServerName certificates.sac.edu.ph
    DocumentRoot /var/www/sak-cert-distributor/public

    <Directory /var/www/sak-cert-distributor/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Ensure storage/generated is writable by the web server user (e.g., www-data)
    ErrorLog ${APACHE_LOG_DIR}/sak-cert-error.log
    CustomLog ${APACHE_LOG_DIR}/sak-cert-access.log combined
</VirtualHost>
```

> The `.htaccess` files in the project root, `src/`, `storage/`, and `templates/` provide defense-in-depth if Apache is ever pointed above `public/`, but setting `DocumentRoot` to `public/` remains mandatory for production security.

Ensure the web server user has write permission to `storage/generated/`:

```bash
chmod 775 storage/generated
```

---

## Cloud & Container Deployment

### Quick Local Stack with Docker Compose + Mailpit

Boot the full PHP 8.2 + Apache app, MariaDB 10.11 (with `database/schema.sql` auto-imported), and Mailpit SMTP catcher in one command:

```bash
docker compose up --build
```

- **Portal:** `http://localhost:8000` (Admin login: `admin` / `ChangeMeNow!2026` — dev only)
- **Healthcheck:** `http://localhost:8000/health.php`
- **Mailpit Web Inbox (inspect real OTP & certificate PDF emails):** `http://localhost:8025`

Stop and remove containers:

```bash
docker compose down
```

### 1-Click Deploy on Render (Docker + `render.yaml`)

Click the **Deploy to Render** button at the top of this README or open:
`https://render.com/deploy?repo=https://github.com/kylho1231/sak-cert-distributor`

1. Render reads `render.yaml`, builds the production `Dockerfile`, binds Apache dynamically to Render's `PORT` (`10000`), and monitors `/health.php`.
2. Fill in the prompted `sync: false` environment variables:
   - `APP_URL`: your Render URL (e.g., `https://sak-cert-distributor.onrender.com`)
   - `ADMIN_PASSWORD_HASH`: raw bcrypt hash (`$2y$12$...`, **without** surrounding single quotes in the Render dashboard)
   - `SMTP_USERNAME` & `SMTP_PASSWORD`: your SMTP / App Password credentials
3. **Database mode:** `render.yaml` defaults to `DB_DRIVER=sqlite` (auto-initializes `storage/database.sqlite` on boot) for immediate free-tier preview. Because Render Free Tier disks are ephemeral across redeploys, for persistent production data attach a managed MySQL/MariaDB instance (e.g., Railway MySQL, Aiven, PlanetScale, or AWS RDS), import `database/schema.sql`, set `DB_DRIVER=mysql`, and add `MYSQL_URL=mysql://user:pass@host:3306/sak_cert_distributor`.

### Deploy on Railway (PHP + Managed MySQL)

1. In [Railway](https://railway.app/), create a **New Project → Deploy from GitHub Repo** and select `kylho1231/sak-cert-distributor`. Railway automatically detects `railway.json` and builds `Dockerfile` with `/health.php` healthchecks.
2. Click **+ New → Database → Add MySQL** in the same Railway project.
3. Import `database/schema.sql` into the Railway MySQL database (via Railway Query tab or `mysql "$MYSQL_PUBLIC_URL" < database/schema.sql`).
4. On the web service **Variables** tab, reference Railway's MySQL variables (`MYSQL_URL=${{MySQL.MYSQL_URL}}` — or `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD`, all auto-detected by `App\Database`) and set:
   - `APP_ENV=production`
   - `APP_URL=https://<your-service>.up.railway.app`
   - `APP_SECRET` (64-char random hex)
   - `DB_DRIVER=mysql`
   - `ADMIN_USERNAME=admin` and `ADMIN_PASSWORD_HASH` (raw bcrypt hash)
   - `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM_EMAIL`, `SMTP_FROM_NAME`

### Run Instantly in GitHub Codespaces

1. Open `https://github.com/kylho1231/sak-cert-distributor` → **Code → Codespaces → Create codespace on main**.
2. `.devcontainer/devcontainer.json` provisions PHP 8.2, runs `composer install`, and forwards port `8000`.
3. Create `.env` (or launch directly with zero-config SQLite):
   ```bash
   cp .env.example .env
   # Set DB_DRIVER=sqlite in .env for instant preview without external MySQL
   php -S 0.0.0.0:8000 -t public
   ```

---

## CSV Roster Format

Upload rosters from `/admin/dashboard.php`. Files must be UTF-8 `.csv` (up to 5 MB) with the following required header columns:

| Column | Required | Format / Validation Rules |
|---|---|---|
| `student_id` | Yes | Institutional student or participant ID (max 64 chars) |
| `full_name` | Yes | Recipient full name (supports UTF-8 including `Ñ`/`ñ`, max 255 chars) |
| `email` | Yes | Valid institutional email strictly ending in `@sac.edu.ph` (normalized lowercase) |
| `award_title` | Yes | Certificate / recognition title (max 255 chars) |
| `event_date` | Yes | ISO date `YYYY-MM-DD` (e.g., `2026-12-10`) |

### Sample CSV

```csv
student_id,full_name,email,award_title,event_date
2026-00101,Ma. Peñalosa Niño-Dela Cruz,ma.nino@sac.edu.ph,"Career Ready: Creating Resumes and Application Letters.",2026-08-28
2026-00102,Juan Carlos Mendoza,juan.mendoza@sac.edu.ph,"Career Ready: Creating Resumes and Application Letters.",2026-08-28
2026-00103,Sofia Andrea Villanueva,sofia.villanueva@sac.edu.ph,"Career Ready: Creating Resumes and Application Letters.",2026-08-28
```

- **Upsert behavior:** Existing `@sac.edu.ph` emails update `student_id`, `full_name`, `award_title`, and `event_date` while preserving their existing `certificate_code` and `status`. New emails receive a unique `certificate_code` and `status = 'pending'`.
- **Fault tolerance:** Invalid or non-`@sac.edu.ph` rows are skipped and reported individually with row number and reason without aborting valid rows in the file.

---

## Coordinate Calibration Guide (`/admin/calibrate.php`)

1. The repository ships pre-calibrated for the official St. Anthony's College ITE Seminar template (`templates/certificate_base.pdf`, US Letter Landscape `279.4 × 215.9 mm`, with `PDF_SHOW_AWARD=false` and `PDF_SHOW_DATE=false` because the seminar title and August 28, 2026 date are pre-printed). To use a custom artwork, replace `templates/certificate_base.pdf` (see [templates/README.md](templates/README.md) for PDF 1.4 export instructions).
2. Log in to `/admin/login.php` and navigate to **Coordinate Calibrator** (`/admin/calibrate.php`).
3. Keep the **10mm Debug Grid** toggled **ON** to inspect exact millimeter X/Y coordinates and alignment crosshairs on the live embedded PDF.
4. Test long names and Filipino characters (default sample: `Ma. Peñalosa Niño-Dela Cruz`) and tune:
   - `PDF_SHOW_AWARD`, `PDF_SHOW_DATE`, `PDF_FONT_FAMILY`
   - `PDF_NAME_Y`, `PDF_NAME_FONT_SIZE`, `PDF_NAME_COLOR`
   - `PDF_AWARD_Y`, `PDF_AWARD_FONT_SIZE`, `PDF_AWARD_COLOR` (when `PDF_SHOW_AWARD=true`)
   - `PDF_DATE_Y`, `PDF_DATE_FONT_SIZE`, `PDF_DATE_COLOR` (when `PDF_SHOW_DATE=true`)
   - `PDF_CODE_X`, `PDF_CODE_Y`, `PDF_CODE_FONT_SIZE`, `PDF_CODE_COLOR`
   - `PDF_QR_X`, `PDF_QR_Y`, `PDF_QR_SIZE`
5. Click **Copy `.env` Calibration Snippet**, paste it into `.env`, set `PDF_DEBUG_GRID=false`, and delete cached PDFs in `storage/generated/` if you want previously generated files to pick up the new layout.

---

## Running Automated Tests

```bash
composer test
# or directly:
vendor/bin/phpunit
```

---

## Security Checklist

Before deploying to production, verify every control below:

- [ ] **DocumentRoot Isolation:** Web server points directly to `public/`; `.htaccess` blocks `.env`, `src/`, `storage/`, `templates/`, `database/`, and `vendor/`.
- [ ] **Unique Secrets:** `APP_SECRET` is a newly generated 64-char random hex string; `ADMIN_PASSWORD_HASH` uses a strong bcrypt hash (never the `.env.example` password).
- [ ] **HTTPS / TLS:** `APP_URL` uses `https://` and HSTS/TLS is enabled at the web server or reverse proxy so secure session cookies are enforced.
- [ ] **Strict Domain Enforcement:** `ALLOWED_EMAIL_DOMAIN=sac.edu.ph` rejects all external domains and subdomains on both client and server.
- [ ] **OTP Hardening:** 6-digit OTPs are generated via `random_int()`, stored strictly as `password_hash()` digests, expire after `OTP_EXPIRY_MINUTES`, lock out after `OTP_MAX_VERIFY_ATTEMPTS`, and rate-limit per email (`OTP_MAX_REQUESTS_WINDOW` per `OTP_RATE_WINDOW_MINUTES`).
- [ ] **Signed Private Downloads:** Generated PDFs stay outside `public/` in `storage/generated/`; `public/api/download.php` validates HMAC-SHA256 tokens (with expiration) or an active admin session, and enforces `realpath()` prefix checks against path traversal.
- [ ] **CSRF & Session Security:** Admin sessions use `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `session_regenerate_id(true)` on login, and constant-time (`hash_equals`) CSRF validation on all admin POST actions.
- [ ] **SQL Injection & XSS Prevention:** All database queries use PDO prepared statements (`ATTR_EMULATE_PREPARES => false`); all rendered values escape HTML via `Validator::escape()`.
- [ ] **Database Least Privilege:** Production `DB_USER` has only `SELECT, INSERT, UPDATE` (no `DROP`/`ALTER`/`FILE` privileges) on `sak_cert_distributor`.
- [ ] **Debug Flags Off:** `APP_ENV=production` and `PDF_DEBUG_GRID=false` in `.env`; PHP `display_errors=Off` in production `php.ini`.
