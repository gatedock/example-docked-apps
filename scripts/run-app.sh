#!/usr/bin/env bash
# Run one example Docked App on the host. Used by `make app APP=<name>`.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
name="${1:-}"

usage() {
  echo "usage: $0 calc-static|calc-react|calc-php|calc-api|sandbox|verify-php" >&2
  exit 1
}

case "$name" in
  calc-static)
    cd "$root/calc-static"
    npm install
    npm run build
    exec npx --yes serve dist -l 3000
    ;;
  calc-react)
    cd "$root/calc-react"
    npm install
    npm run build
    go build -o calc-react ./server
    exec ./calc-react --listen :8091 --static dist
    ;;
  calc-php)
    cd "$root/calc-php"
    exec php -S 127.0.0.1:8092 router.php
    ;;
  calc-api)
    cd "$root/calc-api"
    go build -o calc-api .
    exec ./calc-api --listen :8093
    ;;
  sandbox|sandbox-python)
    cd "$root/sandbox-python"
    exec python3 server.py
    ;;
  verify-php)
    cd "$root/verify-php"
    composer install --no-interaction
    export GATEDOCK_ISSUERS="${GATEDOCK_ISSUERS:-http://localhost:8080}"
    export GATEDOCK_JWKS_URL="${GATEDOCK_JWKS_URL:-http://localhost:8080/.well-known/jwks.json}"
    export GATEDOCK_APP_ID="${GATEDOCK_APP_ID:-verify-php}"
    export GATEDOCK_AUDIENCES="${GATEDOCK_AUDIENCES:-http://localhost:8094}"
    exec php -S 127.0.0.1:8094 -t public public/index.php
    ;;
  *)
    usage
    ;;
esac
