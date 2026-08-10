// Command proxyd is the CurseForge proxy for the mcmodpack Blueprint
// extension. It holds the one real CurseForge API key server-side and
// exposes a 1:1 mirror of CurseForge's own REST API (see
// internal/relay/handlers.go) so CurseForgeClient.php can be pointed at it
// with zero behavioral changes beyond a different base URL and a
// non-secret shared token.
package main

import (
	"log"
	"net"
	"net/http"
	"os"
	"strings"
	"time"

	"github.com/ptyro/mcmodpack-proxy/internal/auth"
	"github.com/ptyro/mcmodpack-proxy/internal/curseforge"
	"github.com/ptyro/mcmodpack-proxy/internal/ratelimit"
	"github.com/ptyro/mcmodpack-proxy/internal/relay"
)

func main() {
	apiKey := requireEnv("CURSEFORGE_API_KEY")
	tokensRaw := requireEnv("APP_TOKENS")
	publicBase := strings.TrimRight(requireEnv("PUBLIC_BASE_URL"), "/")
	listenAddr := envOr("LISTEN_ADDR", ":8090")

	cf := curseforge.New(apiKey)
	tokens := auth.NewTokenSet(strings.Split(tokensRaw, ","))

	// v1 defaults - deliberately conservative, meant to be tuned once real
	// traffic patterns are observed (see the "Known limitations" note in
	// proxy/README.md). 60 req/min/IP is generous for one Pterodactyl
	// panel's normal usage; 600 req/min global keeps the shared real
	// CurseForge key well under typical API tier limits even with many
	// panels installed at once.
	limiter := ratelimit.New(60, time.Minute, 600, time.Minute)
	limiter.StartJanitor(10 * time.Minute)

	h := &relay.Handler{CF: cf, PublicBase: publicBase}

	v1Mux := http.NewServeMux()
	v1Mux.HandleFunc("GET /v1/mods/search", h.Search)
	v1Mux.HandleFunc("GET /v1/mods/{modId}", h.GetMod)
	v1Mux.HandleFunc("GET /v1/mods/{modId}/files", h.GetModFiles)
	v1Mux.HandleFunc("GET /v1/mods/{modId}/files/{fileId}", h.GetFile)
	v1Mux.HandleFunc("GET /v1/mods/{modId}/files/{fileId}/changelog", h.Changelog)
	v1Mux.HandleFunc("GET /v1/mods/{modId}/files/{fileId}/download", h.Download)
	v1Mux.HandleFunc("POST /v1/mods/files", h.GetFiles)

	protectedV1 := logRequests(rateLimited(limiter, auth.Middleware(tokens, v1Mux)))

	mux := http.NewServeMux()
	mux.HandleFunc("GET /healthz", func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusOK)
		w.Write([]byte("ok"))
	})
	mux.Handle("/v1/", protectedV1)

	server := &http.Server{
		Addr:              listenAddr,
		Handler:           mux,
		ReadHeaderTimeout: 10 * time.Second,
	}

	log.Printf("mcmodpack CurseForge proxy listening on %s (public base %s)", listenAddr, publicBase)
	log.Fatal(server.ListenAndServe())
}

func rateLimited(l *ratelimit.Limiter, next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if !l.Allow(clientIP(r)) {
			http.Error(w, `{"error":"rate limit exceeded, try again shortly"}`, http.StatusTooManyRequests)

			return
		}

		next.ServeHTTP(w, r)
	})
}

func logRequests(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		start := time.Now()
		sw := &statusWriter{ResponseWriter: w, status: http.StatusOK}

		next.ServeHTTP(sw, r)

		log.Printf("%s %s %s -> %d (%s)", clientIP(r), r.Method, r.URL.Path, sw.status, time.Since(start))
	})
}

type statusWriter struct {
	http.ResponseWriter
	status int
}

func (w *statusWriter) WriteHeader(status int) {
	w.status = status
	w.ResponseWriter.WriteHeader(status)
}

// clientIP trusts X-Forwarded-For, since this proxy is always meant to sit
// behind a reverse proxy on the public domain (see proxy/README.md) - it is
// never meant to be reachable directly.
func clientIP(r *http.Request) string {
	if xff := r.Header.Get("X-Forwarded-For"); xff != "" {
		if parts := strings.Split(xff, ","); len(parts) > 0 {
			return strings.TrimSpace(parts[0])
		}
	}

	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return r.RemoteAddr
	}

	return host
}

func requireEnv(key string) string {
	v := os.Getenv(key)
	if v == "" {
		log.Fatalf("missing required environment variable %s", key)
	}

	return v
}

func envOr(key, fallback string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}

	return fallback
}
