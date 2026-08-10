package relay

import (
	"bytes"
	"encoding/json"
	"testing"
)

// numberOrString is the one bit of logic that would silently break the
// bulk getFiles() downloadUrl rewrite if it regressed - a naive
// float64->string conversion renders large IDs in scientific notation
// (e.g. "4.612979e+06"), which would build a broken proxy download URL.
func TestNumberOrStringPreservesLargeJSONNumbersExactly(t *testing.T) {
	var decoded map[string]any

	dec := json.NewDecoder(bytes.NewReader([]byte(`{"modId": 285109, "id": 4612979}`)))
	dec.UseNumber()
	if err := dec.Decode(&decoded); err != nil {
		t.Fatalf("failed to decode fixture: %v", err)
	}

	if got := numberOrString(decoded["modId"]); got != "285109" {
		t.Fatalf("expected modId %q, got %q", "285109", got)
	}
	if got := numberOrString(decoded["id"]); got != "4612979" {
		t.Fatalf("expected id %q, got %q", "4612979", got)
	}
}

func TestNumberOrStringHandlesStringsAndNil(t *testing.T) {
	if got := numberOrString("already-a-string"); got != "already-a-string" {
		t.Fatalf("expected passthrough of string value, got %q", got)
	}
	if got := numberOrString(nil); got != "" {
		t.Fatalf("expected empty string for nil, got %q", got)
	}
}
