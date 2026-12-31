# Example Docked Apps

Home for example [GateDock](https://github.com/gatedock/gatedock) Docked Apps, kept separate from the core repository. Each app talks to GateDock only over HTTP and the Docking Protocol. There is no Go module, shared library, or path dependency on the core tree.

GateDock is an open-source web app portal and API gateway. Project site: [https://gatedock.org](https://gatedock.org).

These examples implement Docking Protocol **v0.6**: one self-contained metadata document. `navigation`, `permissions`, `roles`, and `openapi` are inline JSON. GateDock fetches that document from `<base URL>/.well-known/gatedock/metadata.json` by default, or from an admin-set same-origin **Metadata URL**.

They need a GateDock build that understands v0.6 ([gatedock/gatedock#112](https://github.com/gatedock/gatedock/pull/112)). Until that change is on `main`, build GateDock from branch `cursor/simplify-docking-protocol-664f` (see below).

## Apps

| Folder | App ID | Port | UI Mode | What it shows |
|---|---|---|---|---|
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

Needs Docker Compose or `nerdctl compose` (Rancher Desktop on macOS). One command starts GateDock, builds the five apps, and registers them:

```bash
make up
```

`make up` picks `docker compose` when it works, otherwise `nerdctl compose`. Override with `COMPOSE_CMD='nerdctl compose'`. Stop with `make down`.

Until GateDock v0.6 is on the published `:edge` image, build GateDock from the protocol branch and point Compose at that image:

```bash
git clone --branch cursor/simplify-docking-protocol-664f https://github.com/gatedock/gatedock.git /tmp/gatedock
GATEDOCK_SRC=/tmp/gatedock make up
```

Open [http://localhost:8080](http://localhost:8080) and sign in with **`admin` / `admin`**.

The bootstrap sidecar logs in as the dev admin and registers each app through the App Inventory API. `nerdctl compose` ignores `depends_on: condition: service_healthy`, so bootstrap waits on `/healthz` itself.

After sign-in, the admin sidebar should include:

- **Calculators → React Calculator** and **PHP Calculator**
- **Sandbox → Request Inspector** and **Windows Demo**
- **Identity → Verified Identity**
- Core Pages (IAM Admin, App Inventory, Audit Log Viewer, API Docs)

**API Calculator** is `api-only` and does not add a sidebar Page. Call it through the Gateway after creating a PAT.

To run a single example on the host:

```bash
make app APP=calc-react    # or calc-php, calc-api, sandbox, verify-php
```

## Register in GateDock

Compose already registers the apps. For a host GateDock (`make dev` in a gatedock checkout), start the examples, then dock them.

### App Inventory

| App ID | Base URL (GateDock on the host) | Metadata URL |
|---|---|---|
| `calc-react` | `http://localhost:8091` | *(leave empty)* |
| `calc-php` | `http://localhost:8092` | `http://localhost:8092/gatedock-metadata.php` |
| `calc-api` | `http://localhost:8093` | *(leave empty)* |
| `sandbox` | `http://localhost:9090` | *(leave empty)* |
| `verify-php` | `http://localhost:8094` | *(leave empty)* |

`make dev --app <id>=<base-url>` sets App ID and Base URL only. After GateDock is up, open **App Inventory**, edit **calc-php**, and set the Metadata URL above. The other four apps work with `--app` alone:

```bash
make dev ARGS='--app calc-react=http://localhost:8091 --app calc-api=http://localhost:8093 --app sandbox=http://localhost:9090 --app verify-php=http://localhost:8094'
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

A Docked App publishes one JSON metadata document. GateDock fetches that URL, mounts the app at `/apps/<app-id>/`, and authorizes requests by path. These examples are the proof that HTTP plus that document is the whole contract.

## License

Apache License 2.0 — see [LICENSE](./LICENSE).
