# PHP Calculator

Server-rendered UI Mode calculator. GateDock embeds the HTML form in a same-origin iframe. The page hides its own chrome when the Gateway sends `X-GateDock-Embedded: 1`.

This app talks to GateDock only over HTTP and the Docking Protocol. It has no dependency on the core repository.

This is an intentionally open demo: discovery documents and the form do not verify `X-GateDock-Assertion`. Anyone who can reach the process can read them. For a PHP Docked App that verifies Gateway assertions, see [`../verify-php/`](../verify-php/).

## What it demonstrates

- `defaultUIMode`: `server-rendered`
- Custom **Metadata URL**: metadata is served from the PHP script `/gatedock-metadata.php`, not from `/.well-known/gatedock/metadata.json`
- Inline `navigation`, path-string `permissions`, and `roles` (`roleId`) in that one document
- Shared **Calculators** category with the React calculator
- Identity headers (`X-GateDock-User`, roles, groups) on the rendered page
- `X-GateDock-Audit-Note` on a successful add
- Dynamic metadata: `/gatedock-metadata.php` is generated on each request. GateDock uses that fetch as the health check. This demo has no dependencies; a real app would run its checks here and return 503 when unhealthy.

When you register this app, leave Base URL as the calculator origin and set Metadata URL to that origin plus `/gatedock-metadata.php`.

Discovery metadata has no `routes` key and no `health` field. The Gateway authorizes `/apps/calc-php/<path>` as `/Routes/calc-php/<path>`.

## Run it

From the repository root:

```bash
make app APP=calc-php
```

Or:

```bash
cd calc-php
php -S 127.0.0.1:8092 router.php
```

Direct checks:

| URL | What it is |
|---|---|
| http://localhost:8092/gatedock-metadata.php | Docking Protocol document and health check (Metadata URL; 2xx = healthy) |
| http://localhost:8092/ | Calculator form |

## Dock it

| App ID | Base URL | Metadata URL |
|---|---|---|
| `calc-php` | `http://localhost:8092` | `http://localhost:8092/gatedock-metadata.php` |

`make dev --app` cannot set a Metadata URL. Register this app in **App Inventory** (Advanced → Metadata URL).

The repo Compose stack (`make up`) starts this app and registers it with that Metadata URL. Sign in at http://localhost:8080 with `admin` / `admin` and open **Calculators → PHP Calculator**.

When GateDock runs in a container and this app runs on the host, use `http://host.lima.internal:8092` and `http://host.lima.internal:8092/gatedock-metadata.php` with nerdctl / Rancher Desktop, or the `host.docker.internal` equivalents with Docker.
