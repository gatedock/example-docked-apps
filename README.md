# Example Docked Apps

Home for example [GateDock](https://github.com/gatedock/gatedock) Docked Apps, kept separate from the core repository. Each app talks to GateDock only over HTTP and the Docking Protocol (`/.well-known/gatedock/metadata.json`). There is no Go module, shared library, or path dependency on the core tree.

GateDock is an open-source web app portal and API gateway. Project site: [https://gatedock.org](https://gatedock.org).

## Apps

| Folder | Instance id | UI Mode | What it shows |
|---|---|---|---|
| [`calc-react/`](calc-react/) | `calc-react` | `mounted` | React + Vite ESM bundle mounted by the Console; `POST /api/add`; **Calculators** nav |
| [`calc-php/`](calc-php/) | `calc-php` | `server-rendered` | PHP form in a same-origin iframe; hybrid `nav.json` / `roles.json`; hides chrome when embedded |
| [`calc-api/`](calc-api/) | `calc-api` | `api-only` | Headless add API, OpenAPI, and MCP `add`; no sidebar Pages |
| [`sandbox-python/`](sandbox-python/) | `sandbox` | `server-rendered` | Stdlib Request Inspector, Console windows demo, small JSON API, dynamic permission children |

Each folder has its own README with run and dock steps.

## Quickstart (Docker Compose)

Needs Docker Compose or `nerdctl compose`. The stack uses GateDock image `ghcr.io/gatedock/gatedock:edge` (the tag `main` publishes), builds the four apps, and registers them. If that image cannot be pulled, build [gatedock/gatedock](https://github.com/gatedock/gatedock) and tag it as `ghcr.io/gatedock/gatedock:edge`.

```bash
docker compose up --build
# or: nerdctl compose up --build
```

Open [http://localhost:8080](http://localhost:8080) and sign in with **`admin` / `admin`**.

The bootstrap sidecar logs in as the dev admin and registers each app through the App Inventory API. `nerdctl compose` ignores `depends_on: condition: service_healthy`, so bootstrap waits on `/healthz` itself.

After sign-in, the admin sidebar should include:

- **Calculators → React Calculator** and **PHP Calculator**
- **Sandbox → Request Inspector** and **Windows Demo**
- Core Pages (IAM Admin, App Inventory, Audit Log Viewer, API Docs)

**API Calculator** is `api-only` and does not add a sidebar Page. Call it through the Gateway after creating a PAT.

## Quickstart (host processes)

Run GateDock from [gatedock/gatedock](https://github.com/gatedock/gatedock), start the apps from this repo, then dock them:

```bash
# terminals in this repository
(cd calc-react && npm install && npm run build && go build -o calc-react ./server && ./calc-react --listen :8091 --discovery-key dev-secret --static dist)
(cd calc-php && GATEDOCK_DISCOVERY_KEY=dev-secret php -S 127.0.0.1:8092 router.php)
(cd calc-api && go build -o calc-api . && ./calc-api --listen :8093 --discovery-key dev-secret)
(cd sandbox-python && python3 server.py)

# in a gatedock/gatedock checkout
./scripts/dev.sh --app calc-react=http://localhost:8091,key=dev-secret \
  --app calc-php=http://localhost:8092,key=dev-secret \
  --app calc-api=http://localhost:8093,key=dev-secret \
  --app sandbox=http://localhost:9090
```

`--app` is repeatable. Add `,key=<discovery-key>` when the app checks `X-GateDock-Discovery-Key`. The sandbox does not require a discovery key.

## Contract

A Docked App publishes `GET /.well-known/gatedock/metadata.json`. GateDock fetches that document (and any hybrid path strings it names), mounts the app at `/apps/<instance-id>/`, and authorizes requests by path. These examples are the proof that HTTP plus that document is the whole contract.

## License

Apache License 2.0 — see [LICENSE](./LICENSE).
