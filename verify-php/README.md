# PHP Assertion Verifier

Server-rendered Docked App that verifies the Gateway `X-GateDock-Assertion` Ed25519 JWT on every request. Discovery documents require `gd_caller_type=gateway` and `gd_purpose=discovery`. Pages and the JSON API require a user assertion. GateDock uses the metadata fetch as the health check; the discovery handler returns 503 if a required check fails.

This is the example to copy when a Docked App must not trust unsigned identity headers. The calculator and sandbox apps in this repository are intentionally open demos and do not verify assertions.

## Layout

| Path | Role |
|---|---|
| `public/index.php` | Front controller. Every request enters here, including `/.well-known/gatedock/metadata.json`. |
| `src/App.php` | Routes to controllers and maps verification failures to `401 {"error":"unauthorized"}`. |
| `src/Controller/` | Discovery metadata (`permissions` as path strings, `roles[].roleId`), home page, and `/api/whoami`. |
| `src/GateDock/AssertionVerifier.php` | Self-contained verifier. Copy this class into a legacy PHP app. |
| `tests/AssertionVerifierTest.php` | PHPUnit coverage for the claim contract. |

## Verification

`AssertionVerifier` uses [firebase/php-jwt](https://github.com/firebase/php-jwt):

1. Pin `alg` to `EdDSA` (libsodium). HS256 / `none` / other algorithms are rejected.
2. Load the Gateway JWKS from `GATEDOCK_JWKS_URL` (`/.well-known/jwks.json`), cache it in a file (and APCu when available), and refetch once on an unknown `kid`. Or pin `GATEDOCK_PUBLIC_KEY`.
3. Check `iss` is in `GATEDOCK_ISSUERS` (comma-separated).
4. Check `aud` (string or array) contains `GATEDOCK_APP_ID` or any of `GATEDOCK_AUDIENCES` (comma-separated base URLs). URL audiences are normalized: lowercase scheme and host, drop the default port and a trailing slash.
5. Check `exp` with a few seconds of leeway.
6. Discovery endpoints require `gd_caller_type == gateway` and `gd_purpose == discovery`. Other routes require a user assertion.

Claim names follow JWT/OIDC where a standard claim fits. GateDock-specific claims use the `gd_` prefix:

| Claim | Meaning |
|---|---|
| `sub` | Principal ID. Omitted for anonymous callers and discovery. |
| `preferred_username` | Username. Anonymous: `anonymous`. |
| `email` | Email. Omitted when empty, including anonymous callers. |
| `name` | Display name. |
| `gd_caller_type` | How this hop authenticated: `user`, `pat`, `obo`, `service`, `anonymous`, or `gateway`. |
| `gd_principal_type` | IAM principal kind of `sub`. Omitted on discovery. |
| `gd_authenticated` | `true` for a signed-in caller, `false` for anonymous and discovery. |
| `gd_purpose` | `discovery` on Gateway discovery assertions. Omitted otherwise. |
| `jti` | Assertion id and Gateway request id. There is no `request_id` claim. |
| `iss`, `aud`, `exp`, `iat` | Standard registered claims. |

`/api/whoami` returns `sub` and `email` as JSON `null` when those claims are omitted.

`GATEDOCK_SKIP_AUDIENCE=1` skips the `aud` check and logs a loud startup warning. Use that only on a private network reachable solely by the Gateway. Without `aud`, a compromised app on the same Gateway can replay a user's assertion to another app within its TTL.

Missing or invalid assertions get HTTP 401 and `{"error":"unauthorized"}`. The response does not include the verification error.

| Variable | Meaning |
|---|---|
| `GATEDOCK_ISSUERS` | Trusted Gateway issuer URLs (`iss` claim). Compose uses `http://localhost:8080`. |
| `GATEDOCK_JWKS_URL` | Where this process fetches JWKS. Compose uses `http://gatedock:8080/.well-known/jwks.json`. |
| `GATEDOCK_PUBLIC_KEY` | Optional pinned key instead of JWKS. |
| `GATEDOCK_APP_ID` | Instance id, `verify-php` in the examples. |
| `GATEDOCK_AUDIENCES` | This app's registered base URLs. |
| `GATEDOCK_SKIP_AUDIENCE` | `1` to skip `aud`. |

## Run it

From the repository root:

```bash
make app APP=verify-php
```

Or:

```bash
cd verify-php
composer install
composer test   # or: vendor/bin/phpunit
GATEDOCK_ISSUERS=http://localhost:8080 \
GATEDOCK_JWKS_URL=http://localhost:8080/.well-known/jwks.json \
GATEDOCK_APP_ID=verify-php \
GATEDOCK_AUDIENCES=http://localhost:8094 \
php -S 127.0.0.1:8094 -t public public/index.php
```

Direct checks:

| URL | What it is |
|---|---|
| http://localhost:8094/.well-known/gatedock/metadata.json | Docking Protocol document and health check (Gateway discovery assertion; 2xx = healthy) |
| http://localhost:8094/ | Verified identity page (user assertion) |
| http://localhost:8094/api/whoami | Verified claims as JSON |

A request with no assertion returns 401. Open the page through GateDock at `/apps/verify-php/`.

### nginx

Document root is `public/`. Send every request to the front controller:

```nginx
server {
    listen 8094;
    root /var/www/verify-php/public;
    index index.php;

    location / {
        try_files $uri /index.php$is_args$args;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

Because `index.php` is the only PHP script under `public/`, `try_files` is enough: `/.well-known/gatedock/metadata.json` is not a real file and is rewritten to `index.php`.

### Apache

```apache
DocumentRoot /var/www/verify-php/public
<Directory /var/www/verify-php/public>
    AllowOverride All
    Require all granted
    FallbackResource /index.php
</Directory>
```

Or with rewrite:

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ /index.php [L]
```

## Dock it

The Gateway signs discovery fetches with `X-GateDock-Assertion` (`gd_caller_type=gateway`, `gd_purpose=discovery`, `aud` = app id and registered base URL). User assertions use the same audience array. Anonymous assertions omit `sub` and empty `email`.

With a local GateDock from [gatedock/gatedock](https://github.com/gatedock/gatedock):

```bash
make dev ARGS='--app verify-php=http://localhost:8094'
```

Or register it in **Admin → Docked Apps**:

| App ID | Base URL |
|---|---|
| `verify-php` | `http://localhost:8094` |

The repo Compose stack (`make up`) starts this app and registers it automatically. Sign in at http://localhost:8080 with `admin` / `admin` and open **Identity → Verified Identity**.

When GateDock runs in Compose, the Gateway must use a URL it can reach (`http://verify-php:8094` on the Compose network). Set `GATEDOCK_ISSUERS` to the Gateway public URL (`iss`) and `GATEDOCK_JWKS_URL` to a JWKS address this container can reach.

When GateDock runs in a container and this app runs on the host, use `http://host.lima.internal:8094` with nerdctl / Rancher Desktop, or `http://host.docker.internal:8094` with Docker.
