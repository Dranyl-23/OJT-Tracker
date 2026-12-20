#!/usr/bin/env bash
# Verifies and restores a snapshot created by scripts/backup.sh.
#
# Usage:
#   ./scripts/restore.sh <backup-dir> --verify-only
#   ./scripts/restore.sh <backup-dir> --target-db ojt_restore_drill
#   ./scripts/restore.sh <backup-dir> --yes
set -euo pipefail

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
DEFAULT_PROJECT_DIR="$(CDPATH= cd -- "${SCRIPT_DIR}/.." && pwd)"

PROJECT_DIR="${DEFAULT_PROJECT_DIR}"
BACKUP_PATH=""
VERIFY_ONLY=0
TARGET_DB=""
ASSUME_YES=0

usage() {
    cat <<'EOF'
Usage: ./scripts/restore.sh <backup-dir> [options]

Options:
  --verify-only           Verify SHA256SUMS and archive readability only
  --target-db DB_NAME     Restore DB into a scratch database (non-destructive drill)
  --yes                   Skip interactive confirmation for full live restore
  --project-dir DIR       Repository / Compose root (default: parent of scripts/)
  -h, --help              Show this help message
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --verify-only)
            VERIFY_ONLY=1
            shift
            ;;
        --target-db)
            TARGET_DB="${2:?Missing value for --target-db}"
            shift 2
            ;;
        --yes)
            ASSUME_YES=1
            shift
            ;;
        --project-dir)
            PROJECT_DIR="${2:?Missing value for --project-dir}"
            shift 2
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        -*)
            echo "Unknown option: $1" >&2
            usage >&2
            exit 1
            ;;
        *)
            if [[ -z "$BACKUP_PATH" ]]; then
                BACKUP_PATH="$1"
                shift
            else
                echo "Unexpected argument: $1" >&2
                usage >&2
                exit 1
            fi
            ;;
    esac
done

if [[ -z "$BACKUP_PATH" ]]; then
    echo "ERROR: Backup snapshot directory is required." >&2
    usage >&2
    exit 1
fi

if [[ ! -d "$BACKUP_PATH" ]]; then
    echo "ERROR: Backup directory does not exist: ${BACKUP_PATH}" >&2
    exit 1
fi

for required_file in SHA256SUMS mysql.sql.gz backend-storage.tar.gz; do
    if [[ ! -f "${BACKUP_PATH}/${required_file}" ]]; then
        echo "ERROR: Missing ${required_file} inside ${BACKUP_PATH}" >&2
        exit 1
    fi
done

echo "[1/3] Verifying SHA-256 checksums and archive integrity..."
(
    cd "$BACKUP_PATH"
    sha256sum -c SHA256SUMS
    gzip -t mysql.sql.gz
    tar -tzf backend-storage.tar.gz >/dev/null
)

if [[ "$VERIFY_ONLY" -eq 1 ]]; then
    echo "Verification passed: ${BACKUP_PATH}"
    exit 0
fi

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
MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-$(read_env_value MYSQL_ATTR_SSL_CA)}"
AVATAR_DISK="${AVATAR_DISK:-$(read_env_value AVATAR_DISK)}"
AVATAR_DISK="${AVATAR_DISK:-local}"
PROJECT_NAME="${COMPOSE_PROJECT_NAME:-$(read_env_value COMPOSE_PROJECT_NAME)}"
PROJECT_NAME="${PROJECT_NAME:-ojt-duty-hours-tracker}"

run_mysql_cmd() {
    local target_schema="${1:-}"
    local mysql_container
    mysql_container="$(docker compose ps -q mysql 2>/dev/null || true)"

    if [[ "$DB_HOST" == "mysql" || "$DB_HOST" == "127.0.0.1" || "$DB_HOST" == "localhost" ]] && [[ -n "$mysql_container" ]]; then
        if [[ -n "$target_schema" ]]; then
            docker compose exec -T mysql sh -c \
                'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$1"' _ "$target_schema"
        else
            docker compose exec -T mysql sh -c \
                'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD"'
        fi
        return
    fi

    if [[ "$DB_HOST" == "mysql" ]]; then
        echo "ERROR: mysql container is not running and external DB_HOST is not configured." >&2
        exit 1
    fi

    local ssl_flags=(--ssl-mode=REQUIRED)
    local docker_ssl_mounts=()
    if [[ -n "$MYSQL_ATTR_SSL_CA" && -f "$MYSQL_ATTR_SSL_CA" ]]; then
        docker_ssl_mounts=(-v "${MYSQL_ATTR_SSL_CA}:/tmp/mysql-ca.crt:ro")
        ssl_flags=(--ssl-mode=VERIFY_CA --ssl-ca=/tmp/mysql-ca.crt)
    fi

    if [[ -n "$target_schema" ]]; then
        docker run --rm -i --network host "${docker_ssl_mounts[@]}" -e MYSQL_PWD="$DB_PASSWORD" mysql:8.4 \
            mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "${ssl_flags[@]}" "$target_schema"
    else
        docker run --rm -i --network host "${docker_ssl_mounts[@]}" -e MYSQL_PWD="$DB_PASSWORD" mysql:8.4 \
            mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "${ssl_flags[@]}"
    fi
}

cd "$PROJECT_DIR"

if [[ -n "$TARGET_DB" ]]; then
    if ! [[ "$TARGET_DB" =~ ^[A-Za-z0-9_]+$ ]]; then
        echo "ERROR: Invalid scratch database name '${TARGET_DB}'." >&2
        exit 1
    fi

    echo "[2/3] Creating scratch database (${TARGET_DB}) and restoring dump..."
    run_mysql_cmd <<< "CREATE DATABASE IF NOT EXISTS \`${TARGET_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

    gzip -dc "${BACKUP_PATH}/mysql.sql.gz" | run_mysql_cmd "$TARGET_DB"

    echo "[3/3] Scratch restore counts for ${TARGET_DB}:"
    run_mysql_cmd "$TARGET_DB" <<< "SELECT (SELECT COUNT(*) FROM users) AS users, (SELECT COUNT(*) FROM ojt_policies) AS policies, (SELECT COUNT(*) FROM attendance_records) AS attendance_records, (SELECT COUNT(*) FROM activity_logs) AS activity_logs, (SELECT COUNT(*) FROM audit_logs) AS audit_logs;"

    echo "Scratch restore drill completed. Drop it when finished with:"
    echo "  DROP DATABASE \`${TARGET_DB}\`;"
    exit 0
fi

if [[ "$ASSUME_YES" -ne 1 ]]; then
    read -r -p "This will overwrite live database '${DB_DATABASE}' (${DB_HOST}:${DB_PORT}) and private storage from ${BACKUP_PATH}. Continue? [y/N] " reply
    if [[ ! "$reply" =~ ^[Yy]$ ]]; then
        echo "Aborted."
        exit 1
    fi
fi

echo "[2/3] Stopping application traffic and restoring MySQL + private storage..."
STOP_SERVICES=()
for svc in frontend scheduler queue backend; do
    if [[ -n "$(docker compose ps -q "$svc" 2>/dev/null || true)" ]]; then
        STOP_SERVICES+=("$svc")
    fi
done
if [[ ${#STOP_SERVICES[@]} -gt 0 ]]; then
    docker compose stop "${STOP_SERVICES[@]}"
fi

gzip -dc "${BACKUP_PATH}/mysql.sql.gz" | run_mysql_cmd "$DB_DATABASE"

VOLUME_NAME="$(docker volume ls -q --filter "label=com.docker.compose.project=${PROJECT_NAME}" --filter "label=com.docker.compose.volume=backend_storage" | head -n 1 || true)"
VOLUME_NAME="${VOLUME_NAME:-${PROJECT_NAME}_backend_storage}"
if docker volume inspect "$VOLUME_NAME" >/dev/null 2>&1; then
    docker run --rm -i -v "${VOLUME_NAME}:/target" alpine:3.21 sh -c \
        'find /target -mindepth 1 -delete && tar -xzf - -C /target && chown -R 82:82 /target' \
        < "${BACKUP_PATH}/backend-storage.tar.gz"
elif [[ "$AVATAR_DISK" == "s3" ]]; then
    echo "Note: AVATAR_DISK=s3; restore bucket objects from your off-site S3/R2 snapshot if needed."
else
    echo "ERROR: Could not locate ${VOLUME_NAME} volume." >&2
    exit 1
fi

echo "[3/3] Starting application services..."
docker compose up -d backend queue scheduler frontend

echo "Live restore completed from ${BACKUP_PATH}."
