#!/usr/bin/env bash
# Print host-process start commands for the example Docked Apps.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
cat <<EOF
# From ${root}
(cd calc-react && npm install && npm run build && go build -o calc-react ./server && ./calc-react --listen :8091 --static dist)
(cd calc-php && php -S 127.0.0.1:8092 router.php)
(cd calc-api && go build -o calc-api . && ./calc-api --listen :8093)
(cd sandbox-python && python3 server.py)
(cd verify-php && composer install && \\
  GATEDOCK_ISSUERS=http://localhost:8080 \\
  GATEDOCK_JWKS_URL=http://localhost:8080/.well-known/jwks.json \\
  GATEDOCK_APP_ID=verify-php \\
  GATEDOCK_AUDIENCES=http://localhost:8094 \\
  php -S 127.0.0.1:8094 -t public public/index.php)

# Then, in a gatedock/gatedock checkout:
# ./scripts/dev.sh --app calc-react=http://localhost:8091 \\
#   --app calc-php=http://localhost:8092 \\
#   --app calc-api=http://localhost:8093 \\
#   --app sandbox=http://localhost:9090 \\
#   --app verify-php=http://localhost:8094
EOF
