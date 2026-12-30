# PHP Calculator

Server-rendered UI Mode calculator. GateDock embeds the HTML form in a same-origin iframe. The page hides its own chrome when the Gateway sends `X-GateDock-Embedded: 1`.

This app talks to GateDock only over HTTP and the Docking Protocol (`/.well-known/gatedock/metadata.json`). It has no dependency on the core repository.

This is an intentionally open demo: discovery documents and the form do not verify `X-GateDock-Assertion`. Anyone who can reach the process can read them. For a PHP Docked App that verifies Gateway assertions, see [`../verify-php/`](../verify-php/).

## What it demonstrates

- `defaultUIMode`: `server-rendered`
- Hybrid path strings: `navigation` → `nav.json`, `roles` → `roles.json`, `permissions` → `/api/permissions.php`
- Shared **Calculators** category with the React calculator
- Identity headers (`X-GateDock-User`, roles, groups) on the rendered page
- `X-GateDock-Audit-Note` on a successful add

Discovery metadata has no `routes` key. The Gateway authorizes `/apps/calc-php/<path>` as `/Routes/calc-php/<path>`.

## Run it

```bash
cd calc-php
php -S 127.0.0.1:8092 router.php
```

Direct checks:

| URL | What it is |
|---|---|
| http://localhost:8092/.well-known/gatedock/metadata.json | Docking Protocol document |
| http://localhost:8092/healthz | Health check |
| http://localhost:8092/ | Calculator form |

## Dock it

With a local GateDock from [gatedock/gatedock](https://github.com/gatedock/gatedock):

```bash
./scripts/dev.sh --app calc-php=http://localhost:8092
```

Or register it in **Admin → Docked Apps**:

| Instance id | Base URL |
|---|---|
| `calc-php` | `http://localhost:8092` |

The repo Compose stack starts this app and registers it automatically. Sign in at http://localhost:8080 with `admin` / `admin` and open **Calculators → PHP Calculator**.

When GateDock runs in Compose, the Gateway must use a URL it can reach (`http://calc-php:8092` on the Compose network).
