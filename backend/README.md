# MetalIndex Backend (Laravel REST API)

The REST API for **MetalIndex**. The React + Vite frontend in `../frontend` calls it at
`http://localhost:8000/api/v1`.

This is the STEP 03 foundation: project setup, versioned routing, MySQL connection,
validation, centralized error handling, CORS and tests. **Metals** and **standards**
(reference data used by the pollution index engine) are included as a worked example of the
full stack. Authentication and roles arrive in STEP 04.

| | |
|---|---|
| Framework | Laravel 12 (PHP 8.2+) |
| Database | MySQL 8.0+ or MariaDB 10.4+ (`utf8mb4`) |
| Tests | PHPUnit 11: SQLite in-memory by default, MySQL optional |

---

## 1. Install and run

### Prerequisites

PHP 8.2+ with the `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `ctype`, `tokenizer`, `xml`,
`bcmath` and `curl` extensions, Composer 2, and a MySQL or MariaDB server.
On Windows, XAMPP provides all of these (start MySQL from the XAMPP control panel).

### Steps

```bash
cd backend

# 1. Install PHP dependencies
composer install

# 2. Create your environment file and app key
cp .env.example .env
php artisan key:generate
```

**3. Create the database and a dedicated user.** Don't connect as root. Run this in the
MySQL client (`mysql -u root -p`) with a password of your own:

```sql
CREATE DATABASE metalindex CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'metalindex'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
CREATE USER 'metalindex'@'127.0.0.1' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL PRIVILEGES ON metalindex.* TO 'metalindex'@'localhost', 'metalindex'@'127.0.0.1';
FLUSH PRIVILEGES;
```

**4. Edit `.env`:**

```env
DB_DATABASE=metalindex
DB_USERNAME=metalindex
DB_PASSWORD=choose-a-strong-password

# Local development only: allow unauthenticated writes until STEP 04 adds login.
API_OPEN_WRITES=true
```

```bash
# 5. Create the tables and load the reference data (12 metals, 19 standards)
php artisan migrate --seed

# 6. Start the API on http://localhost:8000
php artisan serve
```

**7. Check that it works:**

```bash
curl http://localhost:8000/api/v1/health
```

```json
{
  "success": true,
  "message": "MetalIndex API is running",
  "data": {
    "application": "MetalIndex",
    "status": "healthy",
    "api_version": "v1",
    "timestamp": "2026-12-14T10:00:00+00:00",
    "checks": { "database": { "status": "up", "latency_ms": 2.1 } }
  }
}
```

If the database is unreachable, the same endpoint answers **503** with `"status": "degraded"`
and `"database": {"status": "down"}`.

### Useful commands

| Command | Purpose |
|---|---|
| `php artisan serve` | Run the development server (port 8000) |
| `php artisan migrate` | Apply new migrations |
| `php artisan migrate:fresh --seed` | Drop all tables, rebuild and reseed (**destroys data**) |
| `php artisan db:seed` | Re-run seeders (idempotent) |
| `php artisan route:list --path=api` | Show registered API routes |
| `php artisan test` | Run the automated tests |
| `php artisan config:clear` | Reload `.env` after editing it if config was cached |

---

## 2. Environment variables

All configuration lives in `.env` (never committed). `.env.example` documents every key.
The MetalIndex-specific keys are:

| Key | Default | Meaning |
|---|---|---|
| `DB_CONNECT_TIMEOUT` | `5` | Seconds before an unreachable database fails with a 503 |
| `API_RATE_LIMIT` | `60` | Requests per minute per client |
| `API_OPEN_WRITES` | `false` | Allow unauthenticated POST/PUT/PATCH/DELETE. **Local only**; replaced by auth in STEP 04 |
| `UPLOAD_MAX_KB` | `10240` | Maximum dataset upload size |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:5173` | Comma-separated list of exact frontend origins |
| `CORS_SUPPORTS_CREDENTIALS` | `true` | Allow cookies/credentials (needed for Sanctum SPA auth) |

For production, set `APP_ENV=production`, `APP_DEBUG=false`, `API_OPEN_WRITES=false`, use HTTPS
origins in `CORS_ALLOWED_ORIGINS`, and set `expose_php=Off` in `php.ini`.

---

## 3. API

Base URL: `http://localhost:8000/api/v1`

| Method | Endpoint | Description |
|---|---|---|
| GET | `/health` | API and database status (200 or 503) |
| GET | `/metals` | List metals. `?search=`, `?page=`, `?per_page=` (max 100) |
| GET | `/metals/{id}` | One metal with its standards |
| POST | `/metals` | Create a metal, optionally with a `standards` array (atomic) |
| PUT/PATCH | `/metals/{id}` | Update a metal (only the fields sent) |
| DELETE | `/metals/{id}` | Delete a metal (409 while standards reference it) |
| GET | `/standards` | List standards. `?metal_id=`, `?medium=water\|solid`, `?reference_type=guideline\|background`, `?authority=` |
| GET | `/standards/{id}` | One standard |
| POST | `/standards` | Create a standard |
| PUT/PATCH | `/standards/{id}` | Update a standard |
| DELETE | `/standards/{id}` | Delete a standard |

Write endpoints answer **403** unless `API_OPEN_WRITES=true`.

Reserved for later steps: `auth/`, `users/`, `organizations/`, `projects/`, `sampling-sites/`,
`samples/`, `laboratories/`, `measurements/`, `pollution-indices/`, `analysis/`, `reports/`.

### Response format

Success:

```json
{ "success": true, "message": "Metal created successfully", "data": { "id": 13, "symbol": "Sb" } }
```

Lists add `meta` (`current_page`, `per_page`, `total`, `last_page`, `from`, `to`) and `links`.

Error:

```json
{
  "success": false,
  "message": "Validation failed",
  "errors": { "symbol": ["The symbol field is required."] }
}
```

| Status | When |
|---|---|
| 400 | Malformed JSON body |
| 401 | Not authenticated (from STEP 04) |
| 403 | Not allowed (e.g. writes disabled) |
| 404 | Unknown endpoint, or the resource does not exist (`"Metal not found."`) |
| 405 | HTTP method not supported by the endpoint |
| 409 | Duplicate record, or the record is still referenced by others |
| 422 | Validation failed, with per-field `errors` |
| 429 | Rate limit exceeded (`Retry-After` header) |
| 500 | Unexpected server error (generic message) |
| 503 | Database unavailable |

Error responses never include SQL, credentials, file paths or stack traces. With
`APP_DEBUG=true` **and** a non-production `APP_ENV`, server errors also carry a `debug`
block for developers. Production never shows it, even if debug is switched on by mistake.

### Validation rules

Form Requests in `app/Http/Requests` validate every input. Reusable rule sets in
`app/Support/CommonRules.php` keep the same kind of value validated the same way everywhere:

| Rule set | Checks |
|---|---|
| `email()` | RFC-compliant address, max 255 chars (no DNS lookup) |
| `password()` | 12+ chars, mixed case, number, symbol; production also rejects breached passwords |
| `latitude()` / `longitude()` | WGS 84 decimal degrees, -90..90 / -180..180 |
| `concentration()` | Numeric, decimal notation, not negative, at most 1,000,000 and 6 decimals |
| `concentrationUnit()` | `mg/L`, `ug/L`, `mg/kg`, `ug/g` |
| `pastDate()` | `YYYY-MM-DD`, not in the future |
| `datasetFile()` | CSV/TXT/XLSX/XLS up to `UPLOAD_MAX_KB` |
| `perPage()` | 1..100 |

Standards also check that the unit fits the medium (water: mg/L or ug/L; soil and sediment:
mg/kg or ug/g), that the metal exists, and that each authority has one value per metal and
medium.

---

## 4. Project structure

```text
backend/
├── app/
│   ├── Enums/                      ConcentrationUnit, EnvironmentalMedium, ReferenceType
│   ├── Exceptions/
│   │   ├── ApiException.php        Expected business errors (e.g. 409 conflict)
│   │   └── ApiExceptionRenderer.php  Every exception -> standard JSON error
│   ├── Http/
│   │   ├── Controllers/Api/V1/     Thin controllers: Health, Metal, Standard
│   │   ├── Middleware/             ForceJsonResponse, EnsureValidJsonPayload,
│   │   │                           SecurityHeaders, EnsureWritesAllowed
│   │   ├── Requests/               Form Requests (+ ApiRequest / ApiListRequest bases)
│   │   ├── Resources/              JSON shapes of models
│   │   └── Responses/ApiResponse.php  The response envelope
│   ├── Models/                     Metal, Standard (User: STEP 04)
│   ├── Providers/AppServiceProvider.php  Rate limiter, password policy, strict models
│   ├── Repositories/               Database queries
│   ├── Rules/                      Latitude, Longitude, Concentration
│   ├── Services/                   Business logic and transactions
│   └── Support/CommonRules.php     Reusable validation rule sets
├── bootstrap/app.php               Routing, middleware and exception wiring
├── config/
│   ├── cors.php                    CORS from environment variables
│   └── metalindex.php              App-specific settings
├── database/
│   ├── factories/                  Test data builders
│   ├── migrations/                 metals, standards (+ Laravel defaults)
│   └── seeders/                    MetalSeeder, StandardSeeder
├── docs/postman/                   Postman collection
├── routes/
│   ├── api.php                     /api -> version files
│   ├── api/v1.php                  /api/v1 routes
│   └── web.php                     Root URL info
└── tests/
    ├── Feature/Api/V1/             Endpoints, errors, CORS, database outage
    ├── Feature/Database/           Transactions, constraints, seeders
    └── Unit/Validation/            Reusable validation rules
```

**Request flow:** route → middleware → Form Request (validation) → Controller →
Service (business rules, transactions) → Repository (queries) → Model, then back out through
an API Resource and `ApiResponse`. Any exception on the way is turned into JSON by
`ApiExceptionRenderer`.

### Database

| Table | Key columns | Constraints |
|---|---|---|
| `metals` | `symbol`, `name`, `atomic_number`, `atomic_weight` | `symbol`, `name`, `atomic_number` unique |
| `standards` | `metal_id`, `medium`, `reference_type`, `authority`, `value DECIMAL(16,6)`, `unit`, `source`, `effective_date` | FK to `metals` (RESTRICT on delete); unique (`metal_id`, `medium`, `authority`); index (`medium`, `reference_type`) |

The seeders load the same defaults as the frontend's `src/data/reference.js`: WHO
drinking-water guideline values and average-shale background values (Turekian & Wedepohl, 1961).

---

## 5. Testing

```bash
php artisan test
```

This runs against an in-memory SQLite database, so no MySQL is needed. To run the same suite
against MySQL/MariaDB, create an empty `metalindex_testing` database that your `.env` user
can access, then:

```bash
# bash
DB_CONNECTION=mysql DB_DATABASE=metalindex_testing php artisan test
# PowerShell
$env:DB_CONNECTION="mysql"; $env:DB_DATABASE="metalindex_testing"; php artisan test
```

The tests cover the health check, JSON 404/405/400/403/409/422/429/500/503 responses, hiding
details in production, the database-outage path, CORS (allowed/foreign origins, env-driven
origins, no wildcard with credentials), all metal and standard endpoints with their validation
rules, transaction rollback, constraint handling, seeders and every reusable rule set.

### Postman

Import `docs/postman/MetalIndex-API-v1.postman_collection.json`, start the server with
`API_OPEN_WRITES=true`, and run the collection in order. Every request has test assertions,
and the requests pass the created IDs to each other through collection variables.

---

## 6. Troubleshooting

| Symptom | Fix |
|---|---|
| Health check returns 503 | Start MySQL/MariaDB and check the `DB_*` values in `.env` |
| `Access denied for user` in `storage/logs/laravel.log` | Wrong `DB_USERNAME`/`DB_PASSWORD`, or missing grant |
| Browser reports a CORS error | Add the exact frontend origin (scheme + host + port) to `CORS_ALLOWED_ORIGINS`, then `php artisan config:clear` |
| Writes return 403 | Set `API_OPEN_WRITES=true` (local only) |
| `.env` changes are ignored | `php artisan config:clear` |
