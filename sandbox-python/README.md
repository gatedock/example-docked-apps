# GateDock Sandbox

A tiny Docked App for exploring GateDock's Docking Protocol (`metadata.json`) and what a
Docked App sees at runtime: the identity headers, the `X-GateDock-Assertion` JWT, the
`/_gatedock/gatedock.js` window helper, and script calls through the Gateway.

It is one Python 3 file using only the standard library. Nothing to install, no build step.

## Files

| File | Purpose |
|---|---|
| `server.py` | The HTTP server. Commented throughout. |
| `.well-known/gatedock/metadata.json` | The self-contained Docking Protocol document. Edit it, then refresh discovery in GateDock. The server re-reads it on every request, runs lightweight checks, and returns 503 if those checks fail. That fetch is GateDock's health check. OpenAPI is inline in this file. |
| `README.md` | This file. |

## Run it

From the repository root:

```bash
make app APP=sandbox
```

Or:

```bash
cd sandbox-python
python3 server.py              # http://localhost:9090
python3 server.py --port 9091  # another port
```

The server binds `0.0.0.0`, so a GateDock container can reach it. Each request prints one line:

```
2026-12-29 00:43:01 GET /windows assertion=present
```

`assertion=present` means the request came through the GateDock Gateway. Direct visits to port 9090 show `absent`.

Try it directly first:

| URL | What it is |
|---|---|
| http://localhost:9090/.well-known/gatedock/metadata.json | The metadata GateDock reads; 2xx means healthy |
| http://localhost:9090/ | Request Inspector (says it was not reached through the Gateway) |
| http://localhost:9090/windows | Windows demo |
| http://localhost:9090/api/whoami | Identity as JSON |

## What the server serves

The Gateway mounts a Docked App at `/apps/<instance-id>/` and strips that prefix before forwarding.
So a browser request for `/apps/sandbox/windows` arrives here as `/windows`. For convenience, the
server also accepts the prefixed form when you browse it directly (`http://localhost:9090/apps/sandbox/windows`).

| Path on this server | Through the Gateway | Purpose |
|---|---|---|
| `/.well-known/gatedock/metadata.json` | not proxied; GateDock fetches it directly | Docking Protocol document and health check |
| `/` | `/apps/sandbox/` | Request Inspector |
| `/windows` | `/apps/sandbox/windows` | Windows demo |
| `/windows/detail` | `/apps/sandbox/windows/detail` | Page opened inside a Console window |
| `GET /api/whoami` | `/apps/sandbox/api/whoami` | Identity headers and decoded assertion as JSON |
| `GET /api/accounts` | `/apps/sandbox/api/accounts` | Sample accounts |
| `POST /api/echo` | `/apps/sandbox/api/echo` | Echoes a JSON body and sets `X-GateDock-Audit-Note` |

### Request Inspector (`/`)

Lists every incoming request header. When `X-GateDock-Assertion` is present, it splits the JWT and
base64-decodes the header and claims, and shows `iat` / `exp` as UTC times. **The signature is not
checked.** The page labels the decoded values as unverified. A real Docked App that relies on the
assertion must verify the Ed25519 signature against the Gateway's keys at `/.well-known/jwks.json`.
When the header is missing, the page says it was not reached through the Gateway.

The Gateway sends both plain identity headers and the assertion:

| Header | Meaning |
|---|---|
| `X-GateDock-User` | Username |
| `X-GateDock-User-ID` | Stable user id |
| `X-GateDock-Email` | Email |
| `X-GateDock-Name` | Display name |
| `X-GateDock-Caller-Type` | `user`, `pat`, `obo`, or `service` |
| `X-GateDock-Request-ID` and `X-Request-Id` | Correlation id, also in the audit record |
| `X-GateDock-Assertion` | 60-second Ed25519 JWT with the same identity; `aud` is the instance id |
| `X-GateDock-Embedded` | `1` when rendered inside the Web Console |

The assertion JWT uses JWT/OIDC claim names where one fits, and `gd_`-prefixed names for GateDock-specific claims:

| Claim | Meaning |
|---|---|
| `sub` | Principal ID. Omitted for anonymous callers. |
| `preferred_username` | Username. Anonymous: `anonymous`. |
| `email` | Email. Omitted when empty. |
| `name` | Display name. |
| `gd_caller_type` | How this hop authenticated (`user`, `pat`, `obo`, `service`, `anonymous`). |
| `gd_principal_type` | IAM principal kind of `sub`. |
| `gd_authenticated` | `true` when signed in, `false` for anonymous. |
| `jti` | Assertion id and Gateway request id. There is no `request_id` claim. |
| `iss`, `aud`, `exp`, `iat` | Standard registered claims. |

The Gateway strips any `X-GateDock-*` headers, cookies, and `Authorization` sent by the caller before
adding its own, so a caller cannot spoof them. Header names are case-insensitive; Python displays
them in canonical form, for example `X-Gatedock-User`.

### Windows demo (`/windows`)

Both window pages add the opt-in helper. The Gateway does not inject it:

```html
<script src="/_gatedock/gatedock.js"></script>
```

The demo calls, as described in GateDock's `docs/windows.md`:

- `gatedock.openWindow(path, { size, modal })` with `size` of `small`, `medium`, `large`, or `full`,
  as a floating window or, with `modal: true`, as an overlay. The returned promise resolves with
  `{ changed }` when the window closes.
- On the detail Page, which runs inside the window: `gatedock.setTitle(title)`,
  `gatedock.setDirty()` / `gatedock.setDirty(false)`, and
  `gatedock.closeWindow({ changed: true })` or `{ changed: false }`. Typing in the Note field calls `setDirty()`.

Outside the Web Console, `openWindow` falls back to `window.open`.

Links on the pages are relative, and a small script sets `<base>` to `/apps/<instance-id>/` when the
page is docked, so links keep working whatever instance id you register.

## `metadata.json` field by field

From the Docking Protocol (GateDock `docs/specs/02-app-discovery.md`). Only `name` is required.
Unknown fields are ignored. JSON has no comments, so the notes live here.

| Field | In this sandbox | Meaning |
|---|---|---|
| `id` | `"sandbox"` | Suggested identifier only. GateDock assigns the App ID at registration. |
| `name` | `"GateDock Sandbox"` | Display name in the Web Console. Required. |
| `version` | `"0.1.0"` | App version, shown in App Inventory. |
| `defaultUIMode` | `"server-rendered"` | `mounted`, `server-rendered`, or `api-only`. Defaults to `server-rendered`. A Page may override it with its own `uiMode`. |
| `packages` | `{ "python": "3" }` | Runtime and library inventory for App Inventory. An object map or an array of `{name, version}`. |
| `navigation` | two Pages | Sidebar Pages. Inline JSON. Omitted means no sidebar entries. |
| `permissions` | path strings, including each sample account | Flat array of assignable permission paths. Concrete leaves only, never wildcards. Omitted means GateDock synthesizes `/Routes/{app-id}/*`. |
| `roles` | two roles | App-provided roles with `roleId`, synced as immutable roles named `<app-id>:<roleId>`. |
| `openapi` | inline OpenAPI 3 object | Used by API Docs. |

The metadata fetch is the health check: a 2xx or 304 means healthy. There is no `health` field. Keep this endpoint dynamic so GateDock can tell when the app is down.

`navigation`, `permissions`, `roles`, and `openapi` must be inline JSON. Path strings that name further documents are rejected.

### Navigation Pages

| Field | Meaning |
|---|---|
| `category` | Sidebar heading. Pages from different Docked Apps with the same category are merged. Required. |
| `label` | Sidebar text. Required. |
| `path` | Page path relative to the Docked App. The sidebar links to `/apps/<id>` plus this path. Required for Pages. |
| `requiredPermission` | Optional **extra** permission needed to see the Page, on top of the automatic `/Routes/<id>/<page path>` grant. May be any permission path, such as `/Sandbox/Windows`. It only affects the sidebar; the Gateway path check guards the URL itself. |
| `order` | Sort order within the category, lower first. |
| `icon` | Lucide icon name, for example `search` or `app-window`. |

### Permissions

- `permissions` is a flat array of path strings, for example `"/Routes/{app-id}/inspect"`. IAM Admin shows the path only.
- GateDock expands `{app-id}` across the entire metadata document, so `/Routes/{app-id}/inspect` becomes `/Routes/sandbox/inspect`.
- `/Routes/...` leaves mirror real URL paths (lowercase, same as the URL), because the Gateway authorizes by path.
- `/Sandbox/Accounts/800101`, `800102`, and `800103` are org-wide domain leaves listed inline.
  The IAM Admin UI then offers wildcards such as `/Sandbox/Accounts/*`.
- Role `permissions` must be concrete leaves, no wildcards.

### Authorization by path (no `routes`)

Metadata has no `routes`. The Gateway authorizes every request by its path: `/apps/sandbox/<rest>` needs a grant matching
`/Routes/sandbox/<rest>`, then it forwards `/<rest>` here. Wildcard grants cover subtrees.

| URL | Grant that allows it |
|---|---|
| `/apps/sandbox/inspect` | `/Routes/sandbox/inspect` |
| `/apps/sandbox/windows` | `/Routes/sandbox/windows` |
| `/apps/sandbox/windows/detail` | `/Routes/sandbox/windows/detail` or `/Routes/sandbox/windows/*` |
| `/apps/sandbox/api/whoami` (and the other API calls) | `/Routes/sandbox/api/whoami`, or `/Routes/sandbox/api/*` |
| anything | `/Routes/sandbox/*` |

A sidebar Page shows only if you hold its path grant. **Windows Demo** also sets
`requiredPermission: /Sandbox/Windows`, so it needs both.

Things to try: change a label and refresh; drop `requiredPermission` from Windows Demo;
break the JSON or set an unknown `defaultUIMode` and watch the refresh fail while GateDock keeps the last good metadata.

## Dock it in a local GateDock

Start the sandbox first (`make app APP=sandbox` from the repository root).

The Compose stack in this repository (`make up`) starts the sandbox and registers it as `sandbox` automatically. The steps below are for docking a host process into a separate GateDock.

### Which base URL to use

The base URL is fetched by the GateDock Gateway, so it must be reachable from wherever the Gateway runs.

| How GateDock runs | Sandbox base URL |
|---|---|
| GateDock `make dev` / `./scripts/dev.sh --app sandbox=http://localhost:9090`: Gateway on the host | `http://localhost:9090` |
| This repo's `make up`: Gateway in a container | `http://sandbox-python:9090` (already registered) |
| GateDock in a container, sandbox on the host, Rancher Desktop / nerdctl | `http://host.lima.internal:9090` |
| GateDock in a container, sandbox on the host, Docker | `http://host.docker.internal:9090` |

`host.lima.internal` is the name Rancher Desktop's Linux VM uses for the Mac. If it does not resolve,
try `http://host.docker.internal:9090`. Check from inside the container with:

```bash
nerdctl compose exec gatedock wget -qO- http://host.lima.internal:9090/.well-known/gatedock/metadata.json
```

With GateDock `make dev`, open the Console at http://localhost:5173. With this repo's Compose stack, open http://localhost:8080.
Sign in with the dev login `admin` / `admin`. Use `localhost`, not `127.0.0.1`, so the session cookie stays on one host.

From a clone of [gatedock/gatedock](https://github.com/gatedock/gatedock), after the sandbox is listening:

```bash
make dev ARGS='--app sandbox=http://localhost:9090'
```

### In the Web Console

1. In the sidebar, under **Admin**, open **Docked Apps** (App Inventory).
2. Click **Add Docked App**.
3. Set **App ID** to `sandbox` and **Base URL** to the URL from the table above. Leave **Metadata URL** empty.
4. Click **Add**. GateDock fetches `/.well-known/gatedock/metadata.json` from that base URL.
5. Reload the Console page. The sidebar is rebuilt on a full page load.

The sandbox is an intentionally open demo: it does not verify `X-GateDock-Assertion`. For a PHP Docked App that verifies Gateway assertions, see [`../verify-php/`](../verify-php/).

After you edit `metadata.json`, click **Refresh** on the `sandbox` row, then reload the Console.

### With the API

Same registration, from a terminal. The login is the dev admin:

```bash
curl -s -c /tmp/gd-cookies -H 'Content-Type: application/json' \
  -d '{"username":"admin","password":"admin"}' \
  http://localhost:8080/api/auth/login

curl -s -b /tmp/gd-cookies -H 'Content-Type: application/json' \
  -d '{"id":"sandbox","base_url":"http://localhost:9090"}' \
  http://localhost:8080/apps/inventory/api/apps

# after editing metadata.json
curl -s -b /tmp/gd-cookies -X POST http://localhost:8080/apps/inventory/api/apps/sandbox/refresh
```

Use `http://host.lima.internal:9090` as `base_url` when GateDock runs in a nerdctl container and the sandbox runs on the host. Optional fields on that POST are `metadata_url`, `nav_prefix`, and `category_override`.

## What to look at after docking

The dev admin has `/*`, so it can open everything below.

- **Sidebar:** a **Sandbox** category with **Request Inspector** and **Windows Demo**.
- **Request Inspector:** the identity headers and the decoded assertion, with `aud` equal to `sandbox`.
  The sandbox terminal shows `assertion=present`.
- **Windows Demo:** open the detail Page in each size, as a floating window and as a modal. Try
  **Save and close** versus **Cancel** and watch the `changed` value in the log. Type in Note, then close, to see the unsaved-changes prompt.
- **Admin → Docked Apps:** the `sandbox` row shows name, version `0.1.0`, UI Mode `server-rendered`, and healthy after a successful metadata fetch.
- **Admin → Users & Permissions → Explore Permissions:** search for `sandbox`. You should see
  the `/Routes/sandbox/...` leaves (`inspect`, `windows`, `windows/detail`, `api/whoami`, `api/accounts`, `api/echo`), `/Sandbox/Windows`, the generated wildcards
  `/Routes/sandbox/*` and `/Sandbox/Accounts/*`, and the account leaves `/Sandbox/Accounts/800101`, `800102`, `800103`.
- **Users & Permissions → Roles:** `Sandbox Viewer` and `Sandbox API User`, managed by `sandbox`.
- **Users & Permissions → Grants:** pick a principal and the `sandbox` app to see its catalog.
- **Admin → API Docs:** **GateDock Sandbox API** with `GET /api/whoami`, `GET /api/accounts`, and `POST /api/echo`, each with **Try it**.
- **Admin → Audit Log:** filter **app id** = `sandbox`. Each proxied call is one request row. A `POST` to echo shows the note `sandbox echoed a JSON body`.

### Script calls with a token

Create a token under **Users & Permissions → API Tokens**, then:

```bash
curl -sS -H "Authorization: Bearer <your token>" http://localhost:8080/apps/sandbox/api/whoami
curl -sS -X POST -H "Authorization: Bearer <your token>" -H 'Content-Type: application/json' \
  -d '{"hello":"world"}' http://localhost:8080/apps/sandbox/api/echo
```

`whoami` shows `X-GateDock-Caller-Type: pat`. Without a session or token, the Gateway returns 401.
Do not paste the token into chat or commit it.

To see permission checks, grant a test user `/Routes/sandbox/windows` and
`/Routes/sandbox/windows/detail` only, and sign in as that user: neither Page shows in the sidebar,
because Windows Demo also needs `/Sandbox/Windows`, but `/apps/sandbox/windows` opens directly.
Add `/Sandbox/Windows` and Windows Demo appears. `/apps/sandbox/inspect` and `/apps/sandbox/api/whoami` return 403.

## Remove it

In **Admin → Docked Apps**, click **Remove** on the `sandbox` row and confirm. Stop the server with Ctrl+C.
`__pycache__` appears next to `server.py` only if the file was byte-compiled; it is safe to delete.
`PYTHONDONTWRITEBYTECODE=1 python3 server.py` avoids creating it.
