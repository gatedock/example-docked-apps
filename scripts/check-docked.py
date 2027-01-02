#!/usr/bin/env python3
"""Assert that the Compose stack registered each example app as healthy
and that the admin Console nav contains the expected Pages.

GateDock has no standalone metadata validate command. Discovery runs inside
the Gateway: registering an app fetches the single metadata document with
the real parser and marks the app healthy. This script checks that result
through the inventory and nav APIs.
"""

from __future__ import annotations

import json
import sys
import urllib.error
import urllib.request
from http.cookiejar import CookieJar

FORBIDDEN_CLAIMS = (
    "uid",
    "username",
    "request_id",
    "caller_type",
    "principal_type",
    "authenticated",
    "purpose",
)

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8080"

EXPECTED_APPS = {
    "calc": {"ui_mode": "mounted", "healthy": True},
    "calc-react": {"ui_mode": "mounted", "healthy": True},
    "calc-php": {"ui_mode": "server-rendered", "healthy": True},
    "calc-api": {"ui_mode": "api-only", "healthy": True},
    "sandbox": {"ui_mode": "server-rendered", "healthy": True},
    "verify-php": {"ui_mode": "server-rendered", "healthy": True},
}

EXPECTED_NAV = {
    ("calc", "Calculator"),
    ("calc-react", "React Calculator"),
    ("calc-php", "PHP Calculator"),
    ("sandbox", "Request Inspector"),
    ("sandbox", "Windows Demo"),
    ("verify-php", "Verified Identity"),
}


def fail(msg: str) -> None:
    print(f"validate failed: {msg}", file=sys.stderr)
    raise SystemExit(1)


def assert_user_assertion_claims(claims: dict, where: str) -> None:
    for key in FORBIDDEN_CLAIMS:
        if key in claims:
            fail(f"{where} still has former claim {key}")
    if not str(claims.get("sub") or "").strip():
        fail(f"{where} missing sub for signed-in user: {claims!r}")
    if claims.get("preferred_username") != "admin":
        fail(f"{where} preferred_username={claims.get('preferred_username')!r}, expected 'admin'")
    if claims.get("gd_caller_type") != "user":
        fail(f"{where} gd_caller_type={claims.get('gd_caller_type')!r}, expected 'user'")
    if not str(claims.get("jti") or "").strip():
        fail(f"{where} missing jti")


def main() -> None:
    jar = CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))

    def call(method: str, path: str, body: dict | None = None):
        data = None if body is None else json.dumps(body).encode()
        req = urllib.request.Request(
            BASE + path,
            data=data,
            method=method,
            headers={"Content-Type": "application/json"} if body is not None else {},
        )
        try:
            with opener.open(req, timeout=15) as resp:
                raw = resp.read()
                return resp.status, json.loads(raw) if raw else None
        except urllib.error.HTTPError as exc:
            fail(f"{method} {path} -> {exc.code} {exc.read()[:400]!r}")

    call("POST", "/api/auth/login", {"username": "admin", "password": "admin"})
    _, apps = call("GET", "/apps/inventory/api/apps")
    if not isinstance(apps, list):
        fail(f"inventory list was not an array: {apps!r}")

    by_id = {a.get("id"): a for a in apps}
    for app_id, expect in EXPECTED_APPS.items():
        app = by_id.get(app_id)
        if app is None:
            fail(f"missing registered app {app_id}")
        if not app.get("healthy"):
            fail(f"{app_id} is not healthy: {app.get('health_message')!r} stale={app.get('stale')}")
        if app.get("stale"):
            fail(f"{app_id} is stale: {app.get('health_message')!r}")
        stored_preview = app.get("discovery_json")
        if isinstance(stored_preview, str):
            try:
                stored_preview = json.loads(stored_preview)
            except json.JSONDecodeError:
                stored_preview = None
        if isinstance(stored_preview, dict) and "health" in stored_preview:
            fail(f"{app_id} stored metadata still has health")
        mode = app.get("default_ui_mode")
        if mode != expect["ui_mode"]:
            fail(f"{app_id} default_ui_mode={mode!r}, expected {expect['ui_mode']!r}")
        if not app.get("discovery_json"):
            fail(f"{app_id} has empty discovery_json")
        stored = app.get("discovery_json")
        if isinstance(stored, str):
            try:
                stored = json.loads(stored)
            except json.JSONDecodeError:
                stored = None
        if isinstance(stored, dict):
            if "entry" in stored:
                fail(f"{app_id} stored metadata still has entry")
            if "discoveryVersion" in stored:
                fail(f"{app_id} stored metadata still has discoveryVersion")
            perms = stored.get("permissions")
            if isinstance(perms, list):
                for i, leaf in enumerate(perms):
                    if not isinstance(leaf, str):
                        fail(f"{app_id} stored permissions[{i}] must be a path string, got {leaf!r}")
            roles = stored.get("roles")
            if isinstance(roles, list):
                for i, role in enumerate(roles):
                    if not isinstance(role, dict):
                        fail(f"{app_id} stored roles[{i}] must be an object")
                    if "slug" in role:
                        fail(f"{app_id} stored roles[{i}] still has slug; use roleId")
                    if not str(role.get("roleId") or "").strip():
                        fail(f"{app_id} stored roles[{i}] missing roleId")
            if app_id in ("calc", "calc-react") and not stored.get("defaultScriptModule"):
                fail(f"{app_id} stored metadata missing defaultScriptModule")
            if app_id == "calc":
                module = stored.get("defaultScriptModule")
                if module not in ("./ui/calc-static.js", "ui/calc-static.js", "/ui/calc-static.js"):
                    fail(f"calc defaultScriptModule={module!r}")
        if app_id == "calc-php":
            meta_url = app.get("metadata_url") or ""
            if not str(meta_url).endswith("/gatedock-metadata.php"):
                fail(f"calc-php metadata_url={meta_url!r}, expected a /gatedock-metadata.php URL")
        print(f"ok  {app_id}: healthy, UI Mode {mode}")

    _, nav = call("GET", "/api/console/nav")
    if not isinstance(nav, list):
        fail(f"nav was not an array: {nav!r}")
    labels = {(item.get("app_id"), item.get("label")) for item in nav}
    for pair in sorted(EXPECTED_NAV):
        if pair not in labels:
            fail(f"admin nav missing {pair[1]!r} from {pair[0]!r}; got {sorted(labels)}")
        print(f"ok  nav: {pair[0]} / {pair[1]}")

    api_pages = [item for item in nav if item.get("app_id") == "calc-api"]
    if api_pages:
        fail(f"api-only calc-api should not add nav Pages: {api_pages}")
    print("ok  calc-api has no nav Pages")

    req = urllib.request.Request(BASE + "/apps/calc/ui/calc-static.js")
    try:
        with opener.open(req, timeout=15) as resp:
            body = resp.read()
            if resp.status != 200 or not body:
                fail(f"calc script module -> {resp.status} ({len(body)} bytes)")
            if b"mount" not in body:
                fail("calc script module does not look like a mounted ESM bundle")
    except urllib.error.HTTPError as exc:
        fail(f"GET /apps/calc/ui/calc-static.js -> {exc.code}")
    print("ok  calc mounted script module loads")

    # Mounted calc-react: the Console loads defaultScriptModule through the Gateway.
    req = urllib.request.Request(BASE + "/apps/calc-react/ui/calc-react.js")
    try:
        with opener.open(req, timeout=15) as resp:
            body = resp.read()
            if resp.status != 200 or not body:
                fail(f"calc-react script module -> {resp.status} ({len(body)} bytes)")
    except urllib.error.HTTPError as exc:
        fail(f"GET /apps/calc-react/ui/calc-react.js -> {exc.code}")
    print("ok  calc-react mounted script module loads")

    _, sandbox_whoami = call("GET", "/apps/sandbox/api/whoami")
    if not isinstance(sandbox_whoami, dict):
        fail(f"sandbox whoami was not an object: {sandbox_whoami!r}")
    decoded = sandbox_whoami.get("assertion_unverified")
    claims = decoded.get("claims") if isinstance(decoded, dict) else None
    if not isinstance(claims, dict):
        fail(f"sandbox whoami missing decoded assertion claims: {sandbox_whoami!r}")
    assert_user_assertion_claims(claims, "sandbox assertion")
    print("ok  sandbox assertion uses JWT/OIDC claim names")

    _, verify_whoami = call("GET", "/apps/verify-php/api/whoami")
    if not isinstance(verify_whoami, dict):
        fail(f"verify-php whoami was not an object: {verify_whoami!r}")
    verify_claims = verify_whoami.get("claims")
    if not isinstance(verify_claims, dict):
        fail(f"verify-php whoami missing claims: {verify_whoami!r}")
    assert_user_assertion_claims(verify_claims, "verify-php assertion")
    if verify_whoami.get("preferred_username") != "admin":
        fail(f"verify-php whoami preferred_username={verify_whoami.get('preferred_username')!r}")
    if not str(verify_whoami.get("sub") or "").strip():
        fail(f"verify-php whoami missing sub: {verify_whoami!r}")
    print("ok  verify-php assertion uses JWT/OIDC claim names")
    print("all example Docked Apps registered healthy with expected Pages")


if __name__ == "__main__":
    main()
