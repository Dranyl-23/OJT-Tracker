#!/usr/bin/env bash
# Creates a verified, compressed snapshot of the MySQL database and private
# backend storage (uploaded profile photos), prunes old snapshots, and
# optionally syncs snapshots off-host via rclone.
#
# Usage:
#   ./scripts/backup.sh [--output-dir DIR] [--retention-days DAYS] [--no-sync]
set -euo pipefail
umask 077

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
DEFAULT_PROJECT_DIR="$(CDPATH= cd -- "${SCRIPT_DIR}/.." && pwd)"

PROJECT_DIR="${DEFAULT_PROJECT_DIR}"
CLI_OUTPUT_DIR=""
CLI_RETENTION_DAYS=""
NO_SYNC=0

usage() {
    cat <<'EOF'
Usage: ./scripts/backup.sh [options]

Options:
  --project-dir DIR       Repository / Compose root (default: parent of scripts/)
  --output-dir DIR        Override BACKUP_DIR from .env (default: ./backups)
  --retention-days N      Days to retain local snapshots (default: 14)
  --no-sync               Skip BACKUP_RCLONE_REMOTE off-site sync
  -h, --help              Show this help message
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --project-dir)
            PROJECT_DIR="${2:?Missing value for --project-dir}"
            shift 2
            ;;
        --output-dir)
            CLI_OUTPUT_DIR="${2:?Missing value for --output-dir}"
            shift 2
            ;;
        --retention-days)
            CLI_RETENTION_DAYS="${2:?Missing value for --retention-days}"
            shift 2
            ;;
        --no-sync)
            NO_SYNC=1
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            echo "Unknown argument: $1" >&2
            usage >&2
            exit 1
            ;;
    esac
done

ENV_FILE="${PROJECT_DIR}/.env"
if [[ ! -f "$ENV_FILE" ]]; then
    echo "ERROR: ${ENV_FILE} not found." >&2
    exit 1
fi

read_env_value() {
    local key="$1"
    local line=""
    line="$(grep -E "^${key}=" "$ENV_FILE" | tail -n 1 || true)"
    if [[ -z "$line" ]]; then
        return 0
    fi
    local value="${line#*=}"
    value="${value%$'\r'}"
    if [[ ${#value} -ge 2 && "${value:0:1}" == '"' && "${value: -1}" == '"' ]]; then
        value="${value:1:${#value}-2}"
    elif [[ ${#value} -ge 2 && "${value:0:1}" == "'" && "${value: -1}" == "'" ]]; then
        value="${value:1:${#value}-2}"
    fi
    printf '%s' "$value"
}

DB_DATABASE="${DB_DATABASE:-$(read_env_value DB_DATABASE)}"
DB_DATABASE="${DB_DATABASE:-ojt_tracker}"
DB_HOST="${DB_HOST:-$(read_env_value DB_HOST)}"
DB_HOST="${DB_HOST:-mysql}"
DB_PORT="${DB_PORT:-$(read_env_value DB_PORT)}"
DB_PORT="${DB_PORT:-3306}"
DB_USERNAME="${DB_USERNAME:-$(read_env_value DB_USERNAME)}"
DB_USERNAME="${DB_USERNAME:-ojt}"
DB_PASSWORD="${DB_PASSWORD:-$(read_env_value DB_PASSWORD)}"
DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD:-$(read_env_value DB_ROOT_PASSWORD)}"
MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-$(read_env_value MYSQL_ATTR_SSL_CA)}"
AVATAR_DISK="${AVATAR_DISK:-$(read_env_value AVATAR_DISK)}"
AVATAR_DISK="${AVATAR_DISK:-local}"

if [[ "$DB_HOST" == "mysql" && -z "$DB_ROOT_PASSWORD" && -z "$DB_PASSWORD" ]]; then
    echo "ERROR: DB_ROOT_PASSWORD or DB_PASSWORD is required in ${ENV_FILE}." >&2
    exit 1
fi

BACKUP_DIR="${CLI_OUTPUT_DIR:-${BACKUP_DIR:-$(read_env_value BACKUP_DIR)}}"
BACKUP_DIR="${BACKUP_DIR:-${PROJECT_DIR}/backups}"
if [[ "${BACKUP_DIR}" != /* ]]; then
    BACKUP_DIR="${PROJECT_DIR}/${BACKUP_DIR#./}"
fi

RETENTION_DAYS="${CLI_RETENTION_DAYS:-${BACKUP_RETENTION_DAYS:-$(read_env_value BACKUP_RETENTION_DAYS)}}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
if ! [[ "$RETENTION_DAYS" =~ ^[0-9]+$ ]]; then
    echo "ERROR: BACKUP_RETENTION_DAYS must be a non-negative integer (got '${RETENTION_DAYS}')." >&2
    exit 1
fi

PROJECT_NAME="${COMPOSE_PROJECT_NAME:-$(read_env_value COMPOSE_PROJECT_NAME)}"
PROJECT_NAME="${PROJECT_NAME:-ojt-duty-hours-tracker}"

RCLONE_REMOTE="${BACKUP_RCLONE_REMOTE:-$(read_env_value BACKUP_RCLONE_REMOTE)}"

cd "$PROJECT_DIR"

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

STAMP="$(date -u +%Y%m%d-%H%M%S)"
STAGING_DIR="${BACKUP_DIR}/.tmp-${STAMP}"
TARGET_DIR="${BACKUP_DIR}/${STAMP}"

cleanup() {
    if [[ -n "${STAGING_DIR:-}" && -d "$STAGING_DIR" ]]; then
        rm -rf "$STAGING_DIR"
    fi
}
trap cleanup EXIT

mkdir -p "$STAGING_DIR"

echo "[1/4] Dumping MySQL database (${DB_DATABASE} @ ${DB_HOST}:${DB_PORT})..."
DUMP_SQL="${STAGING_DIR}/mysql.sql"
MYSQL_CONTAINER_ID="$(docker compose ps -q mysql 2>/dev/null || true)"

if [[ "$DB_HOST" == "mysql" || "$DB_HOST" == "127.0.0.1" || "$DB_HOST" == "localhost" ]] && [[ -n "$MYSQL_CONTAINER_ID" ]]; then
    if [[ -n "$DB_ROOT_PASSWORD" ]]; then
        docker compose exec -T mysql sh -c \
            'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --quick --default-character-set=utf8mb4 "$1"' \
            _ "$DB_DATABASE" > "$DUMP_SQL"
    else
        docker compose exec -T mysql sh -c \
            'exec mysqldump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" --single-transaction --routines --triggers --quick --no-tablespaces --default-character-set=utf8mb4 "$1"' \
            _ "$DB_DATABASE" > "$DUMP_SQL"
    fi
elif [[ "$DB_HOST" != "mysql" ]]; then
    if [[ -z "$DB_USERNAME" || -z "$DB_PASSWORD" ]]; then
        echo "ERROR: DB_USERNAME and DB_PASSWORD are required for external DB host ${DB_HOST}." >&2
        exit 1
    fi
    SSL_FLAGS=(--ssl-mode=REQUIRED)
    DOCKER_SSL_MOUNTS=()
    if [[ -n "$MYSQL_ATTR_SSL_CA" && -f "$MYSQL_ATTR_SSL_CA" ]]; then
        DOCKER_SSL_MOUNTS=(-v "${MYSQL_ATTR_SSL_CA}:/tmp/mysql-ca.crt:ro")
        SSL_FLAGS=(--ssl-mode=VERIFY_CA --ssl-ca=/tmp/mysql-ca.crt)
    fi
    docker run --rm --network host "${DOCKER_SSL_MOUNTS[@]}" -e MYSQL_PWD="$DB_PASSWORD" mysql:8.4 \
        mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" \
        --single-transaction --routines --triggers --quick --no-tablespaces --set-gtid-purged=OFF \
        "${SSL_FLAGS[@]}" --default-character-set=utf8mb4 "$DB_DATABASE" > "$DUMP_SQL"
else
    echo "ERROR: mysql container is not running. Start the stack or configure external DB_HOST before backing up." >&2
    exit 1
fi

if ! tail -n 5 "$DUMP_SQL" | grep -q -- "-- Dump completed"; then
    echo "ERROR: mysqldump output did not complete cleanly." >&2
    exit 1
fi

gzip -9 "$DUMP_SQL"
gzip -t "${STAGING_DIR}/mysql.sql.gz"

echo "[2/4] Archiving private storage volume (AVATAR_DISK=${AVATAR_DISK})..."
STORAGE_TAR="${STAGING_DIR}/backend-storage.tar.gz"
BACKEND_ID="$(docker compose ps -q backend 2>/dev/null || true)"

if [[ -n "$BACKEND_ID" ]]; then
    docker compose exec -T backend tar -czf - -C /var/www/html/storage/app/private . > "$STORAGE_TAR"
else
    VOLUME_NAME="$(docker volume ls -q --filter "label=com.docker.compose.project=${PROJECT_NAME}" --filter "label=com.docker.compose.volume=backend_storage" | head -n 1 || true)"
    VOLUME_NAME="${VOLUME_NAME:-${PROJECT_NAME}_backend_storage}"
    if docker volume inspect "$VOLUME_NAME" >/dev/null 2>&1; then
        docker run --rm -v "${VOLUME_NAME}:/data:ro" alpine:3.21 tar -czf - -C /data . > "$STORAGE_TAR"
    elif [[ "$AVATAR_DISK" == "s3" ]]; then
        tar -czf "$STORAGE_TAR" --files-from /dev/null
    else
        echo "ERROR: Could not locate running backend container or ${VOLUME_NAME} volume." >&2
        exit 1
    fi
fi

tar -tzf "$STORAGE_TAR" >/dev/null

echo "[3/4] Writing manifest and SHA-256 checksums..."
GIT_SHA="unknown"
if command -v git >/dev/null 2>&1 && git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    GIT_SHA="$(git rev-parse --short HEAD 2>/dev/null || echo unknown)"
fi

cat > "${STAGING_DIR}/MANIFEST.txt" <<EOF
created_utc=${STAMP}
database=${DB_DATABASE}
db_host=${DB_HOST}
avatar_disk=${AVATAR_DISK}
git_commit=${GIT_SHA}
mysql_archive_bytes=$(wc -c < "${STAGING_DIR}/mysql.sql.gz")
storage_archive_bytes=$(wc -c < "${STORAGE_TAR}")
note=Store .env (APP_KEY, DB, Redis, and AWS/R2 credentials) separately in a secret manager. Sync R2/S3 bucket snapshots separately via rclone if AVATAR_DISK=s3.
EOF

(
    cd "$STAGING_DIR"
    sha256sum mysql.sql.gz backend-storage.tar.gz MANIFEST.txt > SHA256SUMS
)

mv "$STAGING_DIR" "$TARGET_DIR"
STAGING_DIR=""
chmod 700 "$TARGET_DIR"
chmod 600 "$TARGET_DIR"/*

echo "[4/4] Applying retention (${RETENTION_DAYS} days)..."
if [[ "$RETENTION_DAYS" -gt 0 ]]; then
    while IFS= read -r -d '' old_dir; do
        if [[ "$old_dir" != "$TARGET_DIR" ]]; then
            echo "Pruning expired backup: ${old_dir}"
            rm -rf "$old_dir"
        fi
    done < <(find "$BACKUP_DIR" -maxdepth 1 -mindepth 1 -type d -regextype posix-extended -regex '.*/[0-9]{8}-[0-9]{6}' -mtime "+${RETENTION_DAYS}" -print0)
fi

if [[ "$NO_SYNC" -eq 0 && -n "$RCLONE_REMOTE" ]]; then
    if ! command -v rclone >/dev/null 2>&1; then
        echo "ERROR: BACKUP_RCLONE_REMOTE is set (${RCLONE_REMOTE}) but rclone is not installed." >&2
        exit 1
    fi
    echo "Syncing backups off-site to ${RCLONE_REMOTE}..."
    rclone sync --fast-list "$BACKUP_DIR" "$RCLONE_REMOTE"
fi

echo "Backup completed cleanly: ${TARGET_DIR}"
ls -lh "$TARGET_DIR"
