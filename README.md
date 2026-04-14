# Translation Management Service

A high-performance RESTful API for managing application translations across multiple locales, built with Laravel 12.

---

## Quick Start (Docker — recommended)

> **You only need Docker Desktop installed.** No PHP, Composer, or MySQL required on your machine.

```bash
# 1. Clone the repository
git clone <repo-url>
cd translation-service

# 2. Copy the environment file
cp .env.example .env

# 3. Build the image and start all containers
docker-compose up -d --build

# 4. Generate the application key
docker-compose exec app php artisan key:generate

# 5. Run database migrations
docker-compose exec app php artisan migrate
```

The API is now live at **http://localhost:8080/api**

> **Note:** Step 3 may take 2–3 minutes on the first run as Docker pulls base images and installs PHP dependencies. Subsequent starts (without `--build`) are near-instant.

---

## Services

| Container                | Role              | URL / Port                       |
|--------------------------|-------------------|----------------------------------|
| `translation_app`        | PHP 8.3-FPM       | internal                         |
| `translation_nginx`      | Web server        | **http://localhost:8080**        |
| `translation_mysql`      | MySQL 8.0         | `127.0.0.1:3307`                 |
| `translation_redis`      | Redis 7           | `127.0.0.1:6380`                 |
| `translation_phpmyadmin` | Database UI       | **http://localhost:8081**        |

> MySQL is exposed on **port 3307** (not 3306) to avoid conflicting with a locally running MySQL or XAMPP instance.

---

## Access Points

| What             | URL                                         |
|------------------|---------------------------------------------|
| API base         | http://localhost:8080/api                   |
| Swagger UI       | http://localhost:8080/api/documentation     |
| phpMyAdmin       | http://localhost:8081                       |

### phpMyAdmin credentials

| Field    | Value    |
|----------|----------|
| Username | `root`   |
| Password | `secret` |

### External DB connection (TablePlus, DBeaver, HeidiSQL, etc.)

| Field    | Value                  |
|----------|------------------------|
| Host     | `127.0.0.1`            |
| Port     | `3307`                 |
| Username | `root`                 |
| Password | `secret`               |
| Database | `translation_service`  |

---

## API Endpoints

All protected endpoints require the header:
```
Authorization: Bearer {token}
```

| Method | Endpoint                   | Auth     | Description                          |
|--------|----------------------------|----------|--------------------------------------|
| POST   | /api/register              | No       | Register a new user, returns token   |
| POST   | /api/login                 | No       | Login, returns token                 |
| GET    | /api/translations          | Required | List all translations (paginated)    |
| POST   | /api/translations          | Required | Create a translation                 |
| PUT    | /api/translations/{id}     | Required | Update a translation                 |
| GET    | /api/translations/search   | Required | Search by key, tag, or content       |
| GET    | /api/export                | Required | Export all translations as JSON map  |

### Register

```bash
curl -X POST http://localhost:8080/api/register \
  -H "Content-Type: application/json" \
  -d '{"name":"Test User","email":"test@example.com","password":"password","password_confirmation":"password"}'
```

### Login

```bash
curl -X POST http://localhost:8080/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"test@example.com","password":"password"}'
```

Both return a `token` field. Use it as `Bearer {token}` in all subsequent requests.

### Create a translation

```bash
curl -X POST http://localhost:8080/api/translations \
  -H "Authorization: Bearer {token}" \
  -H "Content-Type: application/json" \
  -d '{
    "key": "welcome.message",
    "values": [
      {"locale": "en", "value": "Welcome"},
      {"locale": "fr", "value": "Bienvenue"}
    ],
    "tags": ["homepage", "marketing"]
  }'
```

### Export all translations

```bash
curl http://localhost:8080/api/export \
  -H "Authorization: Bearer {token}"
```

Returns a locale → key → value map:
```json
{
  "en": { "welcome.message": "Welcome" },
  "fr": { "welcome.message": "Bienvenue" }
}
```

The result is cached indefinitely and automatically invalidated on every create or update.

---

## Swagger / API Documentation

```bash
docker-compose exec app php artisan l5-swagger:generate
```

Then open **http://localhost:8080/api/documentation**

---

## Running Tests

Both databases (`translation_service` and `translation_service_test`) are created automatically by `docker/mysql/init.sql` when MySQL first starts — no manual setup needed.

```bash
docker-compose exec app php artisan test
```

### Performance test (seeds 100k records internally)

```bash
docker-compose exec app php artisan test --filter=test_export_with_100k_records_responds_within_500ms
```

> The performance threshold defaults to **2000ms** on dev (suitable for Windows/XAMPP).  
> Set `EXPORT_PERF_THRESHOLD_MS=500` for production CI targets.

---

## Optional: Seed 100k records

```bash
docker-compose exec app php artisan db:seed --class=TranslationSeeder
```

Inserts 100,000 translations × 3 locale values (300k rows) using chunked bulk inserts. Expected runtime: ~30–60 seconds.

---

## Common Commands

```bash
# View running containers and their status
docker-compose ps

# Tail application logs
docker-compose logs -f app

# Open a shell inside the app container
docker-compose exec app bash

# Rebuild after Dockerfile or composer.json changes
docker-compose up -d --build

# Stop all containers (data is preserved in Docker volumes)
docker-compose down

# Stop and delete everything including the MySQL data volume (full reset)
docker-compose down -v
```

---

## Full Reset (start completely from scratch)

```bash
docker-compose down -v          # remove containers + MySQL data volume
docker rmi translation-service-app   # remove the built image
docker-compose up -d --build    # rebuild and restart
docker-compose exec app php artisan key:generate
docker-compose exec app php artisan migrate
```

---

## Architecture

### Controller → Service → Repository

Controllers parse HTTP requests and return JSON responses only. Business logic lives in Services. All database queries live in Repositories behind a typed interface (`TranslationRepositoryInterface`). This allows each layer to be unit-tested in isolation with mocks.

### Why a separate `translation_values` table?

Each locale value is its own row instead of a JSON column:

- **Searchable** — `WHERE value LIKE '%hello%'` works with standard indexes
- **Filterable by locale** — `WHERE locale = 'en'` is fast with a composite index
- **Extensible** — add a new locale by inserting a row, not rewriting a JSON blob
- **Referential integrity** — foreign key cascade deletes prevent orphan values

### Export caching strategy

The `/api/export` endpoint joins 100k+ records by locale. The strategy:

1. **First call** — build the locale map from DB, store with `Cache::rememberForever`
2. **Subsequent calls** — return the map instantly (< 5ms)
3. **On every write** — `Cache::forget` invalidates the cache so the next call rebuilds fresh data
