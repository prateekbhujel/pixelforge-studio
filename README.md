# Pixelforge Studio

Laravel 13, Vue 3, Inertia v2, Tailwind CSS v4, and PostgreSQL application built for the Pixelforge Senior Product Engineer assessment, including simulated credit balances and the operator profit and usage reconciliation report.

## Demo Accounts

Run `php artisan db:seed` to create the seeded accounts (idempotent across repeated runs):

| Role | Email | Password | Initial Balance | Access |
| :--- | :--- | :--- | :--- | :--- |
| Admin Operator | `admin@pixelforge.local` | `password` | `$25.00` | Studio (`/`) and Admin Report (`/admin/reports`) |
| Creator User | `creator@pixelforge.local` | `password` | `$10.00` | Studio (`/`) |

New users can also register at `/register` and add simulated credits (`+$5`, `+$25`, `+$100`) from the studio header.

## Architecture Notes

- **BIGINT nanodollar accounting (`app/Support/Money.php`, `resources/js/lib/pricing.js`)**: Every monetary value is stored as a 64-bit integer (`BIGINT`) in nanodollars (`1 USD = 1_000_000_000`). Both PHP (`Money` and `PricingService`) and Vue (`BigInt`) perform exact integer arithmetic with zero floating-point drift.
- **Dynamic pricing and Unicode estimation (`app/Services/Pixelforge/PricingService.php`)**: Fetches and caches `GET /v1/pricing` (with a 24-hour fallback cache during transient outages), counts prompt characters by Unicode code points (`mb_strlen($prompt, 'UTF-8')` and `[...prompt].length`), estimates expected and max costs with a 25% markup, and settles completed generations strictly from each generation's own `rates` snapshot plus `usage`.
- **Atomic hold/settle ledger (`app/Actions/Generations/`, `app/Actions/Billing/`)**:
  - `CreateGeneration` locks the `User` row (`lockForUpdate()`) inside a database transaction, verifies available balance covers the maximum billed cost, writes an append-only `credit_ledger_entries` hold with a unique `idempotency_key`, creates the `generations` row (`pending_submission`), and dispatches `SubmitGenerationJob`.
  - `SettleGeneration` and `FailGeneration` lock `User` before `Generation` to avoid deadlocks, guard terminal states idempotently, release any unused hold on `succeeded`, and refund 100% on `failed` (`billed_cost_nanodollars = 0`, `provider_cost_nanodollars = 0`).
  - `SyncGenerationState` enforces monotonic state transitions (`pending_submission` -> `queued` -> `processing` -> `succeeded` or `failed`) across job submission, webhooks, and stale polling.
- **HMAC webhooks, retries, and stale reconciliation (`app/Jobs/SubmitGenerationJob.php`, `app/Http/Controllers/PixelforgeWebhookController.php`, `app/Console/Commands/PollStaleGenerationsCommand.php`)**:
  - `SubmitGenerationJob` sends `Idempotency-Key` and `metadata.local_generation_id` to `POST /v1/generations`, respects `Retry-After` on `429`/`503` with a 60-second backoff cap, and immediately fails and refunds on `400 content_policy_violation`, `429 daily_limit_exceeded`, or exhausted retries.
  - `POST /webhooks/pixelforge` runs outside web session/CSRF middleware, verifies constant-time `hash_equals()` HMAC-SHA256 signatures over the raw body within a 300-second replay window, returns `204` to `ping`, deduplicates `evt_` IDs via unique `webhook_events.event_id`, and matches generations by `provider_id` or `metadata.local_generation_id` (handling webhooks that arrive before the `POST` returns).
  - `php artisan pixelforge:poll-stale` runs every minute on the scheduler to reconcile active generations stuck longer than 90 seconds if webhook delivery fails.
- **UTC `/v1/usage` operator report (`app/Services/AdminReportService.php`, `/admin/reports`)**: Aggregates daily and per-user spend, provider cost, and profit grouped strictly by UTC `completed_at`, and reconciles live against `GET /v1/usage` to confirm a `$0.000000000` delta.
- **Security hardening**: Strict `FormRequest` validation (enums, 4,000 Unicode chars, max 4 public `http(s)` reference URLs rejecting private/loopback/reserved hosts), `GenerationPolicy`, `EnsureUserIsAdmin`, `SecurityHeaders` middleware, and named `RateLimiter` throttles.

## Local Setup

1. Install dependencies and initialize `.env`:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

2. Configure PostgreSQL (or local SQLite) and your local Pixelforge API key in `.env`:

```env
APP_TIMEZONE=UTC

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=pixelforge_studio
DB_USERNAME=postgres
DB_PASSWORD=

PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=<your-local-pixelforge-api-key>
PIXELFORGE_WEBHOOK_SECRET=<your-local-webhook-signing-secret>
```

3. Run migrations, seed the demo accounts, and build frontend assets:

```bash
php artisan migrate
php artisan db:seed
npm run build
```

4. Start the web server, queue worker, and scheduler:

```bash
php artisan serve
php artisan queue:work --tries=5
php artisan schedule:work
```

5. Expose `POST /webhooks/pixelforge` with Cloudflare Tunnel, ngrok, or Expose, set that public URL on your local Pixelforge API key, and copy its signing secret into `PIXELFORGE_WEBHOOK_SECRET`.

## Cloud Deployment (Laravel Cloud / Production)

1. Create a dedicated **production** Pixelforge API key so `GET /v1/usage` reconciles exclusively against deployed traffic.
2. Provision a PostgreSQL database and configure production environment variables:

```env
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_URL=https://<your-deployed-domain>

DB_CONNECTION=pgsql
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=<your-production-pixelforge-api-key>
PIXELFORGE_WEBHOOK_SECRET=<your-production-webhook-signing-secret>
```

3. Configure the deploy commands and background processes:
   - **Build**: `composer install --no-dev --optimize-autoloader && npm ci && npm run build`
   - **Deploy**: `php artisan migrate --force && php artisan db:seed --force && php artisan optimize`
   - **Queue worker**: `php artisan queue:work --tries=5 --sleep=1`
   - **Scheduler**: enable the Laravel scheduler (`php artisan schedule:run` every minute) so `pixelforge:poll-stale` runs continuously.
4. Set your production Pixelforge API key webhook URL to `https://<your-deployed-domain>/webhooks/pixelforge`, copy its signing secret into `PIXELFORGE_WEBHOOK_SECRET`, and send a test `ping` event from the Pixelforge dashboard (expects HTTP `204`).

## Verification

```bash
vendor/bin/pint --test
php artisan test
npm run build
```
