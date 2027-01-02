#!/usr/bin/env bash
# Start each example on the host, fetch its metadata document, and check the
# Docking Protocol rules: one JSON object, inline navigation/permissions/
# roles/openapi, path-string permissions, roles[].roleId, no discoveryVersion,
# no hybrid path strings, no childrenEndpoint.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
tmpdir="$(mktemp -d)"
pids=()

cleanup() {
  for pid in "${pids[@]:-}"; do
    kill "$pid" 2>/dev/null || true
  done
  rm -rf "$tmpdir"
}
trap cleanup EXIT

wait_http() {
  local url="$1"
  local i
  for i in $(seq 1 50); do
    if curl -sf "$url" >/dev/null; then
      return 0
    fi
    sleep 0.2
  done
  echo "timed out waiting for $url" >&2
  return 1
}

echo "Building example apps for metadata checks…"
(
  cd "$root/calc-static"
  npm ci --silent
  npm run build --silent
)
(
  cd "$root/calc-react"
  npm ci --silent
  npm run build --silent
  go build -o "$tmpdir/calc-react" ./server
)
( cd "$root/calc-api" && go build -o "$tmpdir/calc-api" . )
( cd "$root/verify-php" && composer install --no-interaction --prefer-dist --quiet )

python3 -m http.server 18095 --bind 127.0.0.1 --directory "$root/calc-static/dist" >"$tmpdir/calc-static.log" 2>&1 &
pids+=($!)
"$tmpdir/calc-react" --listen 127.0.0.1:18091 --static "$root/calc-react/dist" >"$tmpdir/calc-react.log" 2>&1 &
pids+=($!)
php -S 127.0.0.1:18092 "$root/calc-php/router.php" >"$tmpdir/calc-php.log" 2>&1 &
pids+=($!)
"$tmpdir/calc-api" --listen 127.0.0.1:18093 >"$tmpdir/calc-api.log" 2>&1 &
pids+=($!)
python3 "$root/sandbox-python/server.py" --host 127.0.0.1 --port 19090 >"$tmpdir/sandbox.log" 2>&1 &
pids+=($!)
(
  cd "$root/verify-php"
  GATEDOCK_ISSUERS=http://localhost:8080 \
  GATEDOCK_JWKS_URL=http://localhost:8080/.well-known/jwks.json \
  GATEDOCK_APP_ID=verify-php \
  GATEDOCK_AUDIENCES=http://127.0.0.1:18094 \
  php -S 127.0.0.1:18094 -t public public/index.php
) >"$tmpdir/verify-php.log" 2>&1 &
pids+=($!)

wait_http http://127.0.0.1:18095/.well-known/gatedock/metadata.json
wait_http http://127.0.0.1:18091/.well-known/gatedock/metadata.json
wait_http http://127.0.0.1:18092/gatedock-metadata.php
wait_http http://127.0.0.1:18093/.well-known/gatedock/metadata.json
wait_http http://127.0.0.1:19090/.well-known/gatedock/metadata.json
# verify-php metadata requires a Gateway assertion; 401 still means the process is up.
wait_verify() {
  local i code
  for i in $(seq 1 50); do
    code=$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:18094/.well-known/gatedock/metadata.json || true)
    if [ "$code" = "401" ] || [ "$code" = "200" ]; then
      return 0
    fi
    sleep 0.2
  done
  echo "timed out waiting for verify-php metadata" >&2
  return 1
}
wait_verify

python3 - "$tmpdir" <<'PY'
import json, sys, urllib.error, urllib.request

# verify-php requires a Gateway assertion on discovery, so this check only
# confirms the default metadata path is present and rejects unsigned callers.
# The other apps are open demos.

FETCHES = [
    ("calc-static", "http://127.0.0.1:18095/.well-known/gatedock/metadata.json", True),
    ("calc-react", "http://127.0.0.1:18091/.well-known/gatedock/metadata.json", True),
    ("calc-php", "http://127.0.0.1:18092/gatedock-metadata.php", True),
    ("calc-api", "http://127.0.0.1:18093/.well-known/gatedock/metadata.json", True),
    ("sandbox", "http://127.0.0.1:19090/.well-known/gatedock/metadata.json", True),
]

INLINE_KEYS = ("navigation", "permissions", "roles", "openapi")
FORBIDDEN_TOP = ("entry", "nav", "uiMode", "childrenEndpoint", "discoveryVersion")


def fail(msg: str) -> None:
    print(f"metadata check failed: {msg}", file=sys.stderr)
    raise SystemExit(1)


def fetch(url: str):
    try:
        with urllib.request.urlopen(url, timeout=5) as resp:
            return resp.status, resp.read()
    except urllib.error.HTTPError as exc:
        return exc.code, exc.read()


def is_path_string(value) -> bool:
    return isinstance(value, str)


for app_id, url, expect_ok in FETCHES:
    status, raw = fetch(url)
    if status != 200:
        fail(f"{app_id} {url} -> HTTP {status}")
    try:
        doc = json.loads(raw)
    except json.JSONDecodeError as exc:
        fail(f"{app_id} metadata is not JSON: {exc}")
    if not isinstance(doc, dict):
        fail(f"{app_id} metadata is not an object")
    if not str(doc.get("name") or "").strip():
        fail(f"{app_id} missing name")
    for key in FORBIDDEN_TOP:
        if key in doc:
            fail(f"{app_id} still has removed field {key}")
    if "health" in doc:
        fail(f"{app_id} still has removed field health")
    for key in INLINE_KEYS:
        if key not in doc:
            continue
        if is_path_string(doc[key]):
            fail(f"{app_id} {key} is a path string {doc[key]!r}; it must be inline JSON")
        if key == "openapi" and not isinstance(doc[key], dict):
            fail(f"{app_id} openapi must be an object")
        if key != "openapi" and not isinstance(doc[key], (list, dict)):
            fail(f"{app_id} {key} must be inline JSON")
    perms = doc.get("permissions")
    if perms is not None:
        if not isinstance(perms, list):
            fail(f"{app_id} permissions must be a flat array of path strings, got {type(perms).__name__}")
        for i, leaf in enumerate(perms):
            if isinstance(leaf, dict):
                fail(f"{app_id} permissions[{i}] is still a {{path, label}} object; use a path string")
            if not isinstance(leaf, str) or not leaf.startswith("/"):
                fail(f"{app_id} permissions[{i}] must be a path string, got {leaf!r}")
    roles = doc.get("roles")
    if roles is not None:
        if not isinstance(roles, list):
            fail(f"{app_id} roles must be an array, got {type(roles).__name__}")
        for i, role in enumerate(roles):
            if not isinstance(role, dict):
                fail(f"{app_id} roles[{i}] must be an object")
            if "slug" in role:
                fail(f"{app_id} roles[{i}] still has slug; use roleId")
            if not str(role.get("roleId") or "").strip():
                fail(f"{app_id} roles[{i}] missing roleId")
            role_perms = role.get("permissions")
            if not isinstance(role_perms, list):
                fail(f"{app_id} roles[{i}].permissions must be an array of path strings")
            for j, leaf in enumerate(role_perms):
                if not isinstance(leaf, str) or not leaf.startswith("/"):
                    fail(f"{app_id} roles[{i}].permissions[{j}] must be a path string, got {leaf!r}")
    if app_id == "calc-react":
        if not doc.get("defaultScriptModule"):
            fail("calc-react missing defaultScriptModule")
        if doc.get("defaultUIMode") != "mounted":
            fail("calc-react defaultUIMode must be mounted")
    if app_id == "calc-static":
        module = doc.get("defaultScriptModule") or ""
        if module != "./ui/calc-static.js":
            fail(f"calc-static defaultScriptModule={module!r}, expected './ui/calc-static.js'")
        if doc.get("defaultUIMode") != "mounted":
            fail("calc-static defaultUIMode must be mounted")
        nav = doc.get("navigation") or []
        if not nav or nav[0].get("label") != "Calculator" or nav[0].get("category") != "Calculators":
            fail(f"calc-static navigation={nav!r}")
        if nav[0].get("icon") != "calculator":
            fail("calc-static navigation icon must be calculator")
        roles = doc.get("roles") or []
        if not roles or roles[0].get("roleId") != "user" or roles[0].get("name") != "Calculator User":
            fail(f"calc-static roles={roles!r}")
    print(f"ok  {app_id}: {url}")

# calc-api is the ETag reference: If-None-Match that matches returns 304.
req = urllib.request.Request("http://127.0.0.1:18093/.well-known/gatedock/metadata.json")
with urllib.request.urlopen(req, timeout=5) as resp:
    etag = resp.headers.get("ETag")
    if not etag:
        fail("calc-api metadata missing ETag")
cond = urllib.request.Request(
    "http://127.0.0.1:18093/.well-known/gatedock/metadata.json",
    headers={"If-None-Match": etag},
)
try:
    with urllib.request.urlopen(cond, timeout=5) as resp:
        fail(f"calc-api If-None-Match -> HTTP {resp.status}, expected 304")
except urllib.error.HTTPError as exc:
    if exc.code != 304:
        fail(f"calc-api If-None-Match -> HTTP {exc.code}, expected 304")
print("ok  calc-api metadata ETag returns 304")

# calc-php must not serve the default well-known path; docking needs the Metadata URL.
status, _ = fetch("http://127.0.0.1:18092/.well-known/gatedock/metadata.json")
if status == 200:
    fail("calc-php still serves /.well-known/gatedock/metadata.json; the Metadata URL demo should use /gatedock-metadata.php only")
print("ok  calc-php default well-known path is unused (custom Metadata URL)")

# verify-php discovery requires a Gateway assertion.
status, _ = fetch("http://127.0.0.1:18094/.well-known/gatedock/metadata.json")
if status != 401:
    fail(f"verify-php unsigned metadata fetch -> HTTP {status}, expected 401")
print("ok  verify-php metadata requires a Gateway assertion")
print("all example metadata documents match the Docking Protocol")
PY
