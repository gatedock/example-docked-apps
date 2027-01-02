#!/usr/bin/env python3
"""
GateDock Sandbox: a tiny Docked App for exploring the Docking Protocol.

Standard library only. Start it with:

    python3 server.py            # listens on 0.0.0.0:9090
    python3 server.py --port 9091

What it serves
--------------
Discovery (read by the GateDock Gateway, not by browsers):
  /.well-known/gatedock/metadata.json   the self-contained Docking Protocol document (edit the file, reload)
                                       GateDock uses this fetch as the health check: 2xx/304 = healthy

Pages (seen by browsers through the Gateway at /apps/<instance-id>/...):
  /                                    Request Inspector: request headers + decoded assertion
  /windows                             Windows demo using /_gatedock/gatedock.js
  /windows/detail                      a Page meant to be opened inside a Console window

JSON API (for scripts through the Gateway):
  GET  /api/whoami                     identity headers and decoded assertion as JSON
  GET  /api/accounts                   the sample accounts
  POST /api/echo                       echoes a JSON body and sets an audit note

The Gateway mounts a Docked App at /apps/<instance-id>/ and strips that prefix
before forwarding, so this server normally sees paths like "/" or "/windows".
For convenience when you browse the sandbox directly, it also accepts the
prefixed form, e.g. http://localhost:9090/apps/sandbox/windows.
"""

import argparse
import base64
import html
import json
import re
import sys
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

# Folder that holds this file. Metadata is read from disk on every request,
# so you can edit metadata.json and just reload / refresh discovery.
HERE = Path(__file__).resolve().parent
METADATA_FILE = HERE / ".well-known" / "gatedock" / "metadata.json"

# Sample "accounts" that stand in for rows in a real database.
# GET /api/accounts and the inline permission leaves in metadata.json both
# use this list.
ACCOUNTS = [
    ("800101", "General Fund"),
    ("800102", "Research Grants"),
    ("800103", "Student Fees"),
]

# Matches a Gateway-style prefix such as /apps/sandbox or /apps/sandbox/windows.
APPS_PREFIX = re.compile(r"^/apps/[^/]+(/.*)?$")


# ---------------------------------------------------------------------------
# Helpers
# ---------------------------------------------------------------------------

def b64url_decode(segment: str) -> bytes:
    """Decode base64url text, adding back the '=' padding JWTs leave off."""
    padding = "=" * (-len(segment) % 4)
    return base64.urlsafe_b64decode(segment + padding)


def decode_assertion(token: str) -> dict:
    """
    Split a JWT into header and claims and base64-decode them.

    This does NOT check the Ed25519 signature. It is only for looking at what
    the Gateway sent. A real Docked App that trusts the assertion must verify
    it against the Gateway's public keys at /.well-known/jwks.json.
    """
    parts = token.strip().split(".")
    if len(parts) != 3:
        return {"error": "not a JWT (expected three dot-separated parts)"}
    try:
        header = json.loads(b64url_decode(parts[0]))
        claims = json.loads(b64url_decode(parts[1]))
    except Exception as exc:  # malformed base64 or JSON
        return {"error": f"could not decode: {exc}"}
    result = {"header": header, "claims": claims}
    # exp and iat are Unix seconds; show them as readable UTC times too.
    for key in ("iat", "exp"):
        value = claims.get(key) if isinstance(claims, dict) else None
        if isinstance(value, (int, float)):
            stamp = datetime.fromtimestamp(value, tz=timezone.utc)
            result[key + "_utc"] = stamp.strftime("%Y-%m-%d %H:%M:%S UTC")
    return result


def pretty(obj) -> str:
    return json.dumps(obj, indent=2, sort_keys=False)


# ---------------------------------------------------------------------------
# HTML pages (plain HTML, no build step)
# ---------------------------------------------------------------------------

PAGE_CSS = """
  body { margin: 0; padding: 20px; font-family: ui-sans-serif, system-ui, sans-serif;
         color: #0f172a; background: #f8fafc; }
  h1 { margin-top: 0; font-size: 1.4rem; }
  h2 { font-size: 1.1rem; margin-top: 1.6rem; }
  nav a { margin-right: 12px; }
  table { border-collapse: collapse; width: 100%; background: #fff; }
  th, td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left;
           vertical-align: top; font-size: 0.9rem; }
  th { background: #f1f5f9; }
  td.name { white-space: nowrap; font-family: ui-monospace, monospace; }
  pre { background: #0f172a; color: #e2e8f0; padding: 12px; overflow-x: auto;
        border-radius: 6px; font-size: 0.85rem; }
  .note { padding: 10px 12px; border-radius: 6px; background: #e0f2fe; }
  .warn { padding: 10px 12px; border-radius: 6px; background: #fef3c7; }
  .unverified { color: #b45309; font-weight: 600; }
  button { margin: 4px 6px 4px 0; padding: 6px 10px; }
  code { font-family: ui-monospace, monospace; }
  #log { min-height: 2em; }
"""

# Links are written relative to the app root. This script sets <base> so they
# resolve correctly both directly (http://localhost:9090/) and when docked
# (http://localhost:8080/apps/<instance-id>/), whatever the instance id is.
BASE_SCRIPT = r"""
<script>
(function () {
  var m = location.pathname.match(/^(\/apps\/[^\/]+)/);
  var base = document.createElement("base");
  base.href = (m ? m[1] : "") + "/";
  document.head.appendChild(base);
})();
</script>
"""


def page(title: str, body: str, extra_head: str = "") -> bytes:
    doc = f"""<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{html.escape(title)}</title>
  {BASE_SCRIPT}
  <style>{PAGE_CSS}</style>
  {extra_head}
</head>
<body>
{body}
</body>
</html>
"""
    return doc.encode("utf-8")


def nav_html(current: str) -> str:
    links = [("inspect", "Request Inspector"), ("windows", "Windows Demo")]
    items = []
    for href, label in links:
        mark = " <strong>(this page)</strong>" if label == current else ""
        items.append(f'<a href="{href}">{label}</a>{mark}')
    return "<nav>" + " | ".join(items) + "</nav>"


def render_inspector(handler) -> bytes:
    headers = handler.headers
    rows = []
    for name, value in sorted(headers.items(), key=lambda kv: kv[0].lower()):
        rows.append(
            f'<tr><td class="name">{html.escape(name)}</td>'
            f"<td>{html.escape(value)}</td></tr>"
        )

    assertion = headers.get("X-GateDock-Assertion")
    if assertion:
        decoded = decode_assertion(assertion)
        assertion_html = f"""
  <p class="unverified">Decoded below WITHOUT checking the signature. Unverified: for inspection only.</p>
  <h3>JWT header</h3>
  <pre>{html.escape(pretty(decoded.get("header", decoded)))}</pre>
  <h3>JWT claims</h3>
  <pre>{html.escape(pretty(decoded.get("claims", decoded)))}</pre>
  <h3>Readable times</h3>
  <pre>{html.escape(pretty({k: v for k, v in decoded.items() if k.endswith("_utc")}))}</pre>
  <h3>Raw token</h3>
  <pre style="white-space: pre-wrap; word-break: break-all;">{html.escape(assertion)}</pre>
  <p>Claim names: <code>sub</code> (omitted for anonymous callers), <code>preferred_username</code>,
     <code>email</code> (omitted when empty), <code>name</code>,
     <code>gd_caller_type</code>, <code>gd_principal_type</code>, <code>gd_authenticated</code>, plus the
     registered <code>iss</code>, <code>aud</code> (the Docked App instance id and normalized base URL), <code>iat</code>,
     <code>exp</code> (60 seconds after <code>iat</code>) and <code>jti</code> (the request id; there is no
     <code>request_id</code> claim). Discovery assertions also carry <code>gd_purpose</code>.
     Public keys: <a href="/.well-known/jwks.json" target="_blank"><code>/.well-known/jwks.json</code></a>
     on the GateDock host.</p>
"""
        banner = '<p class="note">This request carries <code>X-GateDock-Assertion</code>, so it came through the GateDock Gateway.</p>'
    else:
        banner = """<p class="warn">No <code>X-GateDock-Assertion</code> header. This page was not reached
  through the GateDock Gateway. Open it from the Web Console sidebar, or browse to
  <code>/apps/&lt;instance-id&gt;/</code> on the GateDock host while signed in.</p>"""
        assertion_html = ""

    embedded = headers.get("X-GateDock-Embedded") == "1"
    embedded_text = (
        "yes (<code>X-GateDock-Embedded: 1</code>): a legacy app would hide its own header and menu here"
        if embedded
        else "no: the request was not marked as rendered inside the Web Console"
    )

    body = f"""
  <h1>GateDock Sandbox: Request Inspector</h1>
  {nav_html("Request Inspector")}
  {banner}
  <p>Request: <code>{html.escape(handler.command)} {html.escape(handler.path)}</code></p>
  <p>Embedded in the Web Console: {embedded_text}</p>

  <h2>All incoming request headers</h2>
  <table>
    <tr><th>Header</th><th>Value</th></tr>
    {"".join(rows)}
  </table>

  <h2>X-GateDock-Assertion</h2>
  {assertion_html}

  <h2>Discovery documents</h2>
  <ul>
    <li><a href=".well-known/gatedock/metadata.json">metadata.json</a></li>
    <li><a href="api/whoami">GET api/whoami</a> and <a href="api/accounts">GET api/accounts</a></li>
  </ul>
  <p>Discovery links above are handy when browsing directly. Through the Gateway,
     discovery URLs are fetched by GateDock itself from the registered base URL.</p>
"""
    return page("Sandbox: Request Inspector", body)


WINDOWS_JS = """
<script>
  // Small helper: write a line to the log area on the page.
  function logLine(text) {
    var el = document.getElementById("log");
    var time = new Date().toLocaleTimeString();
    el.textContent += "[" + time + "] " + text + "\\n";
  }

  function inConsole() {
    return window.parent && window.parent !== window;
  }

  // Open /windows/detail as a Console window. size is small | medium | large | full.
  function openDetail(size, modal) {
    if (!window.gatedock) {
      logLine("gatedock.js did not load. Is this page served through GateDock?");
      return;
    }
    // openWindow wants a same-origin GateDock route. Build it from <base>,
    // which already points at /apps/<instance-id>/ when docked.
    var path = new URL("windows/detail?from=demo", document.baseURI).pathname + "?from=demo";
    logLine("openWindow(" + path + ", { size: " + size + ", modal: " + modal + " })");
    gatedock.openWindow(path, { size: size, modal: modal }).then(function (result) {
      // Resolves when that window closes. result.changed is true if the
      // window called closeWindow({ changed: true }).
      logLine("window closed, changed = " + result.changed);
    }).catch(function (err) {
      logLine("openWindow failed: " + err.message);
    });
  }

  window.addEventListener("DOMContentLoaded", function () {
    logLine(window.gatedock ? "gatedock.js loaded" : "gatedock.js NOT loaded");
    logLine(inConsole() ? "running inside the Web Console" : "not inside the Web Console: openWindow falls back to window.open");
  });
</script>
"""

DETAIL_JS = """
<script>
  function logLine(text) {
    var el = document.getElementById("log");
    el.textContent += text + "\\n";
  }
  function call(name, fn) {
    if (!window.gatedock) { logLine("gatedock.js did not load"); return; }
    fn();
    logLine("called " + name);
  }
  window.addEventListener("DOMContentLoaded", function () {
    // Give this window a title in the Console window chrome.
    if (window.gatedock) gatedock.setTitle("Sandbox detail");
    var input = document.getElementById("note");
    input.addEventListener("input", function () {
      // Mark unsaved changes; the Console asks before closing a dirty window.
      if (window.gatedock) gatedock.setDirty();
      logLine("setDirty(): unsaved changes");
    });
  });
</script>
"""

# The Gateway does not inject this file; server-rendered apps add it themselves.
GATEDOCK_JS_TAG = '<script src="/_gatedock/gatedock.js"></script>'


def render_windows() -> bytes:
    body = f"""
  <h1>GateDock Sandbox: Windows Demo</h1>
  {nav_html("Windows Demo")}
  <p>These buttons call <code>gatedock.openWindow(path, {{ size, modal }})</code> from
     <code>/_gatedock/gatedock.js</code>. <code>modal: true</code> opens an overlay with a
     backdrop; otherwise you get a floating, draggable window.</p>

  <h2>Floating windows</h2>
  <button onclick="openDetail('small', false)">small</button>
  <button onclick="openDetail('medium', false)">medium (default)</button>
  <button onclick="openDetail('large', false)">large</button>
  <button onclick="openDetail('full', false)">full</button>

  <h2>Modal overlays</h2>
  <button onclick="openDetail('small', true)">small modal</button>
  <button onclick="openDetail('medium', true)">medium modal</button>
  <button onclick="openDetail('large', true)">large modal</button>

  <h2>Log</h2>
  <pre id="log"></pre>
  <p>The promise from <code>openWindow</code> resolves when the window closes.
     Inside the detail Page, try <em>Save and close</em> and watch <code>changed</code>.</p>
"""
    return page("Sandbox: Windows Demo", body, GATEDOCK_JS_TAG + WINDOWS_JS)


def render_detail(query: dict) -> bytes:
    source = html.escape(", ".join(query.get("from", [])) or "(none)")
    body = f"""
  <h1>Sandbox detail</h1>
  <p>Opened with <code>from={source}</code>. This Page is an ordinary route; it works
     as the main Page, in a window, or in a popped-out tab.</p>
  <p><label>Note <input id="note" placeholder="type to mark unsaved changes"></label></p>
  <p>
    <button onclick="call('setTitle', function () {{ gatedock.setTitle(document.getElementById('title').value); }})">setTitle</button>
    <input id="title" value="Edited detail">
  </p>
  <p>
    <button onclick="call('setDirty(true)', function () {{ gatedock.setDirty(); }})">setDirty()</button>
    <button onclick="call('setDirty(false)', function () {{ gatedock.setDirty(false); }})">setDirty(false)</button>
  </p>
  <p>
    <button onclick="call('closeWindow({{ changed: true }})', function () {{ gatedock.closeWindow({{ changed: true }}); }})">Save and close</button>
    <button onclick="call('closeWindow({{ changed: false }})', function () {{ gatedock.closeWindow({{ changed: false }}); }})">Cancel</button>
  </p>
  <pre id="log"></pre>
"""
    return page("Sandbox detail", body, GATEDOCK_JS_TAG + DETAIL_JS)


# ---------------------------------------------------------------------------
# HTTP handler
# ---------------------------------------------------------------------------

class SandboxHandler(BaseHTTPRequestHandler):
    server_version = "GateDockSandbox/0.1"

    def log_message(self, fmt, *args):
        # Replace the default access log; we print our own line in _dispatch.
        pass

    def do_GET(self):
        self._dispatch()

    def do_POST(self):
        self._dispatch()

    def do_HEAD(self):
        self._dispatch(head=True)

    # -- responses ---------------------------------------------------------

    def send_bytes(self, status: int, body: bytes, content_type: str, extra=None, head=False):
        self.send_response(status)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        for k, v in (extra or {}).items():
            self.send_header(k, v)
        self.end_headers()
        if not head:
            self.wfile.write(body)

    def send_json(self, status: int, obj, extra=None, head=False):
        body = (json.dumps(obj, indent=2) + "\n").encode("utf-8")
        self.send_bytes(status, body, "application/json", extra, head)

    def send_metadata(self, head=False):
        # GateDock treats this metadata fetch as the health check. Run the
        # app's own lightweight checks while generating the response and
        # return 503 when unhealthy. A static file served by a separate web
        # server would stay "healthy" even if this process were wedged.
        reason = metadata_unhealthy_reason()
        if reason:
            return self.send_json(503, {"error": reason}, head=head)
        try:
            body = METADATA_FILE.read_bytes()
        except OSError as exc:
            return self.send_json(503, {"error": f"cannot read metadata: {exc}"}, head=head)
        self.send_bytes(200, body, "application/json", head=head)

    # -- routing -----------------------------------------------------------

    def _dispatch(self, head=False):
        url = urlsplit(self.path)
        path = url.path
        query = parse_qs(url.query)

        # Accept the Gateway-prefixed form when browsing directly.
        m = APPS_PREFIX.match(path)
        if m:
            path = m.group(1) or "/"

        assertion_present = "X-GateDock-Assertion" in self.headers
        print(
            f"{datetime.now().strftime('%Y-%m-%d %H:%M:%S')} {self.command} {self.path} "
            f"assertion={'present' if assertion_present else 'absent'}",
            flush=True,
        )

        html_type = "text/html; charset=utf-8"

        if path == "/.well-known/gatedock/metadata.json":
            return self.send_metadata(head)

        if path in ("/", "", "/inspect"):
            return self.send_bytes(200, render_inspector(self), html_type, head=head)
        if path == "/windows":
            return self.send_bytes(200, render_windows(), html_type, head=head)
        if path == "/windows/detail":
            return self.send_bytes(200, render_detail(query), html_type, head=head)

        if path == "/api/whoami":
            assertion = self.headers.get("X-GateDock-Assertion")
            identity = {
                k: v for k, v in self.headers.items() if k.lower().startswith("x-gatedock-")
                and k.lower() != "x-gatedock-assertion"
            }
            return self.send_json(200, {
                "assertion_present": assertion is not None,
                "identity_headers": identity,
                "assertion_unverified": decode_assertion(assertion) if assertion else None,
            }, head=head)
        if path == "/api/accounts":
            return self.send_json(200, [
                {"number": n, "name": name} for n, name in ACCOUNTS
            ], head=head)
        if path == "/api/echo":
            if self.command != "POST":
                return self.send_json(405, {"error": "POST a JSON body"}, head=head)
            length = int(self.headers.get("Content-Length") or 0)
            raw = self.rfile.read(length) if length else b""
            try:
                payload = json.loads(raw) if raw else None
            except json.JSONDecodeError:
                return self.send_json(400, {"error": "body is not valid JSON"}, head=head)
            # The Gateway copies this response header into the audit log's note.
            return self.send_json(200, {"echo": payload, "user": self.headers.get("X-GateDock-User")},
                                  extra={"X-GateDock-Audit-Note": "sandbox echoed a JSON body"}, head=head)

        return self.send_json(404, {"error": "not found", "path": path}, head=head)


def metadata_unhealthy_reason():
    """Return a short reason when the sandbox should be marked down, else None.

    This demo has no database. The checks below stand in for the probes a
    real app would run (DB ping, upstream HTTP, disk) before serving metadata.
    """
    if not METADATA_FILE.is_file():
        return f"missing {METADATA_FILE.name}"
    try:
        doc = json.loads(METADATA_FILE.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        return f"metadata is unreadable: {exc}"
    if not isinstance(doc, dict) or not str(doc.get("name") or "").strip():
        return "metadata is missing name"
    if not ACCOUNTS:
        return "sample accounts are unavailable"
    return None


def main():
    parser = argparse.ArgumentParser(description="Tiny GateDock sandbox Docked App")
    parser.add_argument("--port", type=int, default=9090, help="port to listen on (default 9090)")
    parser.add_argument("--host", default="0.0.0.0",
                        help="address to bind (default 0.0.0.0 so containers can reach it)")
    args = parser.parse_args()

    if not METADATA_FILE.exists():
        sys.exit(f"missing {METADATA_FILE}")

    server = ThreadingHTTPServer((args.host, args.port), SandboxHandler)
    print(f"GateDock sandbox listening on http://{args.host}:{args.port}", flush=True)
    print(f"  metadata: http://localhost:{args.port}/.well-known/gatedock/metadata.json", flush=True)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\nstopped", flush=True)


if __name__ == "__main__":
    main()
