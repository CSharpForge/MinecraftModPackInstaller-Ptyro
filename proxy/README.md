# mcmodpack CurseForge proxy

Standalone Go service that holds the one real CurseForge API key server-side
so the `mcmodpack` Blueprint extension can search/install CurseForge
modpacks with zero per-install setup. See the "CurseForge proxy" note in the
repo root's `CLAUDE.md` for the full architecture rationale - this file is
just the operational how-to.

**Not part of the packaged extension.** `mcmodpack.blueprint` only bundles
`admin app components database routers conf.yml` (see the root CLAUDE.md's
packaging section) - this directory is a separate service you run yourself,
not something an installer's panel ever receives.

## What it does

Mirrors real CurseForge's REST API 1:1 (`/v1/mods/search`, `/v1/mods/{id}`,
`/v1/mods/{id}/files`, `/v1/mods/{id}/files/{fileId}`,
`/v1/mods/{id}/files/{fileId}/changelog`, `POST /v1/mods/files`), with one
deliberate change: every file object's `downloadUrl` is rewritten to a new
`/v1/mods/{modId}/files/{fileId}/download` endpoint on this proxy. Hitting
that endpoint makes the proxy re-resolve the real file and stream the real
CDN bytes back, attaching the real key to the upstream request itself -
this is required because CurseForge's CDN now mandates the API key on
direct file downloads too, not just the metadata API.

`CurseForgeClient.php` in the main repo talks to this proxy by default
(`app/Services/ModpackSourceFactory.php`), sending a shared, low-value
"app-identity" token as `x-api-key` instead of the real CurseForge key -
losing that token means someone else can ride the proxy, not that any real
secret leaks.

## Known limitations (v1, by design)

- **Bandwidth relay, not just metadata.** Every mod jar / modpack zip any
  installer downloads flows through this process. Size accordingly.
- **Single point of failure.** If this is down, CurseForge search/install
  is down for every panel using the default (non-override) path. The admin
  settings page's CurseForge API key field is the escape hatch for anyone
  who wants to bypass this entirely.
- **In-memory rate limiting only**, reset on restart, not shared across
  multiple replicas. Fine for a single instance on one host; would need a
  real store (Redis etc.) before running more than one instance.
- **No metrics/alerting**, just stdout request logs and `/healthz`. Wire up
  log shipping/monitoring on the host side if you want more.

## Running it

```
cp .env.example .env   # fill in CURSEFORGE_API_KEY, APP_TOKENS, PUBLIC_BASE_URL
docker compose up -d --build
```

Binds to `127.0.0.1:8090` only - this must sit behind a reverse proxy
terminating TLS on a public domain/subdomain (the same pattern already used
for `visualizedsorting.com` fronting the dev panel - see the root
CLAUDE.md's "Deployment target" section). Confirm what fronts that domain
today before setting up the new one, so this follows the same pattern.

## Rotating the app-identity token

1. Add the new token to `APP_TOKENS` alongside the old one (comma-separated),
   restart.
2. Update `ModpackSourceFactory::DEFAULT_PROXY_TOKEN` in the main repo to
   the new token and redeploy the extension (or set
   `config:curseforge_proxy_token` via `dbSet`/tinker on already-installed
   panels without waiting for a redeploy).
3. Once confident every install has picked it up, drop the old token from
   `APP_TOKENS` and restart again.

## Local development

No local Go toolchain was available in the environment this was originally
written in, so this has not yet been built/run/tested - do that first on
whatever machine ends up hosting it:

```
go build ./...
go vet ./...
```
