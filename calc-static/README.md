# Static Calculator

Fully static mounted UI Mode calculator. The math runs in the browser. There is no server, no `/api`, and no Go module. The build output is plain files: the ESM bundle, a standalone `index.html`, and a static `.well-known/gatedock/metadata.json`.

This app talks to GateDock only over HTTP and the Docking Protocol. GateDock fetches metadata from `<base URL>/.well-known/gatedock/metadata.json`. A static file is enough for that fetch; there is no process behind it to health-check.

The same `dist/` works at a site root (`npx serve dist`), under a path prefix such as `https://gatedock.org/demo/calc/`, and in CI. Vite is built with `base: './'`. Metadata advertises `defaultScriptModule` as `./ui/calc-static.js`. The Console resolves that relative module under `/apps/<app-id>/`, and the Gateway joins a path-prefixed Base URL with the request rest, so the bundle loads from `<base>/ui/calc-static.js`.

Advertised permissions are concrete leaves. GateDock rejects wildcards in metadata. After docking, IAM Admin can grant `/Routes/<app-id>/*` for the whole instance.

## What it demonstrates

- `defaultUIMode`: `mounted` with a relative top-level `defaultScriptModule`
- Static Docking Protocol metadata, including `{app-id}` placeholders so a visitor can pick any App ID
- Calculators nav entry labeled **Calculator**, icon `calculator`
- App-provided **Calculator User** role (`roleId`: `user`)
- Client-side keypad, keyboard input, and optional greeting from the Console mount context

Discovery metadata has no `routes` key and no `health` field. The Gateway authorizes `/apps/<app-id>/<path>` as `/Routes/<app-id>/<path>`.

## Run it

From the repository root:

```bash
make app APP=calc-static
```

Or by hand:

```bash
cd calc-static
npm install
npm run build
npx --yes serve dist
```

`npx serve dist` listens on port 3000 by default. Direct checks:

| URL | What it is |
|---|---|
| http://localhost:3000/.well-known/gatedock/metadata.json | Docking Protocol document |
| http://localhost:3000/ui/calc-static.js | Mounted ESM bundle |
| http://localhost:3000/ | Standalone calculator page |

For Vite HMR while developing the UI, run `npm run dev`. Docking still needs the production bundle (or an absolute `defaultScriptModule` pointed at the Vite origin).

## Dock it

| App ID | Base URL |
|---|---|
| `calc` | `http://localhost:3000` |

Leave Metadata URL empty. Suggested App ID: `calc`.

```bash
make dev ARGS='--app calc=http://localhost:3000'
```

The repo Compose stack (`make up`) starts this app on the Compose network as `calc-static` and registers it as `calc`. The same files are also served at `/demo/calc/` so CI can dock a path-prefixed Base URL. Sign in at http://localhost:8080 with `admin` / `admin` and open **Calculators → Calculator**.

When GateDock runs in a container and this app runs on the host, use `http://host.lima.internal:3000` with nerdctl / Rancher Desktop, or `http://host.docker.internal:3000` with Docker.

A path-prefixed Base URL works the same way: serve `dist/` at `/demo/calc/` and dock `https://example.com/demo/calc`. Metadata is then `https://example.com/demo/calc/.well-known/gatedock/metadata.json`.
