# API Calculator

`api-only` UI Mode calculator. It has no sidebar Pages. Call it through the Gateway HTTP API, OpenAPI docs, or the unified MCP front door.

This app talks to GateDock only over HTTP and the Docking Protocol (`/.well-known/gatedock/metadata.json`). It has no Go module or path dependency on the core repository.

## What it demonstrates

- `defaultUIMode`: `api-only` (no navigation)
- Top-level `openapi` and `mcp_url`
- `GET` and `POST /api/add`
- MCP tool `add`, exposed by GateDock as `calc-api__add`
- `X-GateDock-Audit-Note` on a successful add

Discovery metadata has no `routes` key. The Gateway authorizes `/apps/calc-api/<path>` as `/Routes/calc-api/<path>`.

## Run it

```bash
cd calc-api
go test ./...
go build -o calc-api .
./calc-api --listen :8093 --discovery-key dev-secret
```

Direct checks:

| URL | What it is |
|---|---|
| http://localhost:8093/.well-known/gatedock/metadata.json | Docking Protocol document (send header `X-GateDock-Discovery-Key: dev-secret`) |
| http://localhost:8093/healthz | Health check |
| http://localhost:8093/openapi.json | OpenAPI 3 document |
| http://localhost:8093/api/add?a=12&b=30 | Add two numbers |

## Dock it

With a local GateDock from [gatedock/gatedock](https://github.com/gatedock/gatedock):

```bash
./scripts/dev.sh --app calc-api=http://localhost:8093,key=dev-secret
```

Or register it in **Admin → Docked Apps**:

| Instance id | Base URL | Discovery key |
|---|---|---|
| `calc-api` | `http://localhost:8093` | `dev-secret` |

The repo Compose stack starts this app and registers it automatically. Sign in at http://localhost:8080 with `admin` / `admin`. **API Calculator** does not appear in the sidebar. Create a PAT in **IAM Admin**, then:

```bash
curl -sS -H "Authorization: Bearer gd_…" \
  'http://localhost:8080/apps/calc-api/api/add?a=12&b=30'
```

When GateDock runs in Compose, the Gateway must use a URL it can reach (`http://calc-api:8093` on the Compose network).
