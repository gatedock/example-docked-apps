# Example Docked Apps

Home for example [GateDock](https://github.com/gatedock/gatedock) Docked Apps, kept separate from the core repository. Each app talks to GateDock only over HTTP and the Docking Protocol. There is no Go module, shared library, or path dependency on the core tree.

GateDock is an open-source web app portal and API gateway. Project site: [https://gatedock.org](https://gatedock.org).

These examples implement the Docking Protocol: one self-contained metadata document. `navigation`, `permissions`, `roles`, and `openapi` are inline JSON. `permissions` is a flat array of path strings such as `"/Routes/{app-id}/Networks"`. App-provided roles use `roleId`. There is no `discoveryVersion` field. GateDock expands `{app-id}` across the entire metadata document. GateDock fetches that document from `<base URL>/.well-known/gatedock/metadata.json` by default, or from an admin-set same-origin **Metadata URL**.

The metadata fetch **is** the health check. A 2xx or 304 response means the app is healthy; a failed fetch or non-success status means it is down. There is no separate `health` field or probe. Serve metadata from a dynamic handler, run the app's own lightweight checks while generating the response, and return a non-2xx (for example 503) when unhealthy. A static `metadata.json` served by a separate web server stays healthy even if the app behind it is dead. `calc-static` is the fully static case: the files *are* the app. `calc-api` is the ETag reference: it answers `If-None-Match` with 304.

## Apps

| Folder | App ID | Port | UI Mode | What it shows |
|---|---|---|---|---|
| [`calc-static/`](calc-static/) | `calc` | 8095 | `mounted` | Fully static React calculator; relative `defaultScriptModule`; no server or `/api` |
| [`calc-react/`](calc-react/) | `calc-react` | 8091 | `mounted` | React + Vite ESM bundle; top-level `defaultScriptModule`; **Calculators** nav |
| [`calc-php/`](calc-php/) | `calc-php` | 8092 | `server-rendered` | PHP form in a same-origin iframe; metadata from `/gatedock-metadata.php` (custom Metadata URL) |
| [`calc-api/`](calc-api/) | `calc-api` | 8093 | `api-only` | Headless add API, inline OpenAPI, and MCP `add`; no sidebar Pages |
| [`sandbox-python/`](sandbox-python/) | `sandbox` | 9090 | `server-rendered` | Stdlib Request Inspector, Console windows demo, small JSON API |
| [`verify-php/`](verify-php/) | `verify-php` | 8094 | `server-rendered` | Front-controller PHP app that verifies `X-GateDock-Assertion` (Ed25519 JWT) |

Each folder has its own README.

The calculator and sandbox apps are intentionally open demos: they do not verify Gateway assertions. `verify-php` checks the signed `X-GateDock-Assertion` on discovery and user requests.

**calc-php** is the Metadata URL demo. It serves metadata from the PHP script `/gatedock-metadata.php` and does not publish `/.well-known/gatedock/metadata.json`. When you register it, set:

- Base URL: `http://localhost:8092` (host) or `http://calc-php:8092` (Compose network)
- Metadata URL: the same origin plus `/gatedock-metadata.php`, for example `http://localhost:8092/gatedock-metadata.php`

## Run everything

Needs Docker Compose or `nerdctl compose` (Rancher Desktop on macOS). One command starts GateDock, builds the example apps, and registers them:

```bash
make up
```

`make up` picks `docker compose` when it works, otherwise `nerdctl compose`. Override with `COMPOSE_CMD='nerdctl compose'`. Stop with `make down`.

Compose uses GateDock image `ghcr.io/gatedock/gatedock:edge` (the tag `main` publishes). To run against a local GateDock checkout instead:

```bash
GATEDOCK_SRC=/path/to/gatedock make up
```

Open [http://localhost:8080](http://localhost:8080) and sign in with **`admin` / `admin`**.

The bootstrap sidecar logs in as the dev admin and registers each app through the App Inventory API. `nerdctl compose` ignores `depends_on: condition: service_healthy`, so bootstrap waits on GateDock `/healthz` and on each app's metadata URL itself.

After sign-in, the admin sidebar should include:

- **Calculators → Calculator**, **React Calculator**, and **PHP Calculator**
- **Sandbox → Request Inspector** and **Windows Demo**
- **Identity → Verified Identity**
- Core Pages (IAM Admin, App Inventory, Audit Log Viewer, API Docs)

**API Calculator** is `api-only` and does not add a sidebar Page. Call it through the Gateway after creating a PAT.

To run a single example on the host:

```bash
make app APP=calc-static    # or calc-react, calc-php, calc-api, sandbox, verify-php
```

## Register in GateDock

Compose already registers the apps. For a host GateDock (`make dev` in a gatedock checkout), start the examples, then dock them.

### App Inventory

| App ID | Base URL (GateDock on the host) | Metadata URL |
|---|---|---|
| `calc` | `http://localhost:3000` | *(leave empty)* |
| `calc-react` | `http://localhost:8091` | *(leave empty)* |
| `calc-php` | `http://localhost:8092` | `http://localhost:8092/gatedock-metadata.php` |
| `calc-api` | `http://localhost:8093` | *(leave empty)* |
| `sandbox` | `http://localhost:9090` | *(leave empty)* |
| `verify-php` | `http://localhost:8094` | *(leave empty)* |

`make dev --app <id>=<base-url>` sets App ID and Base URL only. After GateDock is up, open **App Inventory**, edit **calc-php**, and set the Metadata URL above. The other apps work with `--app` alone:

```bash
make dev ARGS='--app calc=http://localhost:3000 --app calc-react=http://localhost:8091 --app calc-api=http://localhost:8093 --app sandbox=http://localhost:9090 --app verify-php=http://localhost:8094'
```

Then add `calc-php` in App Inventory with Base URL `http://localhost:8092` and Metadata URL `http://localhost:8092/gatedock-metadata.php`.

### URLs from inside containers vs the host

The Gateway fetches Base URL and Metadata URL from wherever GateDock runs.

| GateDock runs | Example apps run | Base URL host to use |
|---|---|---|
| Host (`make dev`) | Host (`make app`) | `localhost` |
| Compose (this repo) | Compose | Compose service names (`calc-react`, `calc-php`, …) |
| Container (Rancher Desktop / nerdctl) | Host | `host.lima.internal` |
| Container (Docker Desktop / Linux Docker) | Host | `host.docker.internal` |

Examples:

- nerdctl GateDock, host calc-react: Base URL `http://host.lima.internal:8091`
- nerdctl GateDock, host calc-php: Base URL `http://host.lima.internal:8092`, Metadata URL `http://host.lima.internal:8092/gatedock-metadata.php`
- Docker GateDock, host sandbox: Base URL `http://host.docker.internal:9090`

This repo's Compose stack keeps the apps on the Compose network, so bootstrap uses `http://calc-php:8092` and `http://calc-php:8092/gatedock-metadata.php`.

## Contract

A Docked App publishes one JSON metadata document. GateDock fetches that URL, expands `{app-id}` across the whole document, mounts the app at `/apps/<app-id>/`, and authorizes requests by path. The same fetch is the health check: keep the metadata endpoint dynamic so a 2xx or 304 means the process can still serve traffic. These examples are the proof that HTTP plus that document is the whole contract.

## License

Apache License 2.0 — see [LICENSE](./LICENSE).
