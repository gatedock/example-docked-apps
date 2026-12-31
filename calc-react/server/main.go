// Command calc-react serves the React Calculator Docked App
// (mounted ESM script module + POST /api/add + App Discovery).
package main

import (
	"encoding/json"
	"flag"
	"fmt"
	"log"
	"net/http"
	"os"
	"path/filepath"
	"strings"
)

func main() {
	addr := flag.String("listen", ":8091", "listen address")
	static := flag.String("static", "dist", "directory of built React assets")
	flag.Parse()

	abs, err := filepath.Abs(*static)
	if err != nil {
		log.Fatal(err)
	}
	if st, err := os.Stat(abs); err != nil || !st.IsDir() {
		log.Fatalf("static dir %s not found; build the React app first (npm run build)", abs)
	}

	app := &server{static: abs}
	mux := http.NewServeMux()
	mux.HandleFunc("/.well-known/gatedock/metadata.json", app.discovery)
	mux.HandleFunc("/api/add", app.add)
	mux.Handle("/", http.FileServer(http.Dir(abs)))

	log.Printf("React Calculator listening on %s (static %s)", *addr, abs)
	log.Fatal(http.ListenAndServe(*addr, mux))
}

type server struct {
	static string
}

func (s *server) discovery(w http.ResponseWriter, r *http.Request) {
	// Metadata fetch is the health check. Re-check the built UI bundle here
	// and return 503 if it is missing so GateDock marks the app down.
	if err := s.ready(); err != nil {
		writeErr(w, http.StatusServiceUnavailable, err.Error())
		return
	}
	// Default: same-origin Gateway path. For Vite HMR, set GATEDOCK_SCRIPT_MODULE
	// to an absolute URL (e.g. http://localhost:5174/src/gatedock-entry.tsx) so the
	// Console loads the module from the calc-react Vite server directly.
	scriptModule := strings.TrimSpace(os.Getenv("GATEDOCK_SCRIPT_MODULE"))
	if scriptModule == "" {
		scriptModule = "/ui/calc-react.js"
	}
	writeJSON(w, map[string]any{
		"discoveryVersion":    "0.6",
		"name":                "React Calculator",
		"version":             "0.1.0",
		"defaultUIMode":       "mounted",
		"defaultScriptModule": scriptModule,
		"packages":            map[string]string{"go": "1.22", "react": "19.0.0"},
		"navigation": []map[string]any{
			{
				"category": "Calculators",
				"label":    "React Calculator",
				"path":     "/",
				"uiMode":   "mounted",
				"order":    10,
				"icon":     "calculator",
			},
		},
		"permissions": []map[string]string{
			{"path": "/Routes/{app-id}", "label": "Calculator"},
			{"path": "/Routes/{app-id}/ui/calc-react.js", "label": "Calculator UI bundle"},
			{"path": "/Routes/{app-id}/api/add", "label": "Add"},
		},
		"roles": []map[string]any{
			{
				"slug": "user",
				"name": "Calculator User",
				"permissions": []string{
					"/Routes/{app-id}",
					"/Routes/{app-id}/ui/calc-react.js",
					"/Routes/{app-id}/api/add",
				},
			},
		},
	})
}

func (s *server) ready() error {
	bundle := filepath.Join(s.static, "ui", "calc-react.js")
	if st, err := os.Stat(bundle); err != nil || st.IsDir() {
		return fmt.Errorf("UI bundle %s is not available", bundle)
	}
	return nil
}

func (s *server) add(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		http.Error(w, "method not allowed", http.StatusMethodNotAllowed)
		return
	}
	var body struct {
		A *float64 `json:"a"`
		B *float64 `json:"b"`
	}
	if err := json.NewDecoder(r.Body).Decode(&body); err != nil || body.A == nil || body.B == nil {
		writeErr(w, http.StatusBadRequest, "a and b must be numbers")
		return
	}
	sum := *body.A + *body.B
	user := r.Header.Get("X-GateDock-User")
	w.Header().Set("X-GateDock-Audit-Note", fmt.Sprintf("added %g + %g = %g", *body.A, *body.B, sum))
	writeJSON(w, map[string]any{
		"a": *body.A, "b": *body.B, "sum": sum, "user": user,
	})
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
