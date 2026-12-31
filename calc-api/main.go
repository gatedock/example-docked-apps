// Command calc-api is an api-only Calculator Docked App.
package main

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"flag"
	"fmt"
	"log"
	"net/http"
	"strconv"
	"strings"
)

func main() {
	addr := flag.String("listen", ":8093", "listen address")
	flag.Parse()

	app := &API{}
	mux := http.NewServeMux()
	mux.HandleFunc("/.well-known/gatedock/metadata.json", app.discovery)
	mux.HandleFunc("/mcp", app.mcp)
	mux.HandleFunc("/api/add", app.add)

	log.Printf("API Calculator listening on %s", *addr)
	log.Fatal(http.ListenAndServe(*addr, mux))
}

// API is the headless calculator Docked App.
type API struct{}

func (a *API) discovery(w http.ResponseWriter, r *http.Request) {
	// GateDock treats this metadata fetch as the health check: 2xx or 304 is
	// healthy, anything else is down. Run lightweight dependency checks here
	// and return 503 when the app cannot serve traffic. This demo has no
	// database or upstreams, so there is nothing to probe.
	if err := a.ready(); err != nil {
		writeErr(w, http.StatusServiceUnavailable, err.Error())
		return
	}
	writeMetadata(w, r, map[string]any{
		"discoveryVersion": "0.6",
		"name":             "API Calculator",
		"version":          "0.1.0",
		"defaultUIMode":    "api-only",
		"packages":         map[string]string{"go": "1.22"},
		"permissions": []map[string]string{
			{"path": "/Routes/{app-id}/api/add", "label": "Add"},
			{"path": "/Routes/{app-id}/mcp", "label": "MCP"},
		},
		"openapi": openAPIDocument(),
		"mcp_url": "/mcp",
		"roles": []map[string]any{
			{
				"slug": "user",
				"name": "Calculator API User",
				"permissions": []string{
					"/Routes/{app-id}/api/add",
					"/Routes/{app-id}/mcp",
				},
			},
		},
	})
}

// ready is the hook for dependency checks. Return an error to make GateDock
// mark this app down.
func (a *API) ready() error {
	return nil
}

func openAPIDocument() map[string]any {
	return map[string]any{
		"openapi": "3.0.3",
		"info": map[string]any{
			"title":   "API Calculator",
			"version": "0.1.0",
			"description": "Headless calculator Docked App. Call through GateDock at /apps/<instance>/api/add " +
				"with a session cookie or Bearer PAT.",
		},
		"servers": []map[string]any{
			{"url": "/", "description": "Docked App origin (GateDock rewrites to /apps/<id>)"},
		},
		"paths": map[string]any{
			"/api/add": map[string]any{
				"get": map[string]any{
					"operationId": "addGet",
					"summary":     "Add two numbers (query)",
					"parameters": []map[string]any{
						{"name": "a", "in": "query", "required": true, "schema": map[string]any{"type": "number"}},
						{"name": "b", "in": "query", "required": true, "schema": map[string]any{"type": "number"}},
					},
					"responses": map[string]any{
						"200": map[string]any{
							"description": "Sum",
							"content": map[string]any{
								"application/json": map[string]any{
									"schema": map[string]any{
										"type": "object",
										"properties": map[string]any{
											"a": map[string]any{"type": "number"}, "b": map[string]any{"type": "number"}, "sum": map[string]any{"type": "number"},
											"user": map[string]any{"type": "string"}, "auth_type": map[string]any{"type": "string"},
										},
									},
								},
							},
						},
					},
				},
				"post": map[string]any{
					"operationId": "addPost",
					"summary":     "Add two numbers (JSON body)",
					"requestBody": map[string]any{
						"required": true,
						"content": map[string]any{
							"application/json": map[string]any{
								"schema": map[string]any{
									"type":     "object",
									"required": []string{"a", "b"},
									"properties": map[string]any{
										"a": map[string]any{"type": "number"},
										"b": map[string]any{"type": "number"},
									},
								},
							},
						},
					},
					"responses": map[string]any{
						"200": map[string]any{
							"description": "Sum",
							"content": map[string]any{
								"application/json": map[string]any{
									"schema": map[string]any{
										"type": "object",
										"properties": map[string]any{
											"a": map[string]any{"type": "number"}, "b": map[string]any{"type": "number"}, "sum": map[string]any{"type": "number"},
										},
									},
								},
							},
						},
					},
				},
			},
		},
	}
}

// mcp is a minimal Streamable HTTP MCP endpoint exposing the add tool.
func (a *API) mcp(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		http.Error(w, "method not allowed", http.StatusMethodNotAllowed)
		return
	}
	var msg struct {
		JSONRPC string          `json:"jsonrpc"`
		ID      json.RawMessage `json:"id"`
		Method  string          `json:"method"`
		Params  json.RawMessage `json:"params"`
	}
	if err := json.NewDecoder(r.Body).Decode(&msg); err != nil || msg.Method == "" {
		writeMCPError(w, nil, -32700, "parse error")
		return
	}
	if msg.ID == nil && strings.HasPrefix(msg.Method, "notifications/") {
		w.WriteHeader(http.StatusAccepted)
		return
	}
	switch msg.Method {
	case "initialize":
		writeMCPResult(w, msg.ID, map[string]any{
			"protocolVersion": "2025-11-25",
			"capabilities":    map[string]any{"tools": map[string]any{}},
			"serverInfo":      map[string]any{"name": "calc-api", "version": "0.1.0"},
		})
	case "ping":
		writeMCPResult(w, msg.ID, map[string]any{})
	case "tools/list":
		writeMCPResult(w, msg.ID, map[string]any{
			"tools": []map[string]any{
				{
					"name":        "add",
					"description": "Add two numbers",
					"inputSchema": map[string]any{
						"type":     "object",
						"required": []string{"a", "b"},
						"properties": map[string]any{
							"a": map[string]any{"type": "number"},
							"b": map[string]any{"type": "number"},
						},
					},
					"_meta": map[string]any{
						"gatedock": map[string]any{"path": "/api/add"},
					},
				},
			},
		})
	case "tools/call":
		var params struct {
			Name      string `json:"name"`
			Arguments struct {
				A *float64 `json:"a"`
				B *float64 `json:"b"`
			} `json:"arguments"`
		}
		if err := json.Unmarshal(msg.Params, &params); err != nil || params.Name != "add" {
			writeMCPError(w, msg.ID, -32602, "invalid params")
			return
		}
		if params.Arguments.A == nil || params.Arguments.B == nil {
			writeMCPError(w, msg.ID, -32602, "a and b required")
			return
		}
		av, bv := *params.Arguments.A, *params.Arguments.B
		sum := av + bv
		user := r.Header.Get("X-GateDock-User")
		w.Header().Set("X-GateDock-Audit-Note", fmt.Sprintf("mcp add %g + %g = %g", av, bv, sum))
		writeMCPResult(w, msg.ID, map[string]any{
			"content": []any{
				map[string]any{"type": "text", "text": fmt.Sprintf("%g", sum)},
			},
			"structuredContent": map[string]any{
				"a": av, "b": bv, "sum": sum, "user": user,
			},
		})
	default:
		writeMCPError(w, msg.ID, -32601, "method not found")
	}
}

func writeMCPResult(w http.ResponseWriter, id json.RawMessage, result any) {
	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(map[string]any{
		"jsonrpc": "2.0",
		"id":      rawOrNull(id),
		"result":  result,
	})
}

func writeMCPError(w http.ResponseWriter, id json.RawMessage, code int, message string) {
	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(map[string]any{
		"jsonrpc": "2.0",
		"id":      rawOrNull(id),
		"error":   map[string]any{"code": code, "message": message},
	})
}

func rawOrNull(id json.RawMessage) any {
	if len(id) == 0 {
		return nil
	}
	return json.RawMessage(id)
}

func (a *API) add(w http.ResponseWriter, r *http.Request) {
	var av, bv float64
	var err error
	switch r.Method {
	case http.MethodGet:
		av, err = strconv.ParseFloat(r.URL.Query().Get("a"), 64)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "a must be a number")
			return
		}
		bv, err = strconv.ParseFloat(r.URL.Query().Get("b"), 64)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "b must be a number")
			return
		}
	case http.MethodPost:
		var body struct {
			A *float64 `json:"a"`
			B *float64 `json:"b"`
		}
		if err := json.NewDecoder(r.Body).Decode(&body); err != nil || body.A == nil || body.B == nil {
			writeErr(w, http.StatusBadRequest, "a and b must be numbers")
			return
		}
		av, bv = *body.A, *body.B
	default:
		http.Error(w, "method not allowed", http.StatusMethodNotAllowed)
		return
	}

	sum := av + bv
	user := r.Header.Get("X-GateDock-User")
	authType := "header"
	if r.Header.Get("X-GateDock-Assertion") != "" {
		authType = "assertion"
	}
	w.Header().Set("X-GateDock-Audit-Note", fmt.Sprintf("added %g + %g = %g", av, bv, sum))
	writeJSON(w, map[string]any{
		"a": av, "b": bv, "sum": sum,
		"user": user, "auth_type": authType,
	})
}

// writeMetadata serves the Docking Protocol document with an ETag so GateDock
// can poll cheaply: If-None-Match that matches returns 304, which still counts
// as healthy. Health checks must run before this helper.
func writeMetadata(w http.ResponseWriter, r *http.Request, v any) {
	body, err := json.Marshal(v)
	if err != nil {
		writeErr(w, http.StatusInternalServerError, "metadata encode failed")
		return
	}
	body = append(body, '\n')
	sum := sha256.Sum256(body)
	etag := `"` + hex.EncodeToString(sum[:8]) + `"`
	w.Header().Set("ETag", etag)
	w.Header().Set("Cache-Control", "no-cache")
	if etagMatches(r.Header.Get("If-None-Match"), etag) {
		w.WriteHeader(http.StatusNotModified)
		return
	}
	w.Header().Set("Content-Type", "application/json")
	_, _ = w.Write(body)
}

func etagMatches(header, etag string) bool {
	for _, part := range strings.Split(header, ",") {
		part = strings.TrimSpace(part)
		if part == "*" || part == etag {
			return true
		}
	}
	return false
}

func writeJSON(w http.ResponseWriter, v any) {
	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(v)
}

func writeErr(w http.ResponseWriter, status int, msg string) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(map[string]string{"error": msg})
}
