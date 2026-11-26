# Deployment

## Server baseline

- Ubuntu 24.04 LTS (or equivalent)
- PHP 8.3+ FPM with `bcmath`, `intl`, `gd`, `mbstring`, `openssl`, `pdo_mysql`, `curl`
- Nginx
- MySQL 8+ or PostgreSQL
- Redis 7 (recommended)
- Composer, Node.js (build stage only)
- Supervisor or systemd for queue workers
- Cron for the scheduler

## Release steps

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
npm ci
npm run build
php artisan queue:restart
```

Do not run `migrate:fresh` or `db:seed` in production. Use `db:seed` only for initial controlled setup and ensure secrets are supplied via environment.

## Environment

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://getnara.com
NARA_DOMAIN=getnara.com
NARA_FORCE_HTTPS=true
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
NARA_SANDBOX_ENABLED=false
NARA_PAYMENT_PROVIDER=monnify
```

Use a secret manager or server environment file with strict permissions (`600`). Never commit `.env`.

## Nginx

```nginx
server {
    listen 80;
    server_name getnara.com www.getnara.com;
    return 301 https://getnara.com$request_uri;
}

server {
    listen 443 ssl http2;
    server_name getnara.com;
    root /var/www/nara/public;

    index index.php;
    client_max_body_size 4m;

    ssl_certificate     /etc/letsencrypt/live/getnara.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/getnara.com/privkey.pem;

    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_read_timeout 60s;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
```

## Queue workers

Use Supervisor with separate pools for critical queues:

```ini
[program:nara-webhooks]
command=php /var/www/nara/artisan queue:work --queue=webhooks,default --sleep=1 --tries=5 --timeout=60
directory=/var/www/nara
autostart=true
autorestart=true
numprocs=2
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/nara/webhooks.log
stopwaitsecs=3600

[program:nara-settlements]
command=php /var/www/nara/artisan queue:work --queue=settlements,payouts --sleep=1 --tries=5 --timeout=120
directory=/var/www/nara
autostart=true
autorestart=true
numprocs=2
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/nara/settlements.log
stopwaitsecs=3600

[program:nara-notifications]
command=php /var/www/nara/artisan queue:work --queue=notifications --sleep=2 --tries=3
directory=/var/www/nara
autostart=true
autorestart=true
numprocs=1
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/nara/notifications.log
```

Redis example:

```dotenv
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
REDIS_CLIENT=phpredis
```

Install `php-redis` or `predis/predis`. Ensure Redis persistence/backups match your operational policy.

## Scheduler

```cron
* * * * * www-data cd /var/www/nara && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler runs `nara:expire-orders` every minute and `nara:check-payouts` every five minutes.

## Database

- Use a dedicated least-privilege database user.
- Enable automated daily backups plus binlog/PITR.
- Encrypt backups at rest; store `APP_KEY` separately.
- Test restores before launch.
- Monitor connections/locks during payout peaks.

## Webhooks

Register these provider callbacks:

```text
https://getnara.com/webhooks/monnify
https://getnara.com/webhooks/flutterwave
https://getnara.com/webhooks/fincra
```

Ensure the provider's signature secret matches the environment. Test with the provider's sandbox first. Do not expose `webhooks/sandbox` in production; the controller and provider both refuse production execution.

## Monitoring and alerts

Minimum:

- Uptime and TLS expiry
- PHP-FPM/queue errors
- Failed queue jobs and queue depth
- Invalid webhook signatures
- `requires_review` orders
- `unknown`/`failed` payouts
- Daily provider settlement report vs ledger variance
- Database/Redis disk and backup success

Use Sentry/Bugsnag or Laravel Nightwatch/Cloud monitoring. Redact account numbers, emails, tokens and provider secrets from logs.

## Go-live test

1. Create a low-value live NGN request.
2. Pay from a controlled account.
3. Confirm provider webhook, exact reconciliation and commission.
4. Confirm payout provider reference and bank credit.
5. Confirm ledger entries and receipt.
6. Repeat webhook delivery and confirm no duplicate payout.
7. Test underpayment/late payment into review, then resolve with provider evidence.
8. Only then enable additional currencies/providers.

Do not claim live USD or non-NGN African collection support until the provider contract, corridor, sandbox test and production approval are all confirmed.
