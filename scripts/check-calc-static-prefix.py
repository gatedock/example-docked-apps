#!/usr/bin/env python3
"""Dock calc-static from a path-prefixed Base URL and load the mounted bundle."""

from __future__ import annotations

import json
import sys
import urllib.error
import urllib.request
from http.cookiejar import CookieJar

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8080"
APP_BASE = sys.argv[2] if len(sys.argv) > 2 else "http://calc-static-prefix:8096/demo/calc"
APP_ID = "calc-demo"


def fail(msg: str) -> None:
    print(f"prefix dock failed: {msg}", file=sys.stderr)
    raise SystemExit(1)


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
            with opener.open(req, timeout=20) as resp:
                raw = resp.read()
                return resp.status, json.loads(raw) if raw else None
        except urllib.error.HTTPError as exc:
            raise

    def call_ok(method: str, path: str, body: dict | None = None):
        try:
            return call(method, path, body)
        except urllib.error.HTTPError as exc:
            fail(f"{method} {path} -> {exc.code} {exc.read()[:400]!r}")

    call_ok("POST", "/api/auth/login", {"username": "admin", "password": "admin"})
    payload = {"id": APP_ID, "base_url": APP_BASE}
    try:
        call("POST", "/apps/inventory/api/apps", payload)
    except urllib.error.HTTPError:
        call_ok("PATCH", f"/apps/inventory/api/apps/{APP_ID}", payload)
    call_ok("POST", f"/apps/inventory/api/apps/{APP_ID}/refresh")

    _, apps = call_ok("GET", "/apps/inventory/api/apps")
    app = next((item for item in apps if item.get("id") == APP_ID), None)
    if app is None:
        fail(f"missing registered app {APP_ID}")
    if not app.get("healthy"):
        fail(f"{APP_ID} is not healthy: {app.get('health_message')!r}")
    stored = app.get("discovery_json")
    if isinstance(stored, str):
        stored = json.loads(stored)
    module = (stored or {}).get("defaultScriptModule")
    print(f"ok  {APP_ID} healthy with defaultScriptModule={module!r} base={APP_BASE}")

    _, nav = call_ok("GET", "/api/console/nav")
    page = next((item for item in nav if item.get("app_id") == APP_ID), None)
    if page is None:
        fail(f"nav missing {APP_ID}")
    print(f"ok  nav scriptModule={page.get('scriptModule')!r}")

    req = urllib.request.Request(BASE + f"/apps/{APP_ID}/ui/calc-static.js")
    try:
        with opener.open(req, timeout=15) as resp:
            body = resp.read()
            if resp.status != 200 or b"mount" not in body:
                fail(f"prefixed script module -> {resp.status} ({len(body)} bytes)")
    except urllib.error.HTTPError as exc:
        fail(f"GET /apps/{APP_ID}/ui/calc-static.js -> {exc.code}")
    print("ok  path-prefixed calc-static bundle loads through the Gateway")


if __name__ == "__main__":
    main()
