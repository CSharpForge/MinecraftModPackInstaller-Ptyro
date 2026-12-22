# MC Modpack Installer

A one-click Minecraft modpack installer for [Pterodactyl](https://pterodactyl.io), built as a [Blueprint](https://blueprint.zip) extension (identifier `mcmodpack`).

Packaged builds are published on this repository's [Releases](https://github.com/CSharpForge/MinecraftModPackInstaller-Ptyro/releases) page. To install one, download `mcmodpack.blueprint` from the [latest release](https://github.com/CSharpForge/MinecraftModPackInstaller-Ptyro/releases/latest) into your Pterodactyl root and run `blueprint -install mcmodpack`.

## Features

- **Sources:** CurseForge, Modrinth, FTB, a direct URL, or an uploaded pack.
- **Install, update and uninstall:** every file a job writes or deletes is recorded, with a backup of any file it replaces, so an update removes stale mods and an uninstall restores the previous state.
- **Preview before installing:** see the pack's mods and exclude the ones you don't want.
- **Compatibility check:** compares the pack's required mod loader and Minecraft version with the server's egg before installing.
- **Individual mods:** search, install, update and remove single mods from the Mods tab.
- **Safety checks:** download integrity checks (SHA-1) and a RAM advisory for large packs.
- **CurseForge without a key:** requests go through a small proxy service (`proxy/`, a standalone Go service that is not part of the packaged extension), so server admins don't need their own CurseForge API key. A personal key can still be set in the admin page.

## Repository layout

| Path | Contents |
|---|---|
| `conf.yml` | Blueprint manifest that wires the paths below into the panel |
| `admin/` | Admin settings page and install history |
| `app/` | Backend PHP: jobs, services, models |
| `components/` | Server dashboard UI |
| `routers/` | Client API routes |
| `database/` | Migrations |
| `proxy/` | Standalone Go CurseForge proxy |
| `tests/` | PHPUnit tests |

## Development

This repo is the extension source and does not run on its own. Sync it into a Pterodactyl panel's `.blueprint/dev/` directory and build it with `blueprint -build`.

To run the unit tests:

```bash
composer install
vendor/bin/phpunit
```
