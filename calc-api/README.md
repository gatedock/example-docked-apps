# API Calculator

`api-only` UI Mode calculator. It has no sidebar Pages. Call it through the Gateway HTTP API, OpenAPI docs, or the unified MCP front door.

This app talks to GateDock only over HTTP and the Docking Protocol (`/.well-known/gatedock/metadata.json`). It has no Go module or path dependency on the core repository.

This is an intentionally open demo: discovery documents and API handlers do not verify `X-GateDock-Assertion`. Anyone who can reach the process can read them. For a PHP Docked App that verifies Gateway assertions, see [`../verify-php/`](../verify-php/).

## What it demonstrates

- `defaultUIMode`: `api-only` (no navigation)
- Inline `openapi` object and `mcp_url`
- Inline path-string `permissions` and an app-provided **Calculator API User** role (`roleId`: `user`)
- `GET` and `POST /api/add`
- MCP tool `add`, exposed by GateDock as `calc-api__add`
- `X-GateDock-Audit-Note` on a successful add
- Dynamic metadata with ETag: GateDock's health check is this fetch. `If-None-Match` that matches returns 304, which still counts as healthy. This demo has no dependencies; a real app would run its checks while generating metadata and return 503 when unhealthy.

Discovery metadata has no `routes` key and no `health` field. The Gateway authorizes `/apps/calc-api/<path>` as `/Routes/calc-api/<path>`.

## Run it

From the repository root:

```bash
make app APP=calc-api
```

Or:

```bash
cd calc-api
go test ./...
go build -o calc-api .
./calc-api --listen :8093
```

Direct checks:

| URL | What it is |
|---|---|
| http://localhost:8093/.well-known/gatedock/metadata.json | Docking Protocol document and health check (OpenAPI is inline; ETag/304 supported) |
| http://localhost:8093/api/add?a=12&b=30 | Add two numbers |

## Dock it

| App ID | Base URL |
|---|---|
| `calc-api` | `http://localhost:8093` |

```bash
make dev ARGS='--app calc-api=http://localhost:8093'
```

The repo Compose stack (`make up`) starts this app and registers it automatically. Sign in at http://localhost:8080 with `admin` / `admin`. **API Calculator** does not appear in the sidebar. Create a PAT in **IAM Admin**, then:

```bash
curl -sS -H "Authorization: Bearer gd_…" \
  'http://localhost:8080/apps/calc-api/api/add?a=12&b=30'
```

When GateDock runs in a container and this app runs on the host, use `http://host.lima.internal:8093` with nerdctl / Rancher Desktop, or `http://host.docker.internal:8093` with Docker.
