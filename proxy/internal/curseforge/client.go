// Package curseforge is the ONLY place in this proxy that talks to the real
// CurseForge API/CDN. The real API key lives here and nowhere else - every
// other package deals only in the proxy's own shared app-identity tokens.
package curseforge

import (
	"context"
	"io"
	"net/http"
	"net/url"
	"time"
)

// BaseURL is real CurseForge's metadata API - never the proxy's own address.
const BaseURL = "https://api.curseforge.com/v1"

type Client struct {
	APIKey string

	// Metadata is used for JSON API calls (search, lookups) - short timeout,
	// these are small fast requests.
	Metadata *http.Client

	// Download is used for actual CDN file transfers - a much longer
	// timeout, since a full modpack zip over a slow connection can take a
	// while, and this must never share the metadata client's short timeout.
	Download *http.Client
}

func New(apiKey string) *Client {
	return &Client{
		APIKey:   apiKey,
		Metadata: &http.Client{Timeout: 20 * time.Second},
		Download: &http.Client{Timeout: 10 * time.Minute},
	}
}

// Do performs a metadata request against real CurseForge, passing method,
// path (relative to BaseURL), query params, and an optional request body
// straight through - the caller decides whether to relay the response
// verbatim or parse it to rewrite a downloadUrl field.
func (c *Client) Do(ctx context.Context, method, path string, query url.Values, body io.Reader) (*http.Response, error) {
	target := BaseURL + path
	if len(query) > 0 {
		target += "?" + query.Encode()
	}

	req, err := http.NewRequestWithContext(ctx, method, target, body)
	if err != nil {
		return nil, err
	}

	req.Header.Set("x-api-key", c.APIKey)
	req.Header.Set("Accept", "application/json")
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}

	return c.Metadata.Do(req)
}

// DownloadFile fetches a real CurseForge CDN URL with the required
// authentication header attached (mandatory since CurseForge's mid-2026 CDN
// auth rollout) and returns the raw response for the caller to stream from.
func (c *Client) DownloadFile(ctx context.Context, cdnURL string) (*http.Response, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, cdnURL, nil)
	if err != nil {
		return nil, err
	}

	req.Header.Set("x-api-key", c.APIKey)

	return c.Download.Do(req)
}
