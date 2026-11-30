#!/usr/bin/env bash
set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-nara}"
DB_USERNAME="${DB_USERNAME:-root}"
DB_PASSWORD="${DB_PASSWORD:-}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/nara}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
STAMP="$(date +%F-%H%M)"

mkdir -p "${BACKUP_DIR}"

DB_FILE="${BACKUP_DIR}/nara-db-${STAMP}.sql.gz"
STORAGE_FILE="${BACKUP_DIR}/nara-storage-${STAMP}.tar.gz"

mysqldump \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  --default-character-set=utf8mb4 \
  -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USERNAME}" -p"${DB_PASSWORD}" \
  "${DB_DATABASE}" | gzip > "${DB_FILE}"

tar -czf "${STORAGE_FILE}" -C "${APP_DIR}" storage/app

if [ -n "${BACKUP_GPG_RECIPIENT:-}" ]; then
  gpg --batch --yes --encrypt --recipient "${BACKUP_GPG_RECIPIENT}" "${DB_FILE}"
  gpg --batch --yes --encrypt --recipient "${BACKUP_GPG_RECIPIENT}" "${STORAGE_FILE}"
  rm -f "${DB_FILE}" "${STORAGE_FILE}"
  DB_FILE="${DB_FILE}.gpg"
  STORAGE_FILE="${STORAGE_FILE}.gpg"
fi

find "${BACKUP_DIR}" -type f -name 'nara-*' -mtime "+${RETENTION_DAYS}" -delete

echo "Database backup: ${DB_FILE}"
echo "Storage backup:  ${STORAGE_FILE}"
