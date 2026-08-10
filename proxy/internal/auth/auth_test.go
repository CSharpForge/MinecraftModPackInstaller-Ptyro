package auth

import "testing"

func TestValidRejectsEmptyToken(t *testing.T) {
	set := NewTokenSet([]string{"real-token"})

	if set.Valid("") {
		t.Fatal("expected empty token to be rejected")
	}
}

func TestValidAcceptsKnownToken(t *testing.T) {
	set := NewTokenSet([]string{"real-token"})

	if !set.Valid("real-token") {
		t.Fatal("expected known token to be accepted")
	}
}

func TestValidRejectsUnknownToken(t *testing.T) {
	set := NewTokenSet([]string{"real-token"})

	if set.Valid("wrong-token") {
		t.Fatal("expected unknown token to be rejected")
	}
}

func TestNewTokenSetIgnoresBlankEntries(t *testing.T) {
	set := NewTokenSet([]string{"", "  ", "real-token", ""})

	if set.Valid("") {
		t.Fatal("expected blank entries to never validate")
	}
	if !set.Valid("real-token") {
		t.Fatal("expected the one real token among blanks to still validate")
	}
}

func TestReplaceSupportsRotation(t *testing.T) {
	set := NewTokenSet([]string{"old-token"})

	set.Replace([]string{"old-token", "new-token"})
	if !set.Valid("old-token") || !set.Valid("new-token") {
		t.Fatal("expected both old and new tokens to validate during a rotation window")
	}

	set.Replace([]string{"new-token"})
	if set.Valid("old-token") {
		t.Fatal("expected old token to stop validating once retired")
	}
	if !set.Valid("new-token") {
		t.Fatal("expected new token to keep validating after retirement of the old one")
	}
}
