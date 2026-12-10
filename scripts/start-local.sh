#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

if lsof -nP -iTCP:8000 -sTCP:LISTEN -t >/dev/null 2>&1; then
  echo 'Port 8000 already has a server. Open http://127.0.0.1:8000 or stop the existing server first.'
  exit 1
fi

php artisan queue:work database --tries=1 --timeout=540 > storage/logs/queue-worker.log 2>&1 &
worker_pid=$!
trap 'kill "$worker_pid" 2>/dev/null || true' EXIT INT TERM

echo 'SiteMint is starting at http://127.0.0.1:8000'
echo 'Keep this Terminal open. Press Ctrl+C to stop the server and worker.'
(cd public && php -d upload_max_filesize=10M -d post_max_size=110M -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php)
