# Modpack Installer (Pterodactyl Blueprint extension)

A CurseForge modpack installer for Pterodactyl, built as a [Blueprint](https://blueprint.zip) extension (identifier: `modpackinstaller`). Adds a "Modpacks" tab to each server's page where a user can search/look up a CurseForge modpack, pick a version, preview/exclude specific mods, and install it — the install job downloads the pack, resolves every mod via CurseForge's API, writes mods + config overrides to the server over Wings (backing up whatever it overwrites first), then triggers a reinstall. Installed packs can be updated in place, uninstalled (fully restoring pre-install state), or rolled back to any earlier completed install/update for that server.

## Architecture: the file-tracking ledger and state-pointer model

The original version of this extension only supported one-shot fresh installs and kept no record of what a job actually wrote. Update/uninstall/rollback all depend on two things added on top of that:

- **`ModpackInstallJobFile`** (table `modpack_install_job_files`) — one row per file a job wrote or deleted (`mods/{fileName}` or an override's relative path), recording whether the path existed before, and a local backup of its prior content if so (`storage/app/modpackinstaller/backups/{job_id}/...`, capped by `config:backup_max_file_size_mb`, default 25MB — bigger files are skipped-with-warning, not chunked). All reads/writes go through `Services/FileBackupService.php`, which is what populates this table; never call `DaemonFileRepository->putContent()`/`deleteFiles()` directly in a job.
- **`ModpackInstallState`** (table `modpack_install_states`, one row per server) — `current_job_id` points at whichever job reflects what's currently installed. It only ever advances when a job reaches `STATUS_COMPLETED` (see the end of `InstallModpackJob`/`UninstallModpackJob`/`RollbackModpackJob::handle()`) — a failed operation never moves it, so it's always trustworthy. Every job also stores `previous_job_id` = whatever `current_job_id` was at job *creation* time.
- **Uninstall/rollback** (`Jobs/UninstallModpackJob.php`, `Jobs/RollbackModpackJob.php`) walk `state.current_job_id → job.previous_job_id → ...` backwards, undoing each job's `ModpackInstallJobFile` rows via `Services/JobUndoExecutor.php` (decision logic lives in the framework-free `Support/UndoActionResolver.php`: delete what was newly created, restore what was overwritten/removed from its backup, or skip-with-reason if no backup exists). Uninstall walks all the way to `null`; rollback stops at a specific `target_job_id`. Uninstall deliberately does **not** trigger `ReinstallServerService` afterward (going back to "nothing installed" shouldn't force a reinstall pass); rollback does, same as install/update.
- **Update** (`job_type=update`, same `InstallModpackJob` handler) diffs the new resolved mod-jar filename set against the previous job's tracked `mod`+`write` records (`Support/ModFileSetDiffer.php`, exact-path comparison) and removes anything stale via the same backup-then-delete path, *before* writing the new set. Only mods are diffed this way — overrides are always re-applied idempotently on update, not diffed/removed.
- **Mod exclusion** needs the real per-mod file list, which isn't known until the pack zip is downloaded — rather than a pause/resume install job, `Jobs/PreviewModpackJob.php` does a second, throwaway download+manifest-read+CurseForge-resolve (`job_type=preview`) so the dashboard can show a checklist before the real install fires with `excluded_file_ids`. This means every install is preceded by two downloads of the same zip — a deliberate, bounded tradeoff, not an oversight.

## Git workflow

Commit and push after every change — not just at milestones. Each logical change (a feature, a fix, a doc update) gets its own commit with a descriptive message, pushed to `origin` right away rather than batched with unrelated changes.

## Repo layout

This repo *is* the extension's `dashboard.components`/`admin`/`requests.app`/etc. source as bound in `conf.yml`. It gets synced into a real Pterodactyl panel's `.blueprint/dev/` directory and built with `blueprint -build` — it is not runnable/deployable on its own.

- `conf.yml` — Blueprint manifest, wires every path below into the panel. `data.console` is left blank on purpose — see the console-command gotcha below.
- `admin/` — admin settings page (CurseForge API key, install history). `controller.php` defines `modpackinstallerExtensionController` + `modpackinstallerSettingsFormRequest` in one file (matches Blueprint's own template convention).
- `app/` — backend PHP. Gets symlinked by Blueprint into `app/BlueprintFramework/Extensions/modpackinstaller/` inside the panel, autoloaded under namespace `Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\*`.
  - `Services/CurseForgeClient.php` — thin CurseForge REST API wrapper (search, mod/file lookups, bulk file resolve, download), with `retry()`-based backoff on connection errors/429/5xx (never on 4xx).
  - `Services/FileBackupService.php` — the only place that should call `DaemonFileRepository->putContent()`/`deleteFiles()` for modpack-managed files; reads-and-backs-up before every write/delete and records a `ModpackInstallJobFile` row. See the DaemonFileRepository gotcha below — its exact "not found" failure shape is unverified from source.
  - `Services/JobUndoExecutor.php` — replays one job's `ModpackInstallJobFile` rows in reverse to undo it, per `Support/UndoActionResolver.php`'s decision table.
  - `Support/ModpackManifest.php` — parses a modpack's `manifest.json` (minecraft version, mod loader, overrides folder, file IDs, and per-entry `{projectId, fileId}` pairs for exclusion). Framework-free by design.
  - `Support/ModFileSetDiffer.php`, `Support/UndoActionResolver.php` — framework-free pure logic (diffing stale mod paths, deciding delete/restore/skip for undo) kept separate specifically so they're unit-testable without booting Pterodactyl/Laravel.
  - `Jobs/InstallModpackJob.php` — the install/update pipeline (queued Laravel job): download pack zip → parse manifest → filter excluded mods → resolve via CurseForge → (if `job_type=update`) remove stale mods → `FileBackupService` writes each mod + override → `ReinstallServerService->handle()`. Per-file failures are logged and skipped (`has_file_errors`), not fatal to the whole job; only pipeline-wide failures (can't download/parse) are.
  - `Jobs/PreviewModpackJob.php`, `Jobs/UninstallModpackJob.php`, `Jobs/RollbackModpackJob.php` — see Architecture above.
  - `Jobs/CleanupModpackBackupsJob.php` + `Console/Commands/CleanupModpackBackups.php` — flat age-based sweep (default 30 days) of `storage/app/modpackinstaller/backups/`, not reference-counted/DAG-aware. The job is dispatched opportunistically from `InstallController::store()`; the console command is the same logic for manual/cron use once/if the `data.console` hook is confirmed to work (see gotcha).
  - `Http/Controllers/` — `SearchController` (search / by-ID lookup / file listing) and `InstallController` (store/preview/uninstall/rollback/status/latest/history). Both live under the client API router.
  - `Http/Controllers/Concerns/ResolvesServer.php` — authorizes the resolved server via `Permission::ACTION_SETTINGS_REINSTALL`. Controller methods type-hint `Server $server` directly (not `string`) — Blueprint's client router *does* sit behind Pterodactyl's own `{server}` route-model-binding (confirmed empirically, see gotcha below), so Laravel resolves it before the controller runs.
  - `Models/ModpackInstallJob.php`, `Models/ModpackInstallJobFile.php`, `Models/ModpackInstallState.php` — Eloquent models; see Architecture above.
- `routers/client.php` — routes, mounted at `/api/client/extensions/modpackinstaller/*` (session/client-API-key authenticated, per Blueprint's router semantics). Note the ordering: literal-path routes (`/install/preview`, `/install/history`, `/install/latest`, ...) are registered before the `/install/{jobId}` wildcard, otherwise Laravel would try to route e.g. `/install/history` into `status(int $jobId)` and blow up on the type coercion.
- `components/` — the React/TS dashboard tab (`Components.yml` registers a `Navigation.Routes` entry of `Type: server`, which is what actually creates the visible "Modpacks" nav item — not just a bare route). `hooks/useJobPoll.ts` is the shared polling hook (used for the main install/update/uninstall/rollback status *and* the preview job, against different URLs); `util/statusColor.ts` is the shared status/job-type color and label maps.
- `database/migrations/` — `modpack_install_jobs` (+ the job-chain columns added in a later migration), `modpack_install_job_files`, `modpack_install_states`.
- `tests/` — standalone PHPUnit suite, deliberately **not** part of the deployed extension (not referenced by `conf.yml`). See "Running tests" below.

## Deployment target

Dev/test panel: `192.168.0.250` (Pterodactyl + Wings, Blueprint framework installed, developer mode enabled). Pterodactyl lives at `/var/www/pterodactyl`.

Deploy loop (fully scripted, see exact commands below):
1. Build the tarball from repo root: `tar -czf /tmp/modpackinstaller-build.tar.gz admin app components database routers conf.yml` (leave out `tests/`, `composer.*`, `phpunit.xml` — Blueprint ignores stray files but no need to ship them).
2. `scp /tmp/modpackinstaller-build.tar.gz modpackinstaller-panel:/tmp/modpackinstaller-build.tar.gz`.
3. `ssh modpackinstaller-panel "sudo -n /usr/local/bin/modpackinstaller-deploy.sh /tmp/modpackinstaller-build.tar.gz"` — wipes `/var/www/pterodactyl/.blueprint/dev/` except the `.dist` symlink dir, extracts the tarball, chowns to `www-data:www-data`.
4. `ssh modpackinstaller-panel "sudo -n /usr/local/bin/blueprint -build"`. Re-runs webpack for the whole panel frontend (~1–2 min) every time, even for PHP-only changes — that's Blueprint's own behavior, not something to optimize around. Also re-runs pending migrations against the real panel DB (this is where the extension's migrations actually get exercised against Pterodactyl's schema/FKs, not just written).
5. Verify: `php -l` every installed `*.php` under `.blueprint/extensions/modpackinstaller/app/` and `app/Http/Controllers/Admin/Extensions/modpackinstaller/`, and `php artisan route:list | grep modpackinstaller` to confirm routes registered with the correct namespace.

### Auto-test policy (runs after every deploy)

This sandbox has no local `php`/`composer` — the panel does, so that's where the standalone `tests/` suite (see "Running tests" below) actually gets executed, not locally.

1. `tar -czf /tmp/modpackinstaller-tests.tar.gz app tests composer.json composer.lock phpunit.xml`, scp to the panel, extract into a reusable staging dir: `ssh modpackinstaller-panel "rm -rf /tmp/mpi-tests && mkdir -p /tmp/mpi-tests && tar -xzf /tmp/modpackinstaller-tests.tar.gz -C /tmp/mpi-tests"`.
2. `ssh modpackinstaller-panel "cd /tmp/mpi-tests && composer install --no-interaction"` — only needs re-running if `composer.json`/`composer.lock` changed; otherwise just overwrite the changed files under `/tmp/mpi-tests` (scp individual files) and skip straight to step 3 to save the ~15s install.
3. `ssh modpackinstaller-panel "cd /tmp/mpi-tests && vendor/bin/phpunit --testdox"`. A failure here is a real bug, not a sandbox limitation — this actually runs against real PHP 8.3/Composer, unlike any local syntax-only checking.

### Auto-deploy & auto-test policy

After every change (on top of the commit/push in "Git workflow" above): deploy (steps 1–5 of the deploy loop) and then run the test suite (the 3 steps above) against the dev panel automatically — don't wait to be asked, and don't treat either as optional just because a change looks PHP- or frontend-only, or "obviously correct."

SSH access is configured as of 2026-08-01: `ssh modpackinstaller-panel` (a `Host` alias in `~/.ssh/config`) connects as user `pt` on `192.168.0.250` using a dedicated key (`~/.ssh/id_ed25519_modpackinstaller_deploy`, not shared with any other host). `pt` also has a narrowly-scoped passwordless-sudo grant, `/etc/sudoers.d/modpackinstaller-deploy`, covering exactly two commands — `/usr/local/bin/blueprint` and `/usr/local/bin/modpackinstaller-deploy.sh` (a root-owned script that only ever touches `/var/www/pterodactyl/.blueprint/dev/`, given a tarball path under `/tmp/` as its one argument) — not general sudo. `pt` is *not* in the `www-data` group and can't write into `.blueprint/dev/` directly; that's why the wipe+extract has to go through the sudo'd script rather than plain `rm`/`tar` as `pt`. If a fresh environment doesn't have this key/config (e.g. a new sandbox), say so explicitly and ask how to authenticate rather than silently skipping the deploy/test or reporting the change as fully done — don't try to recreate this setup by guessing at credentials.

## Known gotchas (already hit, already fixed — don't re-debug these)

- **`{appcontext}` placeholder is broken in this Blueprint version (`beta-2026-06`).** Its build-time `sed` substitution eats backslashes that look like sed case-conversion escapes (`\B`, `\E`), corrupting the generated namespace (e.g. `Extensions` → `xtensions`). Worked around by hardcoding the real namespace (`Pterodactyl\BlueprintFramework\Extensions\modpackinstaller`) directly in source instead of using the `{appcontext}` placeholder. If a future Blueprint upgrade fixes this, the hardcoded namespace still works fine — no need to revert.
- **Admin controller must pass `'blueprint' => $this->blueprint` in the view data.** Blueprint's own admin-page wrapper (injected around every extension's admin view) references `$blueprint->extensionMetadata(...)` for the "update available" banner; omitting this key causes an `Undefined variable $blueprint` 500 on `/admin/extensions/modpackinstaller`.
- **A stale `.blueprint/lock` file will silently hang the next `blueprint -build`/`-add`.** Happens if a previous Blueprint command was killed (e.g. a debug run cut off by a timeout) or exited via an early FATAL path that skips cleanup. Fix: `sudo blueprint -unlock` (or `rm -f /var/www/pterodactyl/.blueprint/lock`) before retrying.
- **CurseForge API keys can be scoped without `/v1/mods/search` access even when fully valid.** Confirmed on this deployment: the configured key gets a real `403` from CloudFront on `/v1/mods/search` specifically (regardless of query params/headers/source IP), while `/v1/games/{id}`, `/v1/mods/{id}`, `/v1/mods/{id}/files`, and `/v1/mods/files` (bulk resolve) all work fine with the same key. This is why the dashboard has a "paste a CurseForge project ID" fallback path alongside search — don't assume search always works.
- **DB access on this panel requires `-h 127.0.0.1`, not `mysql -u ... ` (implicit `localhost`).** The `pterodactyl` DB user's grant is host-scoped to `127.0.0.1`; connecting via the default local socket (`localhost`) gets `ERROR 1698 Access denied`.
- **The developer-mode flag is `settings` table row `blueprint::flags:is_developer`, PHP-`serialize()`d.** Set via `DB::table('settings')->updateOrInsert(['key'=>'blueprint::flags:is_developer'],['value'=>serialize(true)])` (e.g. through `php artisan tinker`, running as a user with a writable `$HOME` — `www-data`'s default home isn't writable, pass `HOME=/tmp` or similar). This is what `blueprint -h` reads to decide whether to show the "Developer" command section as enabled.
- **The admin sidebar's "Extensions" link is gated behind another flag, `blueprint::flags:show_in_sidebar`** (same `settings`-table/`serialize()` pattern as above). Off by default — without it, `/admin/extensions` still works, it's just not linked from the sidebar (only reachable by typing the URL). This flag is Blueprint-wide, not per-extension.
- **Blueprint's client router DOES sit behind Pterodactyl's own `{server}` route-model-binding** — don't type-hint controller params for it as `string`. A `string $server` parameter still "works" (no error) because `Illuminate\Database\Eloquent\Model` implements `__toString()` (returns `toJson()`), so PHP silently coerces the already-resolved `Server` object into its full JSON dump instead of erroring — which then fails any manual `Server::where('uuid', $that_json_blob)` lookup with a confusing 404. Type-hint the param as `Server $server` directly and skip the manual lookup entirely; only the authorization check is left to do (see `ResolvesServer::authorizeServer()`).

## Unverified assumptions to confirm on the next real deploy

These were written against Pterodactyl core classes that aren't vendored in this standalone repo, so they're best-effort and need confirming against a live panel — do this **before** trusting update/uninstall/rollback with anything you care about:

- **`DaemonFileRepository`'s read-failure shape.** `FileBackupService::readExisting()` calls `getContent($relativePath)` and needs to tell "file doesn't exist" apart from "Wings/network error" so it knows whether to back up, skip, or proceed. It deliberately avoids referencing any specific Wings/Guzzle exception class name (a wrong guess is a fatal "class not found" at deploy time, not a caught exception) and instead duck-types via `getStatusCode()` if present, falling back to a message-text check for "not found". Verify by installing onto a server with a pre-existing `server.properties`/`config/` tree (confirms the "existed, got backed up" path) and by installing a fresh mod that never existed before (confirms the "not found" path isn't misclassified as an ambiguous error, which would silently skip the file — check the job log for "could not safely determine what was already there" to catch this). Also confirm `deleteFiles(string $directory, array $files)`'s exact signature/behavior for root-level paths (`FileBackupService`/`JobUndoExecutor` pass `'/'` for a directory component of `.`).
- **`conf.yml`'s `data.console` hook.** Left blank rather than pointed at `app/Console/Commands` because it's unconfirmed whether Blueprint actually auto-registers extension console commands through this key in `beta-2026-06`. `CleanupModpackBackups` (the Artisan command) will only be reachable via `php artisan modpackinstaller:cleanup-backups` if this gets wired up and confirmed with `php artisan list | grep modpackinstaller` after a build. Until then, backup retention works anyway via `CleanupModpackBackupsJob`, dispatched opportunistically after every successful install — no schedule needed, just less predictable timing.

## Running tests

`tests/` is a fully standalone PHPUnit suite (own `composer.json`/`composer.lock`/`phpunit.xml`, framework-free where possible) — it does not depend on a live Pterodactyl checkout, since this production panel doesn't ship one (release artifacts strip `tests/`/`phpunit.xml`/dev deps).

```
composer install
vendor/bin/phpunit --testdox
```

- `tests/Unit/ModpackManifestTest.php` — pure logic, no framework bootstrap needed.
- `tests/Unit/ModFileSetDifferTest.php`, `tests/Unit/UndoActionResolverTest.php` — same framework-free pattern, covering the update-diff and undo-decision logic.
- `tests/Unit/CurseForgeClientTest.php` — uses Laravel's `Http::fake()` (including sequenced responses to cover retry-then-succeed, retry-exhausted, and no-retry-on-4xx); bootstrapped via `tests/Unit/HttpFacadeTestCase.php`, which wires up just enough of the Illuminate container for the `Http` facade to work without pulling in full Laravel/Testbench.

Controllers/permissions/admin view rendering — and anything touching `DaemonFileRepository`/Eloquent/the queue (`InstallModpackJob`, `PreviewModpackJob`, `UninstallModpackJob`, `RollbackModpackJob`, `FileBackupService`, `JobUndoExecutor`) — are **not** covered by this local suite. They're too tightly coupled to Pterodactyl's own models/policies/DB schema/Wings client to fake credibly outside a real Pterodactyl app context, and this panel has no test scaffolding installed. If that changes (e.g. a dev checkout with `tests/TestCase.php` becomes available), that's the place to add feature/integration tests for these — verified for now only through the real deploy loop above.

## CurseForge API notes

- Modpacks are `classId=4471` under `gameId=432` (Minecraft) — see `CurseForgeClient::CLASS_ID_MODPACKS`.
- The base API is `https://api.curseforge.com/v1`, auth via `x-api-key` header.
- `manifest.json` (root of every exported modpack zip) has `minecraft.version`, `minecraft.modLoaders[]` (with an optional `primary` flag — don't just take index 0), `overrides` (folder name, defaults to `overrides`), and `files[]` (`{projectID, fileID}` pairs) — see `ModpackManifest::fromArray()` for the exact parsing rules.
