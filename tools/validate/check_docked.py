#!/usr/bin/env python3
"""Assert that the Compose stack registered each example app as healthy
and that the admin Console nav contains the expected Pages.

GateDock has no standalone metadata validate command. Discovery runs inside
the Gateway: registering an app fetches metadata.json with the real parser,
resolves hybrid keys, and marks the app healthy. This script checks that
result through the inventory and nav APIs.
"""

from __future__ import annotations

import json
import sys
import urllib.error
import urllib.request
from http.cookiejar import CookieJar

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8080"

EXPECTED_APPS = {
    "calc-react": {"ui_mode": "mounted", "healthy": True},
    "calc-php": {"ui_mode": "server-rendered", "healthy": True},
    "calc-api": {"ui_mode": "api-only", "healthy": True},
    "sandbox": {"ui_mode": "server-rendered", "healthy": True},
    "verify-php": {"ui_mode": "server-rendered", "healthy": True},
}

EXPECTED_NAV = {
    ("calc-react", "React Calculator"),
    ("calc-php", "PHP Calculator"),
    ("sandbox", "Request Inspector"),
    ("sandbox", "Windows Demo"),
    ("verify-php", "PHP Assertion Verifier"),
}


def fail(msg: str) -> None:
    print(f"validate failed: {msg}", file=sys.stderr)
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
        mode = app.get("default_ui_mode")
        if mode != expect["ui_mode"]:
            fail(f"{app_id} default_ui_mode={mode!r}, expected {expect['ui_mode']!r}")
        if not app.get("discovery_json"):
            fail(f"{app_id} has empty discovery_json")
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
    print("all example Docked Apps registered healthy with expected Pages")


if __name__ == "__main__":
    main()
