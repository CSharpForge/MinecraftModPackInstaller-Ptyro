# Modpack Installer (Pterodactyl Blueprint extension)

A CurseForge modpack installer for Pterodactyl, built as a [Blueprint](https://blueprint.zip) extension (identifier: `modpackinstaller`). Adds a "Modpacks" tab to each server's page where a user can search/look up a CurseForge modpack, pick a version, and install it — the install job downloads the pack, resolves every mod via CurseForge's API, writes mods + config overrides to the server over Wings, then triggers a reinstall.

## Repo layout

This repo *is* the extension's `dashboard.components`/`admin`/`requests.app`/etc. source as bound in `conf.yml`. It gets synced into a real Pterodactyl panel's `.blueprint/dev/` directory and built with `blueprint -build` — it is not runnable/deployable on its own.

- `conf.yml` — Blueprint manifest, wires every path below into the panel.
- `admin/` — admin settings page (CurseForge API key, install history). `controller.php` defines `modpackinstallerExtensionController` + `modpackinstallerSettingsFormRequest` in one file (matches Blueprint's own template convention).
- `app/` — backend PHP. Gets symlinked by Blueprint into `app/BlueprintFramework/Extensions/modpackinstaller/` inside the panel, autoloaded under namespace `Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\*`.
  - `Services/CurseForgeClient.php` — thin CurseForge REST API wrapper (search, mod/file lookups, bulk file resolve, download).
  - `Support/ModpackManifest.php` — parses a modpack's `manifest.json` (minecraft version, mod loader, overrides folder, file IDs). Framework-free by design — this is the one class with a real standalone unit test suite.
  - `Jobs/InstallModpackJob.php` — the actual install pipeline (queued Laravel job): download pack zip → parse manifest → resolve mods via CurseForge → `DaemonFileRepository->putContent()` each mod + override file onto the server via Wings → `ReinstallServerService->handle()`.
  - `Http/Controllers/` — `SearchController` (search / by-ID lookup / file listing) and `InstallController` (start install, poll job status). Both live under the client API router.
  - `Http/Controllers/Concerns/ResolvesServer.php` — authorizes the resolved server via `Permission::ACTION_SETTINGS_REINSTALL`. Controller methods type-hint `Server $server` directly (not `string`) — Blueprint's client router *does* sit behind Pterodactyl's own `{server}` route-model-binding (confirmed empirically, see gotcha below), so Laravel resolves it before the controller runs.
  - `Models/ModpackInstallJob.php` — Eloquent model for the `modpack_install_jobs` table.
- `routers/client.php` — routes, mounted at `/api/client/extensions/modpackinstaller/*` (session/client-API-key authenticated, per Blueprint's router semantics).
- `components/` — the React/TS dashboard tab (`Components.yml` registers a `Navigation.Routes` entry of `Type: server`, which is what actually creates the visible "Modpacks" nav item — not just a bare route).
- `database/migrations/` — the `modpack_install_jobs` table.
- `tests/` — standalone PHPUnit suite, deliberately **not** part of the deployed extension (not referenced by `conf.yml`). See "Running tests" below.

## Deployment target

Dev/test panel: `192.168.0.250` (Pterodactyl + Wings, Blueprint framework installed, developer mode enabled). Pterodactyl lives at `/var/www/pterodactyl`.

Deploy loop:
1. `tar` up `admin app components database routers conf.yml` (leave out `tests/`, `composer.*`, `phpunit.xml` — Blueprint ignores stray files but no need to ship them), scp to the panel, extract into `/var/www/pterodactyl/.blueprint/dev/` (wipe everything there except the `.dist` symlink dir first).
2. Run `sudo blueprint -build` on the panel. This re-runs webpack for the whole panel frontend (~1–2 min) every time, even for PHP-only changes — that's Blueprint's own behavior, not something to optimize around.
3. Verify: `php -l` every installed `*.php` under `.blueprint/extensions/modpackinstaller/app/` and `app/Http/Controllers/Admin/Extensions/modpackinstaller/`, and `php artisan route:list | grep modpackinstaller` to confirm routes registered with the correct namespace.

## Known gotchas (already hit, already fixed — don't re-debug these)

- **`{appcontext}` placeholder is broken in this Blueprint version (`beta-2026-06`).** Its build-time `sed` substitution eats backslashes that look like sed case-conversion escapes (`\B`, `\E`), corrupting the generated namespace (e.g. `Extensions` → `xtensions`). Worked around by hardcoding the real namespace (`Pterodactyl\BlueprintFramework\Extensions\modpackinstaller`) directly in source instead of using the `{appcontext}` placeholder. If a future Blueprint upgrade fixes this, the hardcoded namespace still works fine — no need to revert.
- **Admin controller must pass `'blueprint' => $this->blueprint` in the view data.** Blueprint's own admin-page wrapper (injected around every extension's admin view) references `$blueprint->extensionMetadata(...)` for the "update available" banner; omitting this key causes an `Undefined variable $blueprint` 500 on `/admin/extensions/modpackinstaller`.
- **A stale `.blueprint/lock` file will silently hang the next `blueprint -build`/`-add`.** Happens if a previous Blueprint command was killed (e.g. a debug run cut off by a timeout) or exited via an early FATAL path that skips cleanup. Fix: `sudo blueprint -unlock` (or `rm -f /var/www/pterodactyl/.blueprint/lock`) before retrying.
- **CurseForge API keys can be scoped without `/v1/mods/search` access even when fully valid.** Confirmed on this deployment: the configured key gets a real `403` from CloudFront on `/v1/mods/search` specifically (regardless of query params/headers/source IP), while `/v1/games/{id}`, `/v1/mods/{id}`, `/v1/mods/{id}/files`, and `/v1/mods/files` (bulk resolve) all work fine with the same key. This is why the dashboard has a "paste a CurseForge project ID" fallback path alongside search — don't assume search always works.
- **DB access on this panel requires `-h 127.0.0.1`, not `mysql -u ... ` (implicit `localhost`).** The `pterodactyl` DB user's grant is host-scoped to `127.0.0.1`; connecting via the default local socket (`localhost`) gets `ERROR 1698 Access denied`.
- **The developer-mode flag is `settings` table row `blueprint::flags:is_developer`, PHP-`serialize()`d.** Set via `DB::table('settings')->updateOrInsert(['key'=>'blueprint::flags:is_developer'],['value'=>serialize(true)])` (e.g. through `php artisan tinker`, running as a user with a writable `$HOME` — `www-data`'s default home isn't writable, pass `HOME=/tmp` or similar). This is what `blueprint -h` reads to decide whether to show the "Developer" command section as enabled.
- **The admin sidebar's "Extensions" link is gated behind another flag, `blueprint::flags:show_in_sidebar`** (same `settings`-table/`serialize()` pattern as above). Off by default — without it, `/admin/extensions` still works, it's just not linked from the sidebar (only reachable by typing the URL). This flag is Blueprint-wide, not per-extension.
- **Blueprint's client router DOES sit behind Pterodactyl's own `{server}` route-model-binding** — don't type-hint controller params for it as `string`. A `string $server` parameter still "works" (no error) because `Illuminate\Database\Eloquent\Model` implements `__toString()` (returns `toJson()`), so PHP silently coerces the already-resolved `Server` object into its full JSON dump instead of erroring — which then fails any manual `Server::where('uuid', $that_json_blob)` lookup with a confusing 404. Type-hint the param as `Server $server` directly and skip the manual lookup entirely; only the authorization check is left to do (see `ResolvesServer::authorizeServer()`).

## Running tests

`tests/` is a fully standalone PHPUnit suite (own `composer.json`/`composer.lock`/`phpunit.xml`, framework-free where possible) — it does not depend on a live Pterodactyl checkout, since this production panel doesn't ship one (release artifacts strip `tests/`/`phpunit.xml`/dev deps).

```
composer install
vendor/bin/phpunit --testdox
```

- `tests/Unit/ModpackManifestTest.php` — pure logic, no framework bootstrap needed.
- `tests/Unit/CurseForgeClientTest.php` — uses Laravel's `Http::fake()`; bootstrapped via `tests/Unit/HttpFacadeTestCase.php`, which wires up just enough of the Illuminate container for the `Http` facade to work without pulling in full Laravel/Testbench.

Controllers/permissions/admin view rendering are **not** covered by this local suite — they're too tightly coupled to Pterodactyl's own models/policies/DB schema to fake credibly outside a real Pterodactyl app context, and this panel has no test scaffolding installed. If that changes (e.g. a dev checkout with `tests/TestCase.php` becomes available), that's the place to add feature tests for `InstallController`/`SearchController`/the admin controller.

## CurseForge API notes

- Modpacks are `classId=4471` under `gameId=432` (Minecraft) — see `CurseForgeClient::CLASS_ID_MODPACKS`.
- The base API is `https://api.curseforge.com/v1`, auth via `x-api-key` header.
- `manifest.json` (root of every exported modpack zip) has `minecraft.version`, `minecraft.modLoaders[]` (with an optional `primary` flag — don't just take index 0), `overrides` (folder name, defaults to `overrides`), and `files[]` (`{projectID, fileID}` pairs) — see `ModpackManifest::fromArray()` for the exact parsing rules.
