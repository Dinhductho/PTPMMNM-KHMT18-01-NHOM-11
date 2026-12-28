#!/usr/bin/env bash
set -euo pipefail

mkdir -p /app/web-php/uploads /app/database /tmp/database /tmp
chmod 777 /app/web-php/uploads /app/database /tmp/database 2>/dev/null || true

# Auto-fallback SQLite DB path to /tmp if container root filesystem is read-only
if ! touch /app/database/.write_test 2>/dev/null; then
  export SUBTITLE_DB_PATH="/tmp/database/subtitle_app.db"
else
  rm -f /app/database/.write_test 2>/dev/null || true
fi

if [ ! -f "${SUBTITLE_AUTH_STORE_PATH:-/tmp/subtitle_users.json}" ]; then
  echo '{"users":[]}' > "${SUBTITLE_AUTH_STORE_PATH:-/tmp/subtitle_users.json}"
fi

# Start Python FastAPI backend on internal localhost:8000
cd /app/python-api
/opt/venv/bin/uvicorn main:app --host 127.0.0.1 --port 8000 &

# Start PHP 8.3 multi-worker server listening on $PORT (default 80 for Vercel/Cloud Containers)
cd /app
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php \
  -S "0.0.0.0:${PORT:-80}" \
  -d upload_max_filesize=200M \
  -d post_max_size=200M \
  -d max_execution_time=600 \
  -t /app/web-php
