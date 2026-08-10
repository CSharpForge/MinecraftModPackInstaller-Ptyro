// Package ratelimit is a deliberately simple, dependency-free, in-memory
// sliding-window limiter. v1 scope only: this protects the one shared real
// CurseForge key from being exhausted by a single abusive install (per-IP
// bucket) or by aggregate traffic across every install at once (global
// bucket) - it is not meant to be precise or distributed. Dashboards/alerts
// on top of this are explicitly future scope, not v1.
package ratelimit

import (
	"sync"
	"time"
)

type Limiter struct {
	mu sync.Mutex

	perIP       map[string][]time.Time
	perIPLimit  int
	perIPWindow time.Duration

	global       []time.Time
	globalLimit  int
	globalWindow time.Duration
}

func New(perIPLimit int, perIPWindow time.Duration, globalLimit int, globalWindow time.Duration) *Limiter {
	return &Limiter{
		perIP:        make(map[string][]time.Time),
		perIPLimit:   perIPLimit,
		perIPWindow:  perIPWindow,
		globalLimit:  globalLimit,
		globalWindow: globalWindow,
	}
}

// Allow records one request attempt for ip and reports whether it's within
// both the per-IP and global budgets.
func (l *Limiter) Allow(ip string) bool {
	now := time.Now()

	l.mu.Lock()
	defer l.mu.Unlock()

	l.global = prune(l.global, now, l.globalWindow)
	if len(l.global) >= l.globalLimit {
		return false
	}

	entries := prune(l.perIP[ip], now, l.perIPWindow)
	if len(entries) >= l.perIPLimit {
		l.perIP[ip] = entries

		return false
	}

	l.perIP[ip] = append(entries, now)
	l.global = append(l.global, now)

	return true
}

// StartJanitor periodically drops per-IP entries with no recent activity,
// so the map doesn't grow unbounded over a long-running process as new
// IPs show up over time.
func (l *Limiter) StartJanitor(interval time.Duration) {
	go func() {
		for range time.Tick(interval) {
			now := time.Now()

			l.mu.Lock()
			for ip, entries := range l.perIP {
				pruned := prune(entries, now, l.perIPWindow)
				if len(pruned) == 0 {
					delete(l.perIP, ip)
				} else {
					l.perIP[ip] = pruned
				}
			}
			l.mu.Unlock()
		}
	}()
}

func prune(entries []time.Time, now time.Time, window time.Duration) []time.Time {
	cutoff := now.Add(-window)

	i := 0
	for i < len(entries) && entries[i].Before(cutoff) {
		i++
	}

	return entries[i:]
}
