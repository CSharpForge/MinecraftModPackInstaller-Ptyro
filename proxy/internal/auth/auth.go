// Package auth checks the shared "app-identity" token every request must
// carry. This is NOT a real secret in the same sense as the CurseForge key
// itself - it just identifies "this request came from the Modpack Installer
// extension", the same tier of value as e.g. a launcher's embedded
// CurseForge key. Losing it means someone else can ride the proxy, not that
// any user data is exposed.
package auth

import (
	"net/http"
	"strings"
	"sync"
)

// TokenSet is an allowlist rather than a single value, so a rotation can run
// the old and new token concurrently during rollout before the old one is
// retired - installs that haven't picked up a new default yet keep working.
type TokenSet struct {
	mu     sync.RWMutex
	tokens map[string]struct{}
}

func NewTokenSet(tokens []string) *TokenSet {
	set := &TokenSet{tokens: make(map[string]struct{}, len(tokens))}
	set.Replace(tokens)
	return set
}

func (s *TokenSet) Replace(tokens []string) {
	m := make(map[string]struct{}, len(tokens))
	for _, t := range tokens {
		if t = strings.TrimSpace(t); t != "" {
			m[t] = struct{}{}
		}
	}

	s.mu.Lock()
	s.tokens = m
	s.mu.Unlock()
}

func (s *TokenSet) Valid(token string) bool {
	if token == "" {
		return false
	}

	s.mu.RLock()
	defer s.mu.RUnlock()

	_, ok := s.tokens[token]

	return ok
}

// Middleware rejects any request whose x-api-key header isn't a currently
// valid app-identity token - the same header name CurseForgeClient.php
// already sends today, just carrying a different kind of value now.
func Middleware(tokens *TokenSet, next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if !tokens.Valid(r.Header.Get("x-api-key")) {
			http.Error(w, `{"error":"invalid or missing app token"}`, http.StatusUnauthorized)

			return
		}

		next.ServeHTTP(w, r)
	})
}
