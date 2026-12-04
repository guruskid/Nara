# Backup and restore runbook

NARA stores financial records, encrypted personal data and provider references. Backups must include the database, application storage and the encryption key.

## What to back up

| Item | Why |
|---|---|
| MySQL database | Orders, collections, ledger, settlements, audit logs |
| `storage/app` | KYC documents, private uploads, local files |
| `.env` / `APP_KEY` | Encrypted columns cannot be read without the original key |
| `public/build` | Optional; can be rebuilt from source |

Never commit `.env`, database dumps or KYC documents to git.

## Automated backup script

`scripts/backup.sh` backs up the database and `storage/app`, optionally encrypts with GPG, writes SHA-256 checksums and prunes old files.

```bash
DB_DATABASE=nara DB_USERNAME=nara DB_PASSWORD=secret \
  BACKUP_DIR=/var/backups/nara BACKUP_GPG_RECIPIENT=ops@example.com \
  RETENTION_DAYS=30 ./scripts/backup.sh
```

Run it daily from cron and copy backups off the application server.

## Verify the latest backup

Verification is non-destructive. It checks that the database gzip stream and storage tarball are readable and validates the checksum manifest when available:

```bash
BACKUP_DIR=/var/backups/nara ./scripts/verify-backup.sh
```

Run this after every backup and alert if it exits non-zero. A successful archive check is not a substitute for a quarterly restore drill into a separate staging database.

## Daily database backup


```bash
mkdir -p /var/backups/nara

mysqldump \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  --default-character-set=utf8mb4 \
  -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" \
  "$DB_DATABASE" \
  | gzip > "/var/backups/nara/nara-$(date +%F-%H%M).sql.gz"
```

Retain at least 30 daily backups and 12 monthly backups. Encrypt backups at rest and restrict access to finance/engineering.

## Storage backup

```bash
tar -czf "/var/backups/nara/storage-$(date +%F).tar.gz" -C /path/to/nara storage/app
```

## Encryption key

Escrow `APP_KEY` in a password manager or secrets vault. Without it:

- encrypted creator/payer contact details are unreadable
- encrypted beneficiary account numbers are unreadable
- encrypted MFA secrets cannot be decrypted

Do not rotate `APP_KEY` without a planned re-encryption migration.

## Restore procedure

1. Put the application in maintenance mode:

```bash
php artisan down --retry=60
```

2. Restore the database into a **new** database first:

```bash
mysql -h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE_RESTORE" < nara.sql
```

3. Verify critical tables:

```sql
SELECT COUNT(*) FROM payment_orders;
SELECT COUNT(*) FROM collections;
SELECT COUNT(*) FROM settlements;
SELECT COUNT(*) FROM financial_ledger;
SELECT COUNT(*) FROM failed_jobs;
```

4. Point a staging `.env` at the restored database and run:

```bash
php artisan migrate --force
php artisan nara:daily-reconciliation --date="$(date +%F)"
```

5. Restore `storage/app` and confirm KYC document downloads work.

6. Switch production traffic to the restored database only after validation.

7. Bring the application back:

```bash
php artisan up
```

## Restore drills

Run a restore drill every quarter:

- restore into a separate database
- verify row counts and a sample settlement chain
- confirm encrypted fields decrypt with the escrowed `APP_KEY`
- confirm the queue worker and scheduler start cleanly
- record restore time and any failures

## Queue and scheduler after restore

```bash
php artisan queue:work --queue=default,notifications,webhooks --tries=3
php artisan schedule:work
```

Verify:

```bash
php artisan schedule:list
curl -s https://your-domain/api/v1/health
```

The health endpoint reports database, cache, storage and the queue worker heartbeat. A missing heartbeat means no worker has run `nara:queue-heartbeat` in the last 10 minutes.

## Retention

- Keep daily database backups for 30 days.
- Keep monthly backups for 12 months.
- Keep KYC documents only as long as required by applicable regulation.
- `php artisan nara:prune-personal-data --days=365` anonymises old terminal order contact data; it does not delete financial ledger records.

## Incident checks

If data loss is suspected:

1. Stop payout retries and admin write actions.
2. Preserve the current database and logs before restoring.
3. Compare collections, settlements and payouts against provider statements.
4. Use `php artisan nara:daily-reconciliation` and the admin reconciliation page.
5. Do not mark an order settled without verified provider payout confirmation.
