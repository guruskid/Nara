#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/nara}"
DB_FILE="${1:-$(find "${BACKUP_DIR}" -maxdepth 1 -type f -name 'nara-db-*.sql.gz' -printf '%T@ %p\n' | sort -nr | head -1 | cut -d' ' -f2-)}"
STORAGE_FILE="${2:-$(find "${BACKUP_DIR}" -maxdepth 1 -type f -name 'nara-storage-*.tar.gz' -printf '%T@ %p\n' | sort -nr | head -1 | cut -d' ' -f2-)}"

if [[ -z "${DB_FILE}" || -z "${STORAGE_FILE}" ]]; then
  echo "Usage: BACKUP_DIR=/var/backups/nara $0 [database.sql.gz] [storage.tar.gz]" >&2
  exit 2
fi

[[ -s "${DB_FILE}" ]] || { echo "Database backup is missing or empty: ${DB_FILE}" >&2; exit 1; }
[[ -s "${STORAGE_FILE}" ]] || { echo "Storage backup is missing or empty: ${STORAGE_FILE}" >&2; exit 1; }

gzip -t "${DB_FILE}"
tar -tzf "${STORAGE_FILE}" >/dev/null

STAMP="$(basename "${DB_FILE}" | sed -E 's/^nara-db-//; s/\.sql\.gz$//')"
CHECKSUM_FILE="$(dirname "${DB_FILE}")/nara-${STAMP}.sha256"
if [[ -f "${CHECKSUM_FILE}" ]]; then
  sha256sum --check "${CHECKSUM_FILE}"
else
  echo "Warning: checksum manifest not found; archive integrity checks passed without checksum verification." >&2
fi

echo "Backup verification passed."
echo "Database: ${DB_FILE}"
echo "Storage:  ${STORAGE_FILE}"
