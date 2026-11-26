# Installation

## Requirements

- PHP 8.3 or newer with `bcmath`, `intl`, `gd`, `mbstring`, `openssl`, `pdo_mysql` (or `pdo_pgsql`)
- Composer 2
- Node.js 20+ and npm
- MySQL 8+ or PostgreSQL 14+
- Redis (recommended for production cache/queues/sessions; database drivers are supported)
- A supported payment provider account for live collections

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configure `DB_*` in `.env`. MySQL example:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nara
DB_USERNAME=nara
DB_PASSWORD=secret
```

Set an administrator password before seeding:

```dotenv
NARA_ADMIN_EMAIL=you@example.com
NARA_ADMIN_PASSWORD=a-long-unique-password
```

Run migrations and seeders:

```bash
php artisan migrate --seed
php artisan nara:sync-providers
```

Build frontend assets:

```bash
npm install
npm run build
```

Run the application:

```bash
php artisan serve
```

In separate terminals:

```bash
php artisan queue:work --queue=default,webhooks,settlements,payouts,notifications
php artisan schedule:work
```

The scheduler also needs cron in production; see [Deployment](DEPLOYMENT.md).

## Developer accounts

Developers register and sign in normally at `/register` and `/login`. Their role routes them to `/developer`, where they can create sandbox API keys, revoke their own keys and view API-created orders.

Administrators are separate privileged accounts created by the seeder and managed at `/admin`. Administrators sign in separately at `/admin/login` with MFA. Live API keys are administrator-issued.

## Creating an administrator

```bash
php artisan nara:create-admin admin@getnara.com --name="NARA Administrator" --role=super_admin
```

You will be prompted for a password when `--password` is omitted. Add `--reset-mfa` if an administrator needs to enrol their authenticator again.

Alternatively, set `NARA_ADMIN_EMAIL` and `NARA_ADMIN_PASSWORD` in `.env` before running `php artisan db:seed --class=AdminUserSeeder`.

## First admin login

1. Open `/admin/login`.
2. Sign in with `NARA_ADMIN_EMAIL` / `NARA_ADMIN_PASSWORD`.
3. Add the displayed secret to an authenticator app and confirm the 6-digit code.
4. Store the recovery codes. They are shown once.
5. Change the administrator password if the seeder used the local development default.

MFA is mandatory for dashboard access.

## Sandbox mode

`.env.example` enables the sandbox provider locally:

```dotenv
NARA_PAYMENT_PROVIDER=sandbox
NARA_SANDBOX_ENABLED=true
NARA_SANDBOX_WEBHOOK_SECRET=random-long-secret
```

The sandbox is hard-disabled when `APP_ENV=production`. Sandbox test accounts are labelled and use reserved test prefixes. No real money moves.

## Tests

Create a test database:

```sql
CREATE DATABASE nara_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`phpunit.xml` uses:

```xml
<env name="DB_CONNECTION" value="mysql"/>
<env name="DB_DATABASE" value="nara_test"/>
<env name="DB_USERNAME" value="root"/>
<env name="DB_PASSWORD" value="root"/>
```

Adjust those values for your machine, then:

```bash
php artisan test
```

The suite refreshes the test database. Never point it at production.

## Common commands

```bash
php artisan nara:sync-providers   # add providers missing from the DB, never resets admin settings
php artisan nara:create-api-client "My integration" --sandbox --rate=60
php artisan nara:expire-orders    # scheduled every minute
php artisan nara:check-payouts    # scheduled every five minutes
php artisan route:list --except-vendor
php artisan queue:failed
```

## Troubleshooting

- **`522` / cURL errors during provider calls**: check outbound HTTPS and provider base URLs.
- **No payout after a sandbox payment**: ensure a queue worker is running with the `webhooks,settlements,payouts` queues.
- **`No enabled payment provider supports...`**: enable a provider in Admin → Providers and assign the capability/currency.
- **`Vite manifest not found`**: run `npm run build`.
- **Management link lost**: NARA is accountless; the raw management token is not recoverable. Create a new request.
