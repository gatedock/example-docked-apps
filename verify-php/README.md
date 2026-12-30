# PHP Assertion Verifier

Server-rendered example that verifies `X-GateDock-Assertion` on every request. `index.php` is the single front controller; `Controller` handles each route.

This app talks to GateDock only over HTTP and the Docking Protocol. It has no dependency on the core repository.

## What it demonstrates

- Front-controller routing in one script
- JWKS fetch and cache, with refetch on an unknown `kid`
- `alg` pinned to `EdDSA`
- Trusted issuer list (`GATEDOCK_ISSUERS`)
- Audience check against `GATEDOCK_APP_ID` or `GATEDOCK_AUDIENCES`
- Discovery endpoints require `caller_type=gateway`
- Optional `GATEDOCK_SKIP_AUDIENCE=1` logs a startup warning and is safe only on a private network reachable only by the Gateway

## Run it

```bash
cd verify-php
GATEDOCK_ISSUERS=http://localhost:8080 \
GATEDOCK_JWKS_URL=http://localhost:8080/.well-known/jwks.json \
GATEDOCK_APP_ID=verify-php \
GATEDOCK_AUDIENCES=http://localhost:8094 \
php -S 127.0.0.1:8094 index.php
```

Direct visits without a Gateway assertion return 401. Dock the app and open it from the Console.

## Dock it

```bash
./scripts/dev.sh --app verify-php=http://localhost:8094
```

| Instance id | Base URL |
|---|---|
| `verify-php` | `http://localhost:8094` |

When GateDock runs in Compose, set `GATEDOCK_JWKS_URL` to a URL the app can reach (`http://gatedock:8080/.well-known/jwks.json`) and keep `GATEDOCK_ISSUERS` equal to the Gateway issuer (`GATEDOCK_PUBLIC_URL`).
