# MetalIndex Backend (Laravel REST API)

The REST API for **MetalIndex**. The React + Vite frontend in `frontend/` reaches it at
`/api/v1` through the Vite dev-server proxy (`http://localhost:5173/api/v1`), which forwards to
Laravel on `http://127.0.0.1:8000`.

Built so far:

- **STEP 03:** project setup, versioned routing, validation, centralized JSON errors, CORS, and
  the metals / standards reference data.
- **STEP 05:** the full database foundation: 28 models and 31 migrations for organizations,
  projects, sampling, laboratory measurements, QA/QC, standards, pollution indices, datasets,
  analyses, research notes, reports and audit logs. See **[DATABASE.md](DATABASE.md)**.
- **STEP 04:** MySQL 8.4 and phpMyAdmin in Docker, and Laravel Sanctum authentication:
  registration, login, logout, email verification, password reset, profile and password
  changes, server-side sessions, and protected routes.

- **STEP 06:** user and role management: permissions enforced on every route, invitations, role
  requests, account status, login history, devices, activity log and CSV exports. See
  **[ACCESS.md](ACCESS.md)**.
- **STEP 07:** organizations with members, departments, teams and settings. See
  **[ORGANIZATIONS.md](ORGANIZATIONS.md)**.
- **STEP 08:** isolation of organizations, projects and people, and the research API: projects,
  sampling, laboratory, results, QA/QC, indices, statistics, maps, datasets and reports. See
  **[TENANCY.md](TENANCY.md)**.
- **STEP 09:** project management: status rules, objectives, study area, researchers, timeline and
  import. See **[PROJECTS.md](PROJECTS.md)**.
- **STEP 10:** sampling sites: site IDs, coordinates, depths, photos, notes, import and export. See
  **[SITES.md](SITES.md)**.
- **STEP 11:** sampling plans: point generation, versions, approval, schedule and exports. See
  **[SAMPLING.md](SAMPLING.md)**. Plans with more than 1,000 points need `php artisan queue:work`.
- **STEP 12:** map layers, project and organization maps, search, uploads and site surroundings. See
  **[MAPS.md](MAPS.md)**. Needs MySQL and the import of the map data.
- **STEP 13:** spatial analyses with live updates over WebSockets. See **[SPATIAL.md](SPATIAL.md)**. Needs Python, a
  queue worker and `php artisan reverb:start`.
- **STEP 14:** samples: IDs, field record, containers, preservation rules, status workflow, import and live updates. See
  **[SAMPLES.md](SAMPLES.md)**. Live updates need a worker for the queue `live`.
- **STEP 15:** tracking codes, labels, scanning, custody events, check lists and the tracking board. See
  **[TRACKING.md](TRACKING.md)**. Labels need the Python packages in `labels/requirements.txt`.
- **STEP 16:** field data collection: offline visits, sync, field notes, signatures, checks, field monitor and PDF. See
  **[FIELD.md](FIELD.md)**. The PDF needs a worker for the queue `default`.
- **STEP 17:** chain of custody: transfers with acceptance, laboratory receipt, storage, analysis use, disposal, verifiable
  history, problems, custody board and PDF. See **[CUSTODY.md](CUSTODY.md)**. Reminders need `php artisan schedule:work`.
- **STEP 18:** metals with sources, forms, units, groups and target metals. See **[METALS.md](METALS.md)**.
- **STEP 19:** laboratories: people, authorizations, instruments, methods, accreditation, reports and capability search. See
  **[LABORATORY.md](LABORATORY.md)**. Reminders need `php artisan schedule:work`.

Paths in this guide are relative to `backend/` unless they start with another folder.

| | |
|---|---|
| Framework | Laravel 12 (PHP 8.2+), Laravel Sanctum 4 (cookie-based SPA authentication) |
| Database | MySQL 8.4 in Docker (`utf8mb4_unicode_ci`), managed with phpMyAdmin |
| Mail (development) | Mailpit in Docker catches every email |
| Tests | PHPUnit 11: SQLite in-memory by default; MySQL `metalindex_testing` optional |

---

## 1. Install and run

### Prerequisites

- PHP 8.2+ with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `ctype`, `tokenizer`, `xml`,
  `bcmath` and `curl` (XAMPP's PHP works).
- Composer 2.
- Docker Desktop with Docker Compose v2.

### Local services (Docker)

`docker-compose.yml` in the repository root runs the database infrastructure. From there:

```bash
cp .env.example .env              # PowerShell: Copy-Item .env.example .env
docker compose up -d              # start MySQL, phpMyAdmin and Mailpit
docker compose ps                 # all three should be "healthy" / "running"
docker compose logs -f mysql      # follow the MySQL log (Ctrl+C to stop following)
```

| Service | Container | URL / connection | Login |
|---|---|---|---|
| MySQL 8.4 | `metalindex_mysql` | `127.0.0.1:3307` (container port 3306) | `root` / `root123` |
| phpMyAdmin | `metalindex_phpmyadmin` | <http://127.0.0.1:8080/> | `root` / `root123` |
| Mailpit | `metalindex_mailpit` | inbox <http://127.0.0.1:8025>, SMTP `127.0.0.1:1025` | none |

- **Data persists.** Data lives in the named volume `metalindex_mysql_data` and survives
  `docker compose down` and restarts. Only `docker compose down -v` deletes it.
- **Test database.** On first start, `docker/mysql/init/` creates a second, empty database,
  `metalindex_testing`, for automated tests.
- **Restarts.** All containers use `restart: unless-stopped`. phpMyAdmin waits for the MySQL
  health check before it starts.
- **Local access only.** Ports are published on `127.0.0.1` only, so the development database
  is not reachable from the network.
- **Development credentials only.** `root123` is for local development. Never use it on a
  server.

Check MySQL from a terminal:

```bash
docker exec -it metalindex_mysql mysql -uroot -proot123
```

```sql
SHOW DATABASES;
USE metalindex;
SHOW TABLES;
```

### Laravel

```bash
cd backend
composer install
cp .env.example .env              # PowerShell: Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed        # tables + reference data: roles, permissions, 12 metals, 8 indices, 2 standards (19 values)
php artisan serve                 # http://127.0.0.1:8000
```

`.env.example` is already set up for the Docker services:

```env
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=metalindex
DB_USERNAME=root
DB_PASSWORD=root123
```

If Laravel later runs inside Docker as well, use `DB_HOST=mysql` and `DB_PORT=3306`.

Check that it works: <http://127.0.0.1:8000/api/v1/health>

```json
{
  "success": true,
  "message": "MetalIndex API is running successfully",
  "data": {
    "application": "MetalIndex",
    "version": "1.0.0",
    "status": "healthy",
    "api_version": "v1",
    "timestamp": "2026-12-23T16:00:00+06:00",
    "checks": { "database": { "status": "up", "latency_ms": 2.1 } }
  }
}
```

If the database is unreachable, the same endpoint answers **503**, with `"status": "degraded"`
and `"database": {"status": "down"}`.

### Creating an administrator

Public registration always creates a **Viewer**. An optional `requested_role` only opens a role
request for the administrators, and `admin` is refused. Register the
first account, open the link in the verification email, then promote it on the server:

```bash
php artisan metalindex:make-admin someone@example.org
```

After that, administrators invite and promote people in the web app.

### Scheduler

Four jobs run on a schedule: starting lost spatial calculations again (every minute), lifting ended
suspensions and closing finished support visits (every 5 minutes), and deleting old login history (daily). In development run `php artisan schedule:work`. On a server add one cron entry:

```cron
* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
```

Without the scheduler, an ended suspension is still lifted when the user logs in, and a support visit
still gives no access after its end.

### Upgrading from STEP 05

```bash
php artisan migrate
php artisan db:seed --class=PermissionSeeder
php artisan db:seed --class=RoleSeeder
```

Existing users stay active and keep exactly one role: `super_admin` becomes `admin`, `reviewer`
becomes `viewer`, users without a role become `viewer`, and of several roles the most powerful one
is kept. The previous roles are written to the activity log.

### Upgrading from STEP 06

```bash
php artisan migrate
```

Existing organization links become memberships; an Administrator then assigns the Owners. See
[ORGANIZATIONS.md](ORGANIZATIONS.md#11-upgrading-from-step-06).

### Upgrading from STEP 07

Make a backup, then:

```bash
php artisan migrate
php artisan metalindex:check-tenancy
```

Every record gets its organization. Duplicate codes stop the migration before anything changes. See
[TENANCY.md](TENANCY.md#10-upgrade-from-step-07).

### Useful commands

| Command | Purpose |
|---|---|
| `php artisan serve` | Run the development server (port 8000) |
| `php artisan migrate` | Apply new migrations |
| `php artisan migrate:fresh --seed` | Drop all tables, rebuild and reseed (**destroys data**) |
| `php artisan db:seed` | Re-run seeders (idempotent) |
| `php artisan route:list --path=api` | Show registered API routes |
| `php artisan test` | Run the automated tests |
| `php artisan metalindex:make-admin {email}` | Promote an existing, verified account to administrator |
| `php artisan metalindex:lift-suspensions` | Reactivate accounts whose suspension has ended (scheduled) |
| `php artisan metalindex:end-support-visits` | Close support visits whose time is over (scheduled) |
| `php artisan metalindex:spatial-recover` | Start spatial calculations again that were lost with their worker (scheduled) |
| `php artisan queue:work --queue=spatial-fast,default,spatial --sleep=1` | Run the queue: spatial analyses, long imports, large sampling plans |
| `php artisan queue:work --queue=live --sleep=0.2` | Send the live messages, in a worker of its own |
| `php artisan reverb:start` | WebSocket server of the live updates (port 8090) |
| `php artisan metalindex:install-metals --checked-by={email}` | Add the standard metals with their sources. Never replaces what a person changed |
| `php artisan metalindex:check-tenancy` | Report records without an organization or linked across organizations. Changes nothing |
| `php artisan config:clear` | Reload `.env` after editing it if config was cached |

---

## 2. Environment variables

All configuration lives in `.env`, which is never committed. `.env.example` documents every
key, and `.env.example` in the repository root holds the Docker Compose settings.

| Key | Default (`.env.example`) | Meaning |
|---|---|---|
| `APP_URL` | `http://127.0.0.1:8000` | Backend URL |
| `APP_TIMEZONE` | `Asia/Dhaka` | Application timezone |
| `APP_VERSION` | `1.0.0` | Release version reported by `/health` |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `3307` | Docker MySQL as seen from the host |
| `DB_CONNECT_TIMEOUT` | `5` | Seconds before an unreachable database fails with a 503 |
| `FRONTEND_URL` | `http://localhost:5173` | React app; links in emails open pages here |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:5173,127.0.0.1:5173` | Hosts that get cookie/session authentication |
| `AUTH_REQUIRE_VERIFIED_EMAIL_FOR_LOGIN` | `false` | `true`: unverified accounts cannot log in. `false`: they can, but research modules still require verification |
| `AUTH_LOGIN_MAX_ATTEMPTS` / `AUTH_LOGIN_DECAY_SECONDS` | `5` / `60` | Failed logins per email + IP before a temporary lockout |
| `AUTH_VERIFICATION_EXPIRE` | `60` | Minutes a verification link is valid |
| `AUTH_PASSWORD_RESET_EXPIRE` | `60` | Minutes a password-reset link is valid |
| `AUTH_INVITATION_EXPIRE_DAYS` | `7` | Days an invitation link is valid |
| `ORGANIZATION_INVITATIONS_PER_HOUR` | `30` | Invitations one organization may send per hour |
| `ORGANIZATION_SUPPORT_MINUTES` | `60` | Minutes a visit of a platform Administrator lasts (5 to 480) |
| `ORGANIZATION_FILE_LINK_MINUTES` | `5` | Minutes a download link is valid (1 to 60) |
| `AUTH_LOGIN_HISTORY_MONTHS` | `12` | Months the login history is kept |
| `SESSION_DRIVER` | `database` | Server-side sessions in the `sessions` table |
| `SESSION_LIFETIME` | `120` | Minutes of inactivity before a session expires |
| `SESSION_SECURE_COOKIE` | `false` | `true` on HTTPS; defaults to `true` when `APP_ENV=production` |
| `SESSION_HTTP_ONLY` / `SESSION_SAME_SITE` | `true` / `lax` | Cookie flags |
| `MAIL_MAILER` / `MAIL_HOST` / `MAIL_PORT` | `smtp` / `127.0.0.1` / `1025` | Mailpit. Use `MAIL_MAILER=log` to write mails to `storage/logs` instead |
| `API_RATE_LIMIT` | `240` | Requests per minute per user, or per IP for guests (all API routes). One page needs up to 5, twice as many with the Vite dev server |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:5173,http://127.0.0.1:5173` | Exact frontend origins, when the API is called cross-origin |
| `UPLOAD_MAX_KB` | `10240` | Maximum dataset upload size |
| `BROADCAST_CONNECTION`, `REVERB_*`, `SPATIAL_*` | see [SPATIAL.md](SPATIAL.md#2-settings) | Live updates and limits of the spatial analyses |

---

## 3. Authentication

MetalIndex uses **Laravel Sanctum's first-party SPA authentication**:

- **Sessions, not tokens.** The browser holds an `HttpOnly` session cookie. No token is ever
  handed to JavaScript or stored in `localStorage`.
- **CSRF protection.** `GET /sanctum/csrf-cookie` sets a readable `XSRF-TOKEN` cookie. The SPA
  echoes it in the `X-XSRF-TOKEN` header (axios does this automatically). State-changing
  requests without a valid token get **419**.
- **Same site.** Cookies only work when the SPA and the API share a site. In development the
  Vite dev server proxies `/api` and `/sanctum` to Laravel, so everything is first-party to
  `localhost:5173`.
- **Which requests get a session.** Only requests whose `Origin`/`Referer` is listed in
  `SANCTUM_STATEFUL_DOMAINS`. Login and registration from any other origin get **400**.

### Endpoints

Base URL: `/api/v1`

| Method | Endpoint | Access | Description |
|---|---|---|---|
| POST | `/auth/register` | public | Create an account (Viewer role, `pending` until verified). Optional `requested_role` (`viewer`, `lab_analyst`, `researcher`, `project_manager`) opens a role request. Sends the verification email and signs in, unless the login policy requires verification first |
| POST | `/auth/login` | public | `email`, `password`, `remember`. Returns the user |
| POST | `/auth/forgot-password` | public | `email`. Always the same 200 answer (no account enumeration). The email is sent after the response |
| POST | `/auth/reset-password` | public | `token`, `email`, `password`, `password_confirmation` |
| GET | `/auth/email/verify/{id}/{hash}?expires=..&signature=..` | public (signed link) | Verifies the email address |
| POST | `/auth/logout` | signed in | Ends the session and issues a new CSRF token |
| GET | `/auth/me` | signed in | Current user |
| PUT | `/auth/profile` | signed in | `name`, `organization`, `department`, `country`, `research_field`, `orcid` |
| PUT | `/auth/change-password` | signed in | `current_password`, `password`, `password_confirmation`. Signs out all other sessions |
| POST | `/auth/email/verification-notification` | signed in | Resends the verification email |
| POST / DELETE | `/auth/email` | signed in | `email`, `current_password`: request a new address / cancel the request |
| GET | `/auth/email/change/{id}/{hash}?expires=..&signature=..` | public (signed link) | Confirms the new address |
| POST / DELETE | `/auth/profile/photo` | signed in | `photo` (multipart; JPG, PNG or WebP up to 2 MB) / remove it |
| GET | `/auth/access` | signed in | Own role and its permissions, grouped |
| GET | `/auth/login-history` | signed in | Own sign-ins |
| GET / DELETE | `/auth/devices` | signed in | Signed-in devices / sign out all others |
| DELETE | `/auth/devices/{device}` | signed in | Sign out one other device |
| GET / POST | `/auth/role-requests` | signed in | Own requests and the roles that can be requested / `role`, `reason` |
| POST | `/auth/invitations/lookup` | public | `token`. Returns the invited email address, role, organization and whether the address has an account (`has_account`); **410** if the link is not valid |
| POST | `/auth/invitations/accept` | public | `token`, `name`, `password`, `password_confirmation`, `organization`, `department`, `country`. Creates the account and signs in |

Registration example:

```json
{
  "name": "Researcher Name",
  "email": "researcher@example.com",
  "password": "StrongPassword123!",
  "password_confirmation": "StrongPassword123!",
  "organization": "Environmental Research Institute",
  "department": "Environmental Science",
  "country": "BD"
}
```

`country` is an ISO 3166-1 alpha-2 code (`BD`, `NP`, `IN`, ...). `department` is optional.

The user object returned by `/auth/me`, `/auth/login` and `/auth/register` contains `id`,
`name`, `email`, `organization`, `department`, `country`, `research_field`, `orcid`, `photo_url`,
`pending_email`, `role`, `role_label`, `permissions`, `status`, `email_verified`,
`email_verified_at`, `last_login_at` and `created_at`. It never contains the
password hash, the remember token or any session data.

### Email flows

| Email | Link opens | The page then calls |
|---|---|---|
| Verify your email address | `FRONTEND_URL/verify-email?id&hash&expires&signature` | `GET /auth/email/verify/{id}/{hash}?expires&signature` |
| Reset your password | `FRONTEND_URL/reset-password?token&email` | `POST /auth/reset-password` |
| You are invited to MetalIndex | `FRONTEND_URL/accept-invitation#token=..` (the part after `#` never reaches a server log) | `POST /auth/invitations/lookup`, then `/accept` |
| Confirm your new email address | `FRONTEND_URL/verify-email?change=1&id&hash&expires&signature` | `GET /auth/email/change/{id}/{hash}?expires&signature` |
| Your email address was changed | (security notice to the old address) | |
| Your password was changed | (security notice after a change or reset) | |

- **Verification links** are signed: the signature covers the path, user ID, email hash and
  expiry. They expire after `AUTH_VERIFICATION_EXPIRE` minutes. Tampered, expired and
  wrong-address links get **403** with a message saying which problem it is.
- **Reset tokens** are stored hashed, work once and expire after `AUTH_PASSWORD_RESET_EXPIRE`
  minutes. A successful reset also verifies the email address, because the link was
  delivered there, and signs out every session.
- **Branding:** dark teal header, olive-green buttons. The theme lives in
  `resources/views/vendor/mail/html/themes/metalindex.css`. Open the Mailpit inbox
  (<http://127.0.0.1:8025>) to see them.

### Access to routes

| Routes | Requirement | Otherwise |
|---|---|---|
| `GET /health`, `GET /metals`, `GET /standards` | none | |
| `/auth/*` (signed-in endpoints above) | `auth:sanctum` | 401 |
| `/organizations/..` | `auth:sanctum` + `verified` + `X-Organization-Id` + the organization policy | 400 / 401 / 403 / 404 |
| `/users`, `/roles`, `/invitations`, `/role-requests`, `/activity-logs`, `/login-history` | `auth:sanctum` + `verified` + the permission in [section 4](#user-and-role-management) | 401 / 403 |
| Everything in [Research](#research) | `auth:sanctum` + `verified` + `X-Organization-Id` + access to the project + the permission | 400 / 401 / 403 / 404 |
| `POST/PUT/PATCH/DELETE /metals` | `auth:sanctum` + `verified` + `can:metals.manage` | 401 / 403 |
| `/organization-metals`, `/metal-groups` | `auth:sanctum` + `verified` + `X-Organization-Id` + the metal policy | 400 / 401 / 403 / 404 |

Authentication (who you are) and authorization (what you may do) stay separate. The roles, every
permission and the protection rules are described in [ACCESS.md](ACCESS.md).

### Security measures

| Area | Implementation |
|---|---|
| Passwords | Bcrypt (12 rounds). Policy: 12+ characters, mixed case, number, symbol; production also rejects breached passwords (HaveIBeenPwned k-anonymity) |
| Login | Generic error for wrong email *and* wrong password. Dummy hash check so response time does not reveal accounts. Lockout after 5 failures per email + IP (429 with `Retry-After`). Suspended and deactivated accounts refused, with the reason shown only after the correct password |
| Account status | Checked on every signed-in request; blocking an account ends all its sessions and tokens |
| Administrator changes | Current password needed to change role permissions, or to give or remove the administrator role |
| Rate limits | `auth` 10/min per IP; `password-reset` 5/min per IP and 10/hour per email; `verification` 6/min per user; invitations 20/min; role requests 5/hour; actions that ask for the password 10/min; profile photos 600/min; paper search 20/min; all API routes `API_RATE_LIMIT` |
| Sessions | Database sessions; ID regenerated at login (prevents session fixation); invalidated at logout; other sessions ended on password change and reset; `HttpOnly`, `SameSite=Lax`, `Secure` in production |
| CSRF | Sanctum + `ValidateCsrfToken` on every stateful state-changing request |
| Mass assignment | `role`, `status` and `email_verified_at` are not fillable; unknown request fields are dropped by Form Requests |
| Errors | Central JSON renderer, no SQL, paths or stack traces outside local debug mode |

---

## 4. Other API endpoints

| Method | Endpoint | Description |
|---|---|---|
| GET | `/health` | API and database status (200 or 503) |
| GET | `/metals` | Standard metals with the source of every value. `?search=`, `?type=`, `?state=`, `?missing=`, `?is_active=`, `?page=`, `?per_page=` (max 100) |
| GET | `/metals/{id}` | One metal with its sources and standard limits |
| POST | `/metals` | Add a standard metal: identity, `default_units`, `values` with their sources, `reason`. Admin |
| PUT/PATCH | `/metals/{id}` | The whole metal with `version` and `reason`. Admin |
| DELETE | `/metals/{id}` | Always refused: standard metals are archived (`POST /metals/{id}/archive`), never deleted |
| * | `/organization-metals`, `/metal-groups`, `/projects/{id}/target-metals` | Metals inside an organization, see [METALS.md](METALS.md#12-api-reference) |
| GET | `/standards` | Standards (source documents) with their limits. `?standard_type=`, `?status=`, `?authority=`, `?metal_id=`, `?medium=` |
| GET | `/standards/{id}` | One standard with all its limits |

Since STEP 05 a standard is a source document (WHO guidelines, a background-value set) and its
values are `limits`; limit values are decimal strings exactly as stored. Standards are read-only
until the Standards Database phase adds management endpoints.

### Research

All paths need the header `X-Organization-Id` ([TENANCY.md](TENANCY.md#2-how-a-request-is-isolated)). Records of
other organizations and of projects the person is not in answer 404.

Sampling sites, sampling plans, samples and maps have their own endpoints: [SITES.md, section 14](SITES.md#14-api-reference),
[SAMPLING.md, section 16](SAMPLING.md#16-api-reference), [SAMPLES.md, section 14](SAMPLES.md#14-api-reference), [TRACKING.md, section 14](TRACKING.md#14-api-reference), [FIELD.md, section 17](FIELD.md#17-api-reference),
[CUSTODY.md, section 19](CUSTODY.md#19-api-reference), [LABORATORY.md, section 14](LABORATORY.md#14-api-reference),
[MAPS.md, section 10](MAPS.md#10-api-reference) and [SPATIAL.md, section 10](SPATIAL.md#10-api-reference). The other 14
modules share the same six:

| Method | Path | Description |
|---|---|---|
| GET | `/{module}` | List. `?search=`, `?page=`, `?per_page=` (max 100) and the filters of the module |
| POST | `/{module}` | Create. A missing code is made automatically |
| GET | `/{module}/export` | CSV with the same filters |
| GET PUT DELETE | `/{module}/{id}` | Open, change, archive or delete |

| Module | Filters |
|---|---|
| `projects` | See [PROJECTS.md](PROJECTS.md#11-api-reference), also for its objectives, study area, people and milestones |
| `sample-transfers` (read only, see [CUSTODY.md](CUSTODY.md#19-api-reference)), `laboratories`, `instruments` and `analytical-methods` (list and export only, see [LABORATORY.md](LABORATORY.md#14-api-reference)), `qaqc-records`, `datasets`, `reports`, `research-notes`, `citations`, `tasks` | `project_id` where the record has a project; the rest is in `app/Support/Research/ResearchModules.php` |
| `measurements` | `project_id`, `sample_id`, `heavy_metal_id`, `laboratory_id`, `measurement_status`, `validation_status` |
| `analyses` | `project_id`, `analysis_type` |
| `index-results` | `project_id`, `analysis_id`, `pollution_index_id`, `sample_id`. Created only by `/index-runs` |

| Method | Endpoint | Description |
|---|---|---|
| POST | `/measurements/import` | `project_id`, `file` (CSV, 1000 rows). All or nothing; errors name the row |
| POST | `/measurements/{id}/sign-off`, `/review` | Analyst signs off; manager approves, rejects or flags. Only approved results are used in calculations |
| POST | `/qaqc-records/{id}/review`, `/tasks/{id}/done` | |
| POST | `/reports/{id}/refresh`, `/submit`, `/review` | Draft, review, published |
| GET | `/reports/{id}/export` | The report as a file |
| POST GET | `/datasets/{id}/versions`, `/datasets/{id}/download` | Every version is kept |
| POST | `/analyses`, `/analyses/{id}/run` | Descriptive statistics, correlation, trend, prediction, spatial. A new run is a new version |
| POST | `/index-runs` | `project_id`, `medium`, `standard_id`. Pollution indices of the approved results |
| GET | `/compare` | `medium`, `group_by` |
| GET | `/gis`, `/gis/export` | `metal`, `medium`. Sites with means |
| GET | `/research/summary`, `/research/overview` | Numbers and charts of the dashboard |
| GET | `/reviews`, `/anomalies` | What waits for the person; unusual results |
| GET POST | `/notifications`, `/notifications/read` | Own messages of this organization |
| GET PUT | `/auth/notification-preferences` | Which messages the person wants |
| GET POST DELETE | `/attachments`, `/attachments/{id}` | `type`, `id`, `file` |
| GET | `/attachments/{id}/link` | A signed link, valid for 5 minutes |
| GET | `/papers` | `?search=`. Sends only the search words to OpenAlex |

Organizations, members, departments, teams, settings and organization invitations:
[ORGANIZATIONS.md, section 10](ORGANIZATIONS.md#10-api-reference).

### User and role management

| Method | Endpoint | Permission | Description |
|---|---|---|---|
| GET | `/users` | `users.view` | `?search=`, `?role=`, `?status=`, `?sort=name\|email\|status\|created_at\|last_login_at`, `?direction=`, `?page=`, `?per_page=` |
| GET | `/users/summary` | `users.view` | Users by role and status, open requests and invitations, failed logins in 24 hours |
| GET | `/users/export` | `users.export` | CSV with the filters of the list |
| GET | `/users/{id}` | `users.view` | One user, with `abilities`: what the caller may do with this account |
| GET | `/users/{id}/photo` | own photo or `users.view` | Profile photo |
| PUT | `/users/{id}` | `users.update` | Profile fields |
| PUT | `/users/{id}/role` | `users.assign_role` | `role`, `reason`, `current_password` (when the administrator role is involved) |
| POST | `/users/{id}/activate` | `users.activate` | `reason` (optional) |
| POST | `/users/{id}/suspend` | `users.suspend` | `reason`, `suspended_until` (optional) |
| POST | `/users/{id}/deactivate` | `users.deactivate` | `reason` |
| POST | `/users/{id}/force-logout` | `users.force_logout` | `reason` (optional) |
| POST | `/users/{id}/password-reset` | `users.send_password_reset` | Emails a reset link |
| GET | `/roles` | `roles.view` | Roles, permissions and locked cells of the matrix |
| PUT | `/roles/{slug}/permissions` | `roles.update` | `permissions[]`, `reason`, `current_password`, `loaded_permissions[]` (optional: **409** if the role changed since it was loaded) |
| POST | `/roles/{slug}/reset` | `roles.update` | Default permissions. `reason`, `current_password` |
| GET / POST | `/invitations` | `users.invite` | List (`?search=`, `?status=`) / `email`, `role`, `current_password` (for administrators) |
| POST | `/invitations/{id}/resend`, `/invitations/{id}/cancel` | `users.invite` | New link / cancel |
| GET | `/role-requests` | `role_requests.review` | `?status=` |
| POST | `/role-requests/{id}/approve`, `/role-requests/{id}/reject` | `role_requests.review` | `note` (needed to reject) |
| GET | `/activity-logs`, `/activity-logs/actions` | `activity_logs.view` | `?user=`, `?user_id=`, `?subject_user_id=`, `?action=`, `?from=`, `?to=` |
| GET | `/activity-logs/export` | `activity_logs.export` | CSV with the same filters |
| GET | `/login-history` | `login_history.view` | `?user=`, `?user_id=`, `?result=success\|failed`, `?from=`, `?to=` |

### Response format

Success:

```json
{ "success": true, "message": "Login successful.", "data": { "user": { "id": 1, "name": "..." } } }
```

Lists add `meta` (`current_page`, `per_page`, `total`, `last_page`, `from`, `to`) and `links`.

Error:

```json
{
  "success": false,
  "message": "Validation failed",
  "errors": { "email": ["An account with this email address already exists."] }
}
```

| Status | When |
|---|---|
| 400 | Malformed JSON body; login/registration from a non-SPA origin |
| 401 | Not signed in (`"Unauthenticated. Please log in to continue."`), or the account was blocked during the session |
| 403 | Signed in but not allowed: unverified email, not an administrator, suspended account, invalid or expired verification link |
| 404 | Unknown endpoint, or the resource does not exist (`"Metal not found."`) |
| 405 | HTTP method not supported by the endpoint |
| 409 | Duplicate record, or the record is still referenced by others |
| 410 | Invitation link expired, used, cancelled or replaced |
| 419 | CSRF token missing or expired (refresh `/sanctum/csrf-cookie` and retry) |
| 422 | Validation failed (per-field `errors`), wrong credentials, invalid reset token |
| 429 | Rate limit exceeded (`Retry-After` header) |
| 500 | Unexpected server error (generic message) |
| 501 | Research module not implemented yet |
| 503 | Database or mail service unavailable |

With `APP_DEBUG=true` **and** a non-production `APP_ENV`, server errors also carry a `debug`
block for developers. Production never shows it, even if debug is switched on by mistake.

### Validation rules

Form Requests in `app/Http/Requests` validate every input. The reusable rule sets in
`app/Support/CommonRules.php` make sure the same kind of value is validated the same way
everywhere:

| Rule set | Checks |
|---|---|
| `email()` | RFC-compliant address, max 255 chars (no DNS lookup) |
| `password()` | 12+ chars, mixed case, number, symbol; production also rejects breached passwords |
| `personName()` | 2..255 printable characters, no `<` or `>` |
| `countryCode()` | ISO 3166-1 alpha-2, upper case |
| `latitude()` / `longitude()` | WGS 84 decimal degrees, -90..90 / -180..180 |
| `concentration()` | Numeric, decimal notation, not negative, at most 1,000,000 and 6 decimals |
| `concentrationUnit()` | `mg/L`, `ug/L`, `mg/kg`, `ug/g` |
| `pastDate()` | `YYYY-MM-DD`, not in the future |
| `datasetFile()` | CSV/TXT/XLSX/XLS up to `UPLOAD_MAX_KB` |
| `perPage()` | 1..100 |

---

## 5. Project structure

```text
backend/
├── app/
│   ├── Console/Commands/           MakeAdmin, LiftEndedSuspensions, EndSupportVisits, CheckTenancy
│   ├── Enums/                      UserRole, UserStatus, ConcentrationUnit, EnvironmentalMedium, ReferenceType
│   ├── Exceptions/                 ApiException, ApiExceptionRenderer (every exception -> JSON)
│   ├── Http/
│   │   ├── Controllers/Api/V1/     Health, Metal, Standard, Attachment
│   │   │   ├── Project/            Project, ProjectPlan (objectives, study area, milestones), ProjectMember
│   │   │   ├── Samples/            Sample, SamplePhoto, SampleTransfer (CSV), SavedFilter, PreservationRule
│   │   │   ├── Custody/            Transfer, Receipt, Storage, ContainerWork, LaboratoryTeam, CustodyRecord
│   │   │   ├── Laboratory/         Laboratory, LaboratoryPeople, Instrument, Method, Accreditation, LaboratoryReport, LaboratoryFile
│   │   │   ├── Research/           Record (14 modules), Workflow, Analysis, Import, Workspace
│   │   │   ├── Access/             User, Role, Invitation, RoleRequest, AccessLog
│   │   │   ├── Organization/       Organization, Member, Department, Team, Setting, Invitation, MyOrganization
│   │   │   └── Auth/               AuthController, AccountController, EmailVerificationController, PasswordResetController
│   │   ├── Middleware/             ForceJsonResponse, EnsureValidJsonPayload, SecurityHeaders, EnsureAccountIsActive, ResolveOrganization
│   │   ├── Requests/Auth/          Register, Login, ForgotPassword, ResetPassword, UpdateProfile, ChangePassword
│   │   ├── Resources/              UserResource, MetalResource, StandardResource
│   │   └── Responses/ApiResponse.php  The response envelope
│   ├── Models/                     63 models: User, Role, Permission, Organization, Project, Sample, Measurement, ... (DATABASE.md)
│   ├── Notifications/Auth/         VerifyEmail, ResetPassword, PasswordChanged (branded)
│   ├── Policies/                   UserPolicy, OrganizationPolicy, RecordPolicy (everything in a project), ...
│   ├── Providers/AppServiceProvider.php  Rate limiters, password policy, permission gate, strict models
│   ├── Repositories/               Database queries
│   ├── Services/Auth/              AuthService, EmailVerificationService, PasswordResetService, SessionService
│   ├── Services/Access/            Users, invitations, role requests, role permissions, profile
│   ├── Services/Organizations/     Organizations, members, departments, teams, settings, invitations
│   ├── Services/Projects/          Projects, plan, members, history, import
│   ├── Services/Samples/           IDs, status changes, checks, holding times, CSV, photos, live messages
│   ├── Services/Live/              Who gets a live message, for every part of the application
│   ├── Services/Research/          Index calculator, statistics, reports, notifications
│   └── Support/                    CommonRules, FrontendUrl, Access/, Tenancy/, Projects/, Research/
├── config/                         metalindex.php (app settings), sanctum.php, session.php, cors.php, mail.php
├── database/
│   ├── factories/                  One factory per model (test data only)
│   ├── migrations/                 Laravel tables, STEP 03/04 tables, 31 STEP 05 migrations
│   └── seeders/                    MetalSeeder, StandardSeeder
├── resources/views/vendor/mail/html/themes/metalindex.css   Email theme
├── routes/api/v1.php               /api/v1 routes
└── tests/
    ├── Feature/Auth/               Registration, Login, ProtectedRoutes, EmailVerification, PasswordReset, SessionSecurity
    ├── Feature/Access/             Permissions, users, invitations, role requests, account, logs, first admin, upgrade
    ├── Feature/Organizations/      Organization roles, members, invitations, departments, teams, settings, migration
    ├── Feature/Tenancy/            Isolation: scope, requests, people, files, cache, jobs, visits, migration, guard
    ├── Feature/Samples/            IDs, field record, status, holding time, roles, live messages, CSV
    ├── Feature/Field/              Sync, photos, signatures, held records, roles, monitor, PDF, shared rules, load
    ├── Feature/Research/           Isolation of every research endpoint, workflows, rules
    ├── Feature/Api/V1/             Endpoints, errors, CORS, database outage
    ├── Feature/Database/           Transactions, constraints, seeders
    ├── Feature/Infrastructure/     Docker services (opt-in)
    └── Unit/Validation/            Reusable validation rules
```

**Request flow:** route, then middleware (Sanctum session + CSRF, auth, throttle), then the
Form Request (validation), the Controller, the Service (business rules, transactions), the
Repository (queries) and the Model. The answer goes back out through an API Resource and
`ApiResponse`. `ApiExceptionRenderer` turns any exception along the way into JSON.

### Database

| Table | Key columns | Notes |
|---|---|---|
| `users` | `name`, `email` (unique), `password`, `affiliation`, `organization_id`, `department`, `country`, `status`, `email_verified_at`, `last_login_at`, `deleted_at` | roles via `role_user` |
| `sessions` | `id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity` | Server-side sessions |
| `password_reset_tokens` | `email`, `token` (hashed), `created_at` | Single-use reset tokens |

The complete schema (42 tables, ER diagrams, indexes and integrity rules) is documented in
**[DATABASE.md](DATABASE.md)**.

---

## 6. Testing

```bash
php artisan test
```

By default the suite runs against an in-memory SQLite database. It never touches the
development database. To run the same suite against the Docker MySQL **test** database:

```bash
# bash
DB_CONNECTION=mysql DB_PORT=3307 DB_DATABASE=metalindex_testing DB_USERNAME=root DB_PASSWORD=root123 php artisan test
# PowerShell
$env:DB_CONNECTION="mysql"; $env:DB_PORT="3307"; $env:DB_DATABASE="metalindex_testing"; $env:DB_USERNAME="root"; $env:DB_PASSWORD="root123"; php artisan test
```

Checks for the Docker services (MySQL on 3307, both databases, migrated tables, phpMyAdmin on
8080) are opt-in and read-only:

```bash
RUN_DOCKER_TESTS=true php artisan test --group=docker
# PowerShell: $env:RUN_DOCKER_TESTS="true"; php artisan test --group=docker
```

What the authentication tests cover:

- **Registration:** success, duplicate/invalid email, weak or mismatched password, role
  injection ignored, verification email sent.
- **Login:** success, generic error for bad credentials, lockout, suspended accounts, both
  verification policies.
- **Logout and sessions:** cookie round trips, session ID regenerated at login, old session
  invalid after logout, other sessions ended on password change, `HttpOnly`/`SameSite`
  cookies, readable XSRF cookie, 419 without a CSRF token.
- **Protected routes:** 401 for guests on every protected endpoint, 403 for unverified users
  and non-administrators.
- **Email verification:** valid, already verified, tampered, wrong address, expired, unsigned,
  resend and its rate limit, branding.
- **Password recovery:** link sent, identical answer for unknown emails, rate limit, valid,
  invalid, expired, reused and cross-account tokens, login with the new password.

### Postman

Import `backend/docs/postman/MetalIndex-API-v1.postman_collection.json`. Read requests work as they
are. Write requests need a signed-in, verified administrator session; see the collection
description for the cookie and CSRF steps.

---

## 7. Troubleshooting

| Symptom | Fix |
|---|---|
| Health check returns 503 | `docker compose ps`: is `metalindex_mysql` healthy? Check the `DB_*` values (port **3307**) |
| `docker compose up` says port 3307 or 8080 is already allocated | Another container or service uses the port. Stop it, or change `MYSQL_HOST_PORT` / `PMA_HOST_PORT` in the root `.env` (and `DB_PORT` in `backend/.env`) |
| Login answers 400 "must come from the MetalIndex web application" | The request's `Origin`/`Referer` is not in `SANCTUM_STATEFUL_DOMAINS`. Use the SPA through `http://localhost:5173` |
| 419 "session has expired" | Missing or stale `X-XSRF-TOKEN`: call `GET /sanctum/csrf-cookie` first (the frontend client retries automatically) |
| Logged in, but the next request gets 401 | The SPA and API are on different sites (e.g. page on `localhost`, API on `127.0.0.1`). Call the API through the Vite proxy (`VITE_API_URL=/api/v1`) |
| No verification or reset emails | Is Mailpit running (<http://127.0.0.1:8025>)? With `MAIL_MAILER=log`, mails are in `storage/logs/laravel.log` |
| `php artisan db:show` fails with `SELECT command denied ... performance_schema` | Only with a least-privilege DB user. The connection works; use `php artisan migrate:status` or `/api/v1/health` |
| Writes to `/metals` return 403 | The account must be a verified administrator: `php artisan metalindex:make-admin {email}` |

---

## 8. Connecting the React frontend

| | Development URL |
|---|---|
| Frontend (Vite) | `http://localhost:5173` |
| Backend (Laravel) | `http://127.0.0.1:8000` |
| API base URL used by the browser | `/api/v1` (proxied by Vite to the backend) |
| phpMyAdmin | `http://127.0.0.1:8080` |

Frontend settings (`frontend/.env`, see `frontend/.env.example`):

```env
VITE_API_URL=/api/v1
VITE_BACKEND_URL=http://127.0.0.1:8000
```

The frontend API client (`frontend/src/lib/api.js`) uses axios with `withCredentials` and
`withXSRFToken`:

1. It fetches `/sanctum/csrf-cookie` before the first state-changing request.
2. It retries once after a 419.
3. It reports 401 responses to the auth store (`frontend/src/auth.js`).

The store restores the signed-in user on page load with `GET /api/v1/auth/me`. Dashboard routes
redirect guests to `/login` and return them to the page they asked for after login.

---

## 9. Before deploying

Change these values in the production `.env`. Never copy the development file.

| Key | Production value |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_KEY` | New key from `php artisan key:generate` on the server, kept secret |
| `APP_URL` / `FRONTEND_URL` | Public HTTPS URLs of the API and the SPA (same site, e.g. `api.example.org` and `app.example.org`) |
| `DB_*` | Production database host, a dedicated least-privilege user and a strong password, never `root` / `root123` |
| `SANCTUM_STATEFUL_DOMAINS` | The production SPA host(s), e.g. `app.example.org` |
| `SESSION_DOMAIN` | Shared parent domain, e.g. `.example.org` |
| `SESSION_SECURE_COOKIE` | `true` (default when `APP_ENV=production`) |
| `CORS_ALLOWED_ORIGINS` | The HTTPS origin(s) of the deployed frontend only |
| `MAIL_*` | A real SMTP / mail service and a verified sender address |
| `LOG_LEVEL` | `warning` or `error` |
| `TrustProxies` | Configure trusted proxies if behind a load balancer, so rate limits use the client IP |

Then on each deploy:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
```

Restart the queue workers and the WebSocket server too: `php artisan queue:restart` and `php artisan reverb:restart`
([SPATIAL.md](SPATIAL.md#3-production)).

Run `php artisan config:clear` whenever you edit `.env` on a server that uses cached config.
