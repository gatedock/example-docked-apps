package main

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

func TestAddGET(t *testing.T) {
	app := &API{}
	req := httptest.NewRequest(http.MethodGet, "/api/add?a=12&b=30", nil)
	req.Header.Set("X-GateDock-User", "admin")
	req.Header.Set("X-GateDock-Assertion", "demo")
	rr := httptest.NewRecorder()
	app.add(rr, req)
	if rr.Code != 200 {
		t.Fatalf("status %d", rr.Code)
	}
	if note := rr.Header().Get("X-GateDock-Audit-Note"); note != "added 12 + 30 = 42" {
		t.Fatalf("audit note: %q", note)
	}
	var body map[string]any
	if err := json.Unmarshal(rr.Body.Bytes(), &body); err != nil {
		t.Fatal(err)
	}
	if body["sum"].(float64) != 42 || body["user"] != "admin" || body["auth_type"] != "assertion" {
		t.Fatalf("body: %+v", body)
	}
}

func TestAddPOST(t *testing.T) {
	app := &API{}
	req := httptest.NewRequest(http.MethodPost, "/api/add", strings.NewReader(`{"a":2,"b":3}`))
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-GateDock-User", "alice")
	rr := httptest.NewRecorder()
	app.add(rr, req)
	if rr.Code != 200 {
		t.Fatalf("status %d", rr.Code)
	}
	var body map[string]any
	_ = json.Unmarshal(rr.Body.Bytes(), &body)
	if body["sum"].(float64) != 5 || body["auth_type"] != "header" {
		t.Fatalf("body: %+v", body)
	}
}

func TestAddInvalid(t *testing.T) {
	app := &API{}
	req := httptest.NewRequest(http.MethodGet, "/api/add?a=x&b=1", nil)
	rr := httptest.NewRecorder()
	app.add(rr, req)
	if rr.Code != 400 {
		t.Fatalf("status %d", rr.Code)
	}
}

func TestDiscoveryOpen(t *testing.T) {
	app := &API{}
	mux := http.NewServeMux()
	mux.HandleFunc("/.well-known/gatedock/metadata.json", app.discovery)

	rr := httptest.NewRecorder()
	mux.ServeHTTP(rr, httptest.NewRequest(http.MethodGet, "/.well-known/gatedock/metadata.json", nil))
	if rr.Code != 200 {
		t.Fatalf("status %d body %s", rr.Code, rr.Body.String())
	}
	var doc map[string]any
	if err := json.Unmarshal(rr.Body.Bytes(), &doc); err != nil {
		t.Fatal(err)
	}
	if doc["defaultUIMode"] != "api-only" {
		t.Fatalf("defaultUIMode: %v", doc["defaultUIMode"])
	}
	openapi, ok := doc["openapi"].(map[string]any)
	if !ok {
		t.Fatalf("openapi must be inline JSON, got %T %v", doc["openapi"], doc["openapi"])
	}
	if openapi["openapi"] != "3.0.3" {
		t.Fatalf("openapi version: %v", openapi["openapi"])
	}
	if _, hasVersion := doc["discoveryVersion"]; hasVersion {
		t.Fatalf("metadata must not advertise discoveryVersion: %v", doc["discoveryVersion"])
	}
	perms, ok := doc["permissions"].([]any)
	if !ok {
		t.Fatalf("permissions must be an inline array of path strings, got %T %v", doc["permissions"], doc["permissions"])
	}
	if len(perms) == 0 {
		t.Fatal("permissions must list path strings")
	}
	for i, perm := range perms {
		path, isString := perm.(string)
		if !isString || path == "" {
			t.Fatalf("permissions[%d] must be a path string, got %T %v", i, perm, perm)
		}
	}
	roles, ok := doc["roles"].([]any)
	if !ok || len(roles) == 0 {
		t.Fatalf("roles must be an inline array, got %T %v", doc["roles"], doc["roles"])
	}
	role, ok := roles[0].(map[string]any)
	if !ok {
		t.Fatalf("roles[0] must be an object, got %T", roles[0])
	}
	if _, hasSlug := role["slug"]; hasSlug {
		t.Fatalf("roles[0] must use roleId, still has slug: %v", role["slug"])
	}
	if role["roleId"] != "user" {
		t.Fatalf("roles[0].roleId: %v", role["roleId"])
	}
	if doc["mcp_url"] != "/mcp" {
		t.Fatalf("mcp_url: %v", doc["mcp_url"])
	}
	if _, hasHealth := doc["health"]; hasHealth {
		t.Fatalf("metadata must not advertise a separate health field: %v", doc["health"])
	}
	etag := rr.Header().Get("ETag")
	if etag == "" {
		t.Fatal("metadata response missing ETag")
	}

	rr = httptest.NewRecorder()
	req := httptest.NewRequest(http.MethodGet, "/.well-known/gatedock/metadata.json", nil)
	req.Header.Set("If-None-Match", etag)
	mux.ServeHTTP(rr, req)
	if rr.Code != http.StatusNotModified {
		t.Fatalf("conditional metadata status %d, want 304", rr.Code)
	}
	if rr.Body.Len() != 0 {
		t.Fatalf("304 body should be empty, got %q", rr.Body.String())
	}
}

func TestMCPAddTool(t *testing.T) {
	app := &API{}
	rr := httptest.NewRecorder()
	req := httptest.NewRequest(http.MethodPost, "/mcp", strings.NewReader(
		`{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}`,
	))
	req.Header.Set("Content-Type", "application/json")
	app.mcp(rr, req)
	if rr.Code != 200 {
		t.Fatalf("list status %d %s", rr.Code, rr.Body.String())
	}
	var list map[string]any
	_ = json.Unmarshal(rr.Body.Bytes(), &list)
	result, _ := list["result"].(map[string]any)
	tools, _ := result["tools"].([]any)
	if len(tools) != 1 {
		t.Fatalf("tools: %+v", tools)
	}

	rr = httptest.NewRecorder()
	req = httptest.NewRequest(http.MethodPost, "/mcp", strings.NewReader(
		`{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"add","arguments":{"a":12,"b":30}}}`,
	))
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-GateDock-User", "admin")
	app.mcp(rr, req)
	if rr.Code != 200 {
		t.Fatalf("call status %d %s", rr.Code, rr.Body.String())
	}
	if note := rr.Header().Get("X-GateDock-Audit-Note"); !strings.Contains(note, "42") {
		t.Fatalf("audit note: %q", note)
	}
	var call map[string]any
	_ = json.Unmarshal(rr.Body.Bytes(), &call)
	cres, _ := call["result"].(map[string]any)
	sc, _ := cres["structuredContent"].(map[string]any)
	if sc["sum"].(float64) != 42 {
		t.Fatalf("sum: %+v", sc)
	}
}

func TestOpenAPIInline(t *testing.T) {
	doc := openAPIDocument()
	if doc["openapi"] != "3.0.3" {
		t.Fatalf("openapi: %v", doc["openapi"])
	}
	paths, _ := doc["paths"].(map[string]any)
	if _, ok := paths["/api/add"]; !ok {
		t.Fatalf("missing /api/add path: %+v", paths)
	}
}
