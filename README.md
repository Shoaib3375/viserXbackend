# ViserX Product & Category API

REST API for the VISER X Software Engineer (Mid Level) practical assessment: product and category management with JWT authentication and queued email notifications.

The Vue 3 admin dashboard that uses this API lives in a separate repository: [Shoaib3375/ViserXFrontend](https://github.com/Shoaib3375/ViserXFrontend).

## Contents

- [Technology stack](#technology-stack)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Environment configuration](#environment-configuration)
- [Database setup, migration and seeding](#database-setup-migration-and-seeding)
- [Authentication and token security](#authentication-and-token-security)
- [Queue and email](#queue-and-email)
- [Running the application](#running-the-application)
- [API documentation](#api-documentation)
- [Testing](#testing)
- [Production checklist](#production-checklist)
- [Project structure](#project-structure)
- [Design notes](#design-notes)

## Technology stack

| Area | Choice |
|---|---|
| Framework | Laravel 12 (PHP 8.2+) |
| Database | MySQL 8 (SQLite in-memory for the test suite) |
| Authentication | JWT via [`php-open-source-saver/jwt-auth`](https://github.com/PHP-Open-Source-Saver/jwt-auth) 2.8 |
| Validation | Laravel Form Requests |
| Responses | Eloquent API Resources |
| Background work | Laravel Jobs on the `database` queue |
| Email | Laravel Mail (`log` mailer locally, any SMTP server otherwise) |
| Tests | PHPUnit 11 feature tests |

## Features

- **JWT authentication**: register, login, refresh, logout and current user. Every management endpoint needs `Authorization: Bearer <access token>`. Access tokens last 15 minutes; a rotating refresh token in an `HttpOnly` cookie keeps the browser signed in. See [Authentication and token security](#authentication-and-token-security).
- **Category CRUD** with unique names, product counts, pagination and an unpaginated `?all=1` list for dropdowns.
- **Product CRUD** with validated `DECIMAL(12,2)` prices, a required existing category and the category name embedded in every product response.
- **Protected deletes**: a category that still has products cannot be deleted. The API answers `409 Conflict`, and the database foreign key (`ON DELETE RESTRICT`) backs that up.
- **Queued email notifications**: creating or updating a product queues `SendProductNotification`. A queue worker sends the email; the HTTP request never sends mail itself.
- **Consistent JSON**: `data` / `meta` / `links` envelopes, Laravel's standard `422` validation format, generic `404` messages and no debug output when `APP_DEBUG=false`.
- **Hardening**: tokens accepted only in the `Authorization` header, CSRF protection for the cookie endpoints, security headers on every response, rate-limited login, registration and refresh, CORS limited to the frontend origin, mass-assignment protection, no N+1 queries (lazy loading throws outside production).

## Requirements

- PHP 8.2 or newer with the `pdo_mysql`, `mbstring`, `openssl` and `pdo_sqlite` extensions (`pdo_sqlite` is only needed for the test suite)
- Composer 2
- MySQL 8

## Installation

```bash
git clone https://github.com/Shoaib3375/viserXbackend.git
cd viserXbackend
composer install
cp .env.example .env          # PowerShell: Copy-Item .env.example .env
php artisan key:generate
php artisan jwt:secret
```

Then create the database and run the migrations as described below.

## Environment configuration

`.env.example` lists every setting the application reads. The ones specific to this project:

| Variable | Example | Purpose |
|---|---|---|
| `APP_URL` | `http://127.0.0.1:8000` | Base URL of the API |
| `APP_DEBUG` | `true` locally, `false` in production | With `false`, errors return only a generic message |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `mysql`, `127.0.0.1`, `3306`, `viserx`, `root`, *(your password)* | MySQL connection |
| `FRONTEND_URL` | `http://localhost:5173,http://127.0.0.1:5173` | Comma-separated browser origins allowed by CORS (only needed when the frontend runs on another origin) |
| `JWT_SECRET` | *(generated)* | Signing key, written by `php artisan jwt:secret` |
| `JWT_ALGO` | `HS256` | Signing algorithm |
| `JWT_TTL` | `15` | Access token lifetime in minutes |
| `REFRESH_TOKEN_TTL` | `10080` | Refresh token lifetime in minutes (7 days) |
| `REFRESH_TOKEN_COOKIE_SECURE` | unset locally, `true` in production | `true` sends the refresh cookie over HTTPS only. Unset means Secure whenever the request is HTTPS |
| `QUEUE_CONNECTION` | `database` | Queue backend used for the notification jobs |
| `MAIL_MAILER` | `log` | `log` writes emails to `storage/logs/laravel.log`; use `smtp` to deliver them |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `hello@example.com`, `${APP_NAME}` | Sender of the notification emails |
| `PRODUCT_NOTIFICATION_EMAIL` | `admin@example.com` | Recipient of the product created/updated emails |

`.env` is ignored by Git. Never commit it, since it holds `APP_KEY`, `JWT_SECRET` and the database and SMTP passwords.

## Database setup, migration and seeding

Create an empty database:

```sql
CREATE DATABASE viserx CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Put its credentials in `.env`, then run the migrations and seeders:

```bash
php artisan migrate --seed
```

To rebuild the database from scratch later, run `php artisan migrate:fresh --seed`. This drops every table.

### Schema

| Table | Columns |
|---|---|
| `users` | Laravel's standard users table |
| `categories` | `id`, `name` (unique), `description` (nullable text), timestamps |
| `products` | `id`, `name`, `description` (nullable text), `price` `DECIMAL(12,2)`, `category_id` (indexed foreign key to `categories.id`, `ON DELETE RESTRICT`), timestamps |
| `refresh_tokens` | `id`, `user_id` (foreign key, cascade on delete), `token_hash` (SHA-256, unique), `expires_at`, `revoked_at`, timestamps |
| `jobs`, `job_batches`, `failed_jobs` | Laravel's database queue tables |
| `cache`, `cache_locks`, `sessions`, `password_reset_tokens` | Laravel defaults (the cache also stores the JWT blacklist and rate limits) |

Relationships: a `Product` belongs to a `Category`, and a `Category` has many `Product`s.

### Seed data

The seeders can run more than once. They create:

- a demo user, **`admin@example.com` / `password`**, for local use only (change or remove it before deploying anywhere public)
- 5 categories with 4 products each (20 products)

## Authentication and token security

`php artisan jwt:secret` writes a random `JWT_SECRET` to `.env`. A session uses two tokens:

| | Access token | Refresh token |
|---|---|---|
| What | JWT signed with HS256 | Random 64-character string |
| Lifetime | `JWT_TTL`, 15 minutes | `REFRESH_TOKEN_TTL`, 7 days |
| Delivered in | the JSON body of login, register and refresh | a `Set-Cookie` header only, never in a body |
| Sent by the client | `Authorization: Bearer <token>` on every API call | automatically by the browser, as the `refresh_token` cookie, to `/api` paths only |
| Readable by page scripts | yes, so the frontend keeps it in memory only | no: `HttpOnly` |
| Stored on the server | not stored; the blacklist records logged-out tokens | SHA-256 hash in `refresh_tokens` |

How it works:

- **Header only.** Protected routes use the `auth:api` guard (`jwt` driver). Tokens are read only from the `Authorization` header. jwt-auth's other sources (`?token=`, a `token` body field, route parameters and cookies) are switched off, because URLs end up in logs and cookie authentication would allow CSRF. A missing, malformed, expired, forged or logged-out token gets `401 {"message":"Unauthenticated."}`.
- **Refresh with rotation.** `POST /api/refresh` reads the cookie and returns a new access token plus a new refresh cookie. The old refresh token stops working.
- **Reuse detection.** Presenting a refresh token that was already used means a copy may have been stolen, so every refresh token of that user is revoked and all of their sessions must sign in again.
- **Cookie attributes.** `HttpOnly; SameSite=Strict; Path=/api`, plus `Secure` over HTTPS (or always, with `REFRESH_TOKEN_COOKIE_SECURE=true`). Browsers never attach a `SameSite=Strict` cookie to requests started by other websites.
- **CSRF.** Register, login, refresh and logout also reject requests that browsers mark `Sec-Fetch-Site: cross-site`, which covers login CSRF (a hidden form signing a visitor into someone else's account). Clients that are not browsers do not send this header and are unaffected.
- **Logout.** `POST /api/logout` blacklists the access token (the blacklist lives in the cache), revokes the refresh token from the cookie and deletes the cookie.
- **Rate limits.** Register and login allow 10 requests per minute per IP, and refresh allows 30.
- **Cleanup.** Expired refresh tokens are deleted by `php artisan model:prune`, scheduled daily in `routes/console.php`. Run the scheduler with `php artisan schedule:work` locally, or a cron entry for `php artisan schedule:run` in production.
- **Same origin.** Serve the frontend and the API from the same origin so the cookie is first-party. The frontend's dev and preview servers already proxy `/api` for this. In production, put both behind one domain, for example with a reverse proxy that sends `/api` to Laravel.

Every response also carries hardening headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store, private`, and `Strict-Transport-Security` over HTTPS. The `X-Powered-By` header is removed.

## Queue and email

### How a notification flows

1. `POST /api/products` (or `PUT`/`PATCH /api/products/{id}`) is validated by a Form Request.
2. The controller saves the product inside a database transaction and dispatches `App\Jobs\SendProductNotification`.
3. The job implements `ShouldQueue` and is marked `afterCommit`, so it is written to the `jobs` table only once the transaction commits. The API responds immediately.
4. `php artisan queue:work` picks the job up and sends `App\Mail\ProductNotificationMail` to `PRODUCT_NOTIFICATION_EMAIL`.
5. A failing job is retried 3 times, 10 and then 60 seconds apart, before it moves to `failed_jobs`.

The email contains the product name, the description (when there is one), the price, the category name, the operation (created or updated) and when it happened. The job carries a copy of these values taken at dispatch time, so a "created" email that is processed after a later edit still shows the values that were created.

### Queue configuration

```dotenv
QUEUE_CONNECTION=database
```

The queue tables come from the default migration `0001_01_01_000002_create_jobs_table.php` and are created by `php artisan migrate`.

### Email configuration

For local development, the log mailer writes each email (headers, plain-text and HTML parts) to `storage/logs/laravel.log`:

```dotenv
MAIL_MAILER=log
PRODUCT_NOTIFICATION_EMAIL=admin@example.com
```

To deliver real email, point the SMTP settings at your provider, for example a Mailtrap sandbox or a local Mailpit. These values are placeholders:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=sandbox.smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_FROM_ADDRESS="no-reply@example.com"
MAIL_FROM_NAME="ViserX API"
PRODUCT_NOTIFICATION_EMAIL=you@example.com
```

Restart the queue worker after changing `.env`, because a running worker keeps the old configuration.

### Running the queue worker

```bash
php artisan queue:work
```

Leave it running in its own terminal. Useful variants:

```bash
php artisan queue:work --stop-when-empty   # process what is queued, then exit
php artisan queue:failed                   # list failed jobs
php artisan queue:retry all                # retry failed jobs
```

### Checking that it works

1. Create or update a product (through the frontend or the API).
2. Without a worker running, the job waits in the `jobs` table: `SELECT id, attempts FROM jobs;`
3. Run `php artisan queue:work --stop-when-empty`. The worker prints `App\Jobs\SendProductNotification ... DONE` for each job.
4. The `jobs` table is empty again, and `storage/logs/laravel.log` contains the email, for example:

```text
To: admin@example.com
Subject: Product created: Laptop
...
Name: Laptop
Description: Business laptop
Price: 85,000.00
Category: Electronics
Operation: Created
Timestamp: 2026-12-25 15:21:58 UTC
```

With `MAIL_MAILER=log`, nothing is delivered to a real mailbox. The log entry shows that the worker processed the job and rendered the email.

## Running the application

Run the API and the queue worker in two terminals:

```bash
php artisan serve          # http://127.0.0.1:8000
php artisan queue:work
```

The API is then available at `http://127.0.0.1:8000/api`. If port 8000 is already in use, run `php artisan serve --port=8010` and set the frontend's `VITE_API_PROXY_TARGET` to `http://127.0.0.1:8010`.

Optionally run `php artisan schedule:work` in a third terminal to delete expired refresh tokens daily.

Quick check with curl (bash; in PowerShell use `curl.exe`). `-c`/`-b` keep the refresh cookie in a file:

```bash
curl -s -c cookies.txt -X POST http://127.0.0.1:8000/api/login \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"email":"admin@example.com","password":"password"}'

curl -s http://127.0.0.1:8000/api/products -H "Accept: application/json" -H "Authorization: Bearer <access_token>"

curl -s -b cookies.txt -c cookies.txt -X POST http://127.0.0.1:8000/api/refresh -H "Accept: application/json"
```

## API documentation

Base URL: `http://127.0.0.1:8000/api`. Send `Accept: application/json`, plus `Content-Type: application/json` for requests with a body. The API also answers in JSON when the `Accept` header is missing.

| Method | Endpoint | Auth | Description | Success |
|---|---|---|---|---|
| POST | `/register` | none (rate-limited) | Create an account; returns an access token and sets the refresh cookie | 201 |
| POST | `/login` | none (rate-limited) | Returns an access token and sets the refresh cookie | 200 |
| POST | `/refresh` | `refresh_token` cookie (rate-limited) | Exchange the refresh cookie for a new access token and a new cookie | 200 |
| POST | `/logout` | Bearer | Blacklist the access token, revoke the refresh token and delete the cookie | 200 |
| GET | `/me` | Bearer | Current user | 200 |
| GET | `/categories` | Bearer | Paginated categories with `products_count` | 200 |
| POST | `/categories` | Bearer | Create a category | 201 |
| GET | `/categories/{id}` | Bearer | One category | 200 |
| PUT / PATCH | `/categories/{id}` | Bearer | Replace (PUT) or partially update (PATCH) a category | 200 |
| DELETE | `/categories/{id}` | Bearer | Delete a category without products | 204 |
| GET | `/products` | Bearer | Paginated products with their category | 200 |
| POST | `/products` | Bearer | Create a product and queue a notification | 201 |
| GET | `/products/{id}` | Bearer | One product | 200 |
| PUT / PATCH | `/products/{id}` | Bearer | Replace (PUT) or partially update (PATCH) a product and queue a notification | 200 |
| DELETE | `/products/{id}` | Bearer | Delete a product | 204 |

### Conventions

- Single resources come back as `{ "data": { ... } }`. Create and update responses add a `message`.
- Lists are paginated: `?page=2&per_page=25`. `per_page` must be between 1 and 100 and defaults to 10. Responses include `links` and `meta` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`, ...).
- Products are listed newest first and categories by name.
- `price` is always a string with two decimals, such as `"85000.00"`, so no precision is lost. Requests may send a number or a numeric string with at most two decimals.
- Timestamps are ISO 8601 in UTC.
- `PUT` requires every mandatory field. `PATCH` accepts any subset, but each field it sends is still validated.

### Status codes and errors

| Status | When | Body |
|---|---|---|
| 200 / 201 | Success / created | `data` (and `message`) |
| 204 | Deleted | empty |
| 401 | Missing, invalid, expired or logged-out token | `{"message": "Unauthenticated."}` |
| 401 | `/refresh` without a valid, unused refresh cookie | `{"message": "Unauthenticated."}` (the cookie is deleted) |
| 401 | Wrong email or password on `/login` | `{"message": "Invalid email or password."}` |
| 403 | A browser request from another website to register, login, refresh or logout | `{"message": "Cross-site requests are not allowed."}` |
| 404 | Unknown id or route | `{"message": "Resource not found."}` |
| 409 | Deleting a category that still has products | `{"message": "Category cannot be deleted while it has products.", "products_count": 4}` |
| 422 | Validation failed | `{"message": "...", "errors": {"field": ["..."]}}` |
| 429 | Too many requests: more than 10 login/register or 30 refresh requests per minute from one IP | `{"message": "Too Many Attempts."}` |
| 500 | Unexpected error | `{"message": "Server Error"}` when `APP_DEBUG=false` |

### Validation rules

| Endpoint | Field | Rules |
|---|---|---|
| `POST /register` | `name` | required, string, max 255 |
| | `email` | required, valid email, max 255, unique (stored in lower case) |
| | `password` | required, min 8, max 255, must match `password_confirmation` |
| `POST /login` | `email`, `password` | required |
| Categories | `name` | required (optional on PATCH), string, max 255, unique |
| | `description` | optional, nullable, string, max 1000 |
| Products | `name` | required (optional on PATCH), string, max 255 |
| | `description` | optional, nullable, string, max 2000 |
| | `price` | required (optional on PATCH), numeric, 0 to 9999999999.99, at most 2 decimal places |
| | `category_id` | required (optional on PATCH), integer, must exist in `categories` |

### Examples

The responses below were captured from the running API. Tokens and the paginator's `meta.links` array are shortened.

#### Authentication

`POST /api/register`

```json
{
  "name": "Jane Doe",
  "email": "jane@example.com",
  "password": "secret123",
  "password_confirmation": "secret123"
}
```

`201 Created`

```json
{
  "message": "Registration successful.",
  "data": {
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "token_type": "bearer",
    "expires_in": 900,
    "user": {
      "id": 2,
      "name": "Jane Doe",
      "email": "jane@example.com",
      "created_at": "2026-12-25T16:09:47.000000Z",
      "updated_at": "2026-12-25T16:09:47.000000Z"
    }
  }
}
```

`422 Unprocessable Content` (name missing, email taken, password too short and not confirmed)

```json
{
  "message": "The name field is required. (and 3 more errors)",
  "errors": {
    "name": ["The name field is required."],
    "email": ["The email has already been taken."],
    "password": [
      "The password field must be at least 8 characters.",
      "The password field confirmation does not match."
    ]
  }
}
```

`POST /api/login`

```json
{ "email": "admin@example.com", "password": "password" }
```

`200 OK`

```json
{
  "message": "Login successful.",
  "data": {
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "token_type": "bearer",
    "expires_in": 900,
    "user": {
      "id": 1,
      "name": "Admin User",
      "email": "admin@example.com",
      "created_at": "2026-12-25T16:09:45.000000Z",
      "updated_at": "2026-12-25T16:09:45.000000Z"
    }
  }
}
```

`401 Unauthorized` (wrong password)

```json
{ "message": "Invalid email or password." }
```

Login and register also set the refresh cookie. The value is never part of the JSON body:

```http
Set-Cookie: refresh_token=<64 random characters>; expires=Fri, 01 Jan 2027 19:04:05 GMT; Max-Age=604800; path=/api; httponly; samesite=strict
```

`POST /api/refresh` (no body; the browser sends the `refresh_token` cookie) returns `200 OK` with a new `Set-Cookie: refresh_token=...` header and the same body shape as login:

```json
{
  "message": "Token refreshed.",
  "data": {
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "token_type": "bearer",
    "expires_in": 900,
    "user": {
      "id": 1,
      "name": "Admin User",
      "email": "admin@example.com",
      "created_at": "2026-12-25T16:09:45.000000Z",
      "updated_at": "2026-12-25T16:09:45.000000Z"
    }
  }
}
```

Without a cookie, or with an expired, unknown or already used one, it returns `401 {"message": "Unauthenticated."}` and deletes the cookie.

`GET /api/me` with `Authorization: Bearer <access_token>`

```json
{
  "data": {
    "id": 1,
    "name": "Admin User",
    "email": "admin@example.com",
    "created_at": "2026-12-25T16:09:45.000000Z",
    "updated_at": "2026-12-25T16:09:45.000000Z"
  }
}
```

`POST /api/logout` with `Authorization: Bearer <access_token>` (and the refresh cookie, which it revokes and deletes)

```json
{ "message": "Successfully logged out." }
```

Using the same access token afterwards, or calling any protected endpoint without a valid token, returns `401`:

```json
{ "message": "Unauthenticated." }
```

#### Categories

`GET /api/categories?per_page=2`

```json
{
  "data": [
    {
      "id": 2,
      "name": "Books",
      "description": "Printed books on software and business.",
      "products_count": 4,
      "created_at": "2026-12-25T16:09:45.000000Z",
      "updated_at": "2026-12-25T16:09:45.000000Z"
    },
    {
      "id": 5,
      "name": "Clothing",
      "description": "Everyday clothing and footwear.",
      "products_count": 4,
      "created_at": "2026-12-25T16:09:45.000000Z",
      "updated_at": "2026-12-25T16:09:45.000000Z"
    }
  ],
  "links": {
    "first": "http://127.0.0.1:8000/api/categories?per_page=2&page=1",
    "last": "http://127.0.0.1:8000/api/categories?per_page=2&page=3",
    "prev": null,
    "next": "http://127.0.0.1:8000/api/categories?per_page=2&page=2"
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 3,
    "links": ["..."],
    "path": "http://127.0.0.1:8000/api/categories",
    "per_page": 2,
    "to": 2,
    "total": 5
  }
}
```

`GET /api/categories?all=1` returns every category ordered by name, without `links` and `meta`:

```json
{
  "data": [
    { "id": 2, "name": "Books", "description": "Printed books on software and business.", "products_count": 4, "created_at": "...", "updated_at": "..." },
    { "id": 5, "name": "Clothing", "description": "Everyday clothing and footwear.", "products_count": 4, "created_at": "...", "updated_at": "..." }
  ]
}
```

`POST /api/categories`

```json
{ "name": "Toys", "description": "Games and toys for all ages." }
```

`201 Created`

```json
{
  "data": {
    "id": 6,
    "name": "Toys",
    "description": "Games and toys for all ages.",
    "products_count": 0,
    "created_at": "2026-12-25T16:09:51.000000Z",
    "updated_at": "2026-12-25T16:09:51.000000Z"
  },
  "message": "Category created successfully."
}
```

`422` for a duplicate name:

```json
{
  "message": "The name has already been taken.",
  "errors": { "name": ["The name has already been taken."] }
}
```

`GET /api/categories/6`

```json
{
  "data": {
    "id": 6,
    "name": "Toys",
    "description": "Games and toys for all ages.",
    "products_count": 0,
    "created_at": "2026-12-25T16:09:51.000000Z",
    "updated_at": "2026-12-25T16:09:51.000000Z"
  }
}
```

`PUT /api/categories/6` (`name` required)

```json
{ "name": "Toys & Games", "description": "Board games, puzzles and toys." }
```

`PATCH /api/categories/6` (only the fields that change)

```json
{ "description": "Puzzles and toys." }
```

Both return `200 OK`:

```json
{
  "data": {
    "id": 6,
    "name": "Toys & Games",
    "description": "Puzzles and toys.",
    "products_count": 0,
    "created_at": "2026-12-25T16:09:51.000000Z",
    "updated_at": "2026-12-25T16:09:53.000000Z"
  },
  "message": "Category updated successfully."
}
```

`DELETE /api/categories/6` returns `204 No Content`. Deleting a category that still has products returns `409 Conflict`:

```json
{
  "message": "Category cannot be deleted while it has products.",
  "products_count": 4
}
```

#### Products

`GET /api/products?per_page=2`

```json
{
  "data": [
    {
      "id": 20,
      "name": "Winter Jacket",
      "description": null,
      "price": "6900.00",
      "category_id": 5,
      "category": { "id": 5, "name": "Clothing" },
      "created_at": "2026-12-25T16:09:45.000000Z",
      "updated_at": "2026-12-25T16:09:45.000000Z"
    },
    {
      "id": 19,
      "name": "Running Shoes",
      "description": "Lightweight shoes with cushioned soles.",
      "price": "5600.00",
      "category_id": 5,
      "category": { "id": 5, "name": "Clothing" },
      "created_at": "2026-12-25T16:09:45.000000Z",
      "updated_at": "2026-12-25T16:09:45.000000Z"
    }
  ],
  "links": {
    "first": "http://127.0.0.1:8000/api/products?per_page=2&page=1",
    "last": "http://127.0.0.1:8000/api/products?per_page=2&page=10",
    "prev": null,
    "next": "http://127.0.0.1:8000/api/products?per_page=2&page=2"
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 10,
    "links": ["..."],
    "path": "http://127.0.0.1:8000/api/products",
    "per_page": 2,
    "to": 2,
    "total": 20
  }
}
```

`POST /api/products`

```json
{
  "name": "Laptop",
  "description": "Business laptop",
  "price": 85000,
  "category_id": 1
}
```

`201 Created` (a `SendProductNotification` job with operation `created` is queued)

```json
{
  "data": {
    "id": 21,
    "name": "Laptop",
    "description": "Business laptop",
    "price": "85000.00",
    "category_id": 1,
    "category": { "id": 1, "name": "Electronics" },
    "created_at": "2026-12-25T16:09:54.000000Z",
    "updated_at": "2026-12-25T16:09:54.000000Z"
  },
  "message": "Product created successfully."
}
```

`422` for `{"name": "", "price": "10.999", "category_id": 999}`:

```json
{
  "message": "The name field is required. (and 2 more errors)",
  "errors": {
    "name": ["The name field is required."],
    "price": ["The price field must have 0-2 decimal places."],
    "category_id": ["The selected category does not exist."]
  }
}
```

`GET /api/products/21` returns the product in the same shape as above, inside `data`.

`PUT /api/products/21` (`name`, `price` and `category_id` required)

```json
{
  "name": "Laptop Pro",
  "description": "Business laptop, 32 GB RAM",
  "price": "92500.50",
  "category_id": 1
}
```

`PATCH /api/products/21`

```json
{ "price": "89999.99" }
```

`200 OK` (a `SendProductNotification` job with operation `updated` is queued)

```json
{
  "data": {
    "id": 21,
    "name": "Laptop Pro",
    "description": "Business laptop, 32 GB RAM",
    "price": "89999.99",
    "category_id": 1,
    "category": { "id": 1, "name": "Electronics" },
    "created_at": "2026-12-25T16:09:54.000000Z",
    "updated_at": "2026-12-25T16:09:57.000000Z"
  },
  "message": "Product updated successfully."
}
```

`DELETE /api/products/21` returns `204 No Content`. Requesting it again returns `404`:

```json
{ "message": "Resource not found." }
```

An invalid `per_page`, such as `GET /api/products?per_page=500`, returns `422`:

```json
{
  "message": "The per page field must be between 1 and 100.",
  "errors": { "per_page": ["The per page field must be between 1 and 100."] }
}
```

## Testing

```bash
php artisan test
```

The suite runs on an in-memory SQLite database (see `phpunit.xml`), so it never touches your MySQL data. It signs tokens with a random secret, so it does not need your `JWT_SECRET`. Last run: **82 tests, 532 assertions, all passing.**

| Test file | Covers |
|---|---|
| `tests/Feature/AuthTest.php` | Register, login, `/me`, logout and token invalidation; missing, malformed, forged and expired tokens; tokens refused outside the `Authorization` header; validation; JSON without an `Accept` header |
| `tests/Feature/RefreshTokenTest.php` | Refresh cookie attributes (`HttpOnly`, `SameSite=Strict`, `Path=/api`, `Secure` over HTTPS), only a hash stored, rotation, expiry, reuse detection revoking every session, logout revocation, access and refresh tokens not interchangeable, cross-site requests rejected, pruning |
| `tests/Feature/SecurityHeadersTest.php` | Hardening headers on normal and error responses; HSTS only over HTTPS |
| `tests/Feature/CategoryTest.php` | Category CRUD, ordering, product counts, pagination and `per_page` validation, `?all=1`, PUT vs PATCH, unique names, 404, 409 (including a concurrent insert), 401 |
| `tests/Feature/ProductTest.php` | Product CRUD, category name in listings, pagination, a query count that does not grow with the number of products, price format, validation per field, 404, 401 |
| `tests/Feature/ProductNotificationTest.php` | Create/update queue the job (`Queue::fake`), no mail sent during the request, rejected requests queue nothing, recipient, email content and escaping, snapshot values, and a real database-queue worker run that sends both emails |
| `tests/Feature/CatalogSchemaTest.php` | Relationships, the foreign key restriction, decimal prices, idempotent seeding |
| `tests/Feature/ErrorHandlingTest.php` | No exception details in 500 responses when `APP_DEBUG=false`; generic 404 messages |

## Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`, a fresh `APP_KEY` and `JWT_SECRET`, and `REFRESH_TOKEN_COOKIE_SECURE=true`.
- Serve everything over HTTPS, with the frontend and `/api` on the same origin (reverse proxy), or at least the same site.
- Remove or change the seeded demo account (`admin@example.com` / `password`).
- Any registered user can manage the whole catalog. Restrict or disable `POST /api/register` if the API is reachable from the internet.
- Run `php artisan queue:work` under a process manager (Supervisor, systemd) and `php artisan schedule:run` every minute from cron.
- Use real SMTP credentials and keep them only in the environment.

## Project structure

```text
app/
  Data/ProductSnapshot.php              product values copied into the queued job
  Enums/ProductOperation.php            created | updated
  Http/Controllers/                     AuthController, CategoryController, ProductController
  Http/Middleware/                      ForceJsonResponse (JSON for /api), RejectCrossSiteRequests (CSRF),
                                        SecurityHeaders (hardening headers)
  Http/Requests/                        Form Requests (auth, categories, products, pagination)
  Http/Resources/                       UserResource, CategoryResource, ProductResource
  Jobs/SendProductNotification.php      queued notification job
  Mail/ProductNotificationMail.php      the email (views in resources/views/emails)
  Models/                               User (JWTSubject), Category, Product, RefreshToken
  Services/RefreshTokenService.php      issue, rotate and revoke refresh tokens
bootstrap/app.php                       routing, middleware and JSON error rendering
config/auth.php, config/jwt.php         JWT guard and access token settings
config/refresh_token.php                refresh token lifetime and cookie attributes
config/cors.php                         origins from FRONTEND_URL
database/migrations, factories, seeders
routes/api.php                          all API routes
routes/console.php                      daily pruning of expired refresh tokens
tests/Feature                           feature tests
```

## Design notes

- **Two tokens, neither stored in readable browser storage.** The short-lived access token travels in the `Authorization` header as the assessment requires. The long-lived credential is an `HttpOnly` cookie that page scripts cannot read, so an XSS bug cannot copy a session that stays valid for days.
- **Controllers stay thin.** Validation lives in Form Requests, response shapes in API Resources. Only validated fields reach `create()`/`update()`, and every model declares `$fillable`.
- **Notifications are dispatched after commit.** Saving a product and dispatching its job happen in one transaction, and the job is pushed only after the commit, so no email goes out for a change that was rolled back.
- **The 409 rule is enforced twice.** The controller checks for products first, and the `ON DELETE RESTRICT` foreign key catches a product added between that check and the delete.
- **Errors are safe.** Unknown records return a generic 404 instead of Laravel's default message, which names the model class. With `APP_DEBUG=false`, unexpected errors return only `Server Error`.
- **Composer platform.** `composer.json` pins `config.platform.php` to 8.2, so the lock file installs on every PHP version the project supports.

## AI usage

AI assistance is disclosed in [AI_USAGE.md](AI_USAGE.md).
