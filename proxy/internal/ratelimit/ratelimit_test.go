package ratelimit

import (
	"testing"
	"time"
)

func TestAllowsUpToPerIPLimit(t *testing.T) {
	l := New(2, time.Minute, 100, time.Minute)

	if !l.Allow("1.2.3.4") {
		t.Fatal("expected first request to be allowed")
	}
	if !l.Allow("1.2.3.4") {
		t.Fatal("expected second request to be allowed")
	}
	if l.Allow("1.2.3.4") {
		t.Fatal("expected third request to be rejected (per-IP limit is 2)")
	}
}

func TestDifferentIPsHaveIndependentBudgets(t *testing.T) {
	l := New(1, time.Minute, 100, time.Minute)

	if !l.Allow("1.1.1.1") {
		t.Fatal("expected first IP's first request to be allowed")
	}
	if !l.Allow("2.2.2.2") {
		t.Fatal("expected second IP's first request to be allowed even though the first IP is now at its limit")
	}
}

func TestGlobalLimitAppliesAcrossIPs(t *testing.T) {
	l := New(100, time.Minute, 2, time.Minute)

	if !l.Allow("1.1.1.1") {
		t.Fatal("expected first request to be allowed")
	}
	if !l.Allow("2.2.2.2") {
		t.Fatal("expected second request (different IP) to be allowed")
	}
	if l.Allow("3.3.3.3") {
		t.Fatal("expected third request to be rejected (global limit is 2)")
	}
}

func TestWindowExpiryFreesUpBudget(t *testing.T) {
	l := New(1, 10*time.Millisecond, 100, time.Minute)

	if !l.Allow("1.2.3.4") {
		t.Fatal("expected first request to be allowed")
	}
	if l.Allow("1.2.3.4") {
		t.Fatal("expected immediate second request to be rejected")
	}

	time.Sleep(20 * time.Millisecond)

	if !l.Allow("1.2.3.4") {
		t.Fatal("expected request to be allowed again once the window elapsed")
	}
}
