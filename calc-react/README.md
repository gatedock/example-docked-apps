# React Calculator

Mounted UI Mode calculator. The Console loads `/ui/calc-react.js` as an ESM bundle (no iframe). The page posts two numbers to `/apps/calc-react/api/add` through the Gateway.

This app talks to GateDock only over HTTP and the Docking Protocol (`/.well-known/gatedock/metadata.json`). It has no Go module or path dependency on the core repository.

This is an intentionally open demo: discovery documents and API handlers do not verify `X-GateDock-Assertion`. Anyone who can reach the process can read them. For a PHP Docked App that verifies Gateway assertions, see [`../verify-php/`](../verify-php/).

## What it demonstrates

- `defaultUIMode`: `mounted` with top-level `defaultScriptModule`
- The Calculators Page sets `uiMode`: `mounted` and uses `path` as its only location field
- Inline `navigation`, path-string `permissions`, and an app-provided **Calculator User** role (`roleId`: `user`)
- `X-GateDock-Audit-Note` on a successful add
- Optional Vite HMR via `GATEDOCK_SCRIPT_MODULE`
- Dynamic metadata: the discovery handler checks that the built UI bundle exists and returns 503 if it does not. That fetch is GateDock's health check.

Discovery metadata has no `routes` key and no `health` field. The Gateway authorizes `/apps/calc-react/<path>` as `/Routes/calc-react/<path>`.

## Run it

From the repository root:

```bash
make app APP=calc-react
```

Or by hand:

```bash
cd calc-react
npm install
npm run build
go build -o calc-react ./server
./calc-react --listen :8091 --static dist
```

Direct checks:

| URL | What it is |
|---|---|
| http://localhost:8091/.well-known/gatedock/metadata.json | Docking Protocol document and health check (2xx = healthy) |
| POST http://localhost:8091/api/add | JSON `{ "a": 2, "b": 3 }` |

For Vite HMR, run `npm run dev` (port 5174) and start the Go server with `GATEDOCK_SCRIPT_MODULE=http://localhost:5174/src/gatedock-entry.tsx`.

## Dock it

| App ID | Base URL |
|---|---|
| `calc-react` | `http://localhost:8091` |

```bash
make dev ARGS='--app calc-react=http://localhost:8091'
```

The repo Compose stack (`make up`) starts this app and registers it automatically. Sign in at http://localhost:8080 with `admin` / `admin` and open **Calculators → React Calculator**.

When GateDock runs in a container and this app runs on the host, use `http://host.lima.internal:8091` with nerdctl / Rancher Desktop, or `http://host.docker.internal:8091` with Docker.
