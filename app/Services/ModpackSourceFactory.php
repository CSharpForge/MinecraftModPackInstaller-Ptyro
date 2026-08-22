<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services;

use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\Contracts\ModpackSource;

class ModpackSourceFactory
{
    /**
     * Shipped fallback for the bundled CurseForge proxy - a low-value
     * app-identity token, not a real CurseForge key (see CurseForgeClient's
     * own docblock). Both are admin-overridable via config: so a rotation
     * or a self-hosted proxy doesn't require a new release.
     *
     * Live as of 2026-08-10: proxy/ deployed to 192.168.0.200 (Docker,
     * fronted by Nginx Proxy Manager on the same LAN, same pattern as
     * visualizedsorting.com → 192.168.0.250) - see CLAUDE.md's proxy
     * architecture note. Rotate by adding a new token to the proxy's
     * APP_TOKENS env var alongside this one first, updating this constant
     * (or config:curseforge_proxy_token for a no-redeploy rotation), then
     * removing the old token from APP_TOKENS once installs have picked up
     * the new default.
     */
    private const DEFAULT_PROXY_BASE_URL = 'https://cf-proxy.visualizedsorting.com/v1';
    private const DEFAULT_PROXY_TOKEN = 'bdbbca5e8a19a60f80799966c22936c0750ea19aadd40c40709af01fbde12d12';

    public static function make(string $source, BlueprintExtensionLibrary $blueprint): ModpackSource
    {
        return match ($source) {
            ModpackInstallJob::SOURCE_MODRINTH => new ModrinthSource(new ModrinthClient($blueprint->dbGet('mcmodpack', 'config:modrinth_api_key') ?: null)),
            ModpackInstallJob::SOURCE_FTB => new FtbSource(new FtbClient()),
            ModpackInstallJob::SOURCE_DIRECT_URL => new DirectUrlSource(new CurseForgeSource(self::curseForgeClient($blueprint))),
            ModpackInstallJob::SOURCE_UPLOAD => new UploadSource(new CurseForgeSource(self::curseForgeClient($blueprint))),
            ModpackInstallJob::SOURCE_CURSEFORGE => new CurseForgeSource(self::curseForgeClient($blueprint)),
            default => new CurseForgeSource(self::curseForgeClient($blueprint)),
        };
    }

    public static function default(): string
    {
        return ModpackInstallJob::SOURCE_CURSEFORGE;
    }

    /**
     * An admin-pasted personal key (config:curseforge_api_key) is an
     * advanced escape hatch that talks directly to real CurseForge - zero
     * cost for self-hosters who'd rather not route through the bundled
     * proxy, and non-breaking for anyone who already configured one before
     * the proxy existed. Everyone else transparently gets the proxy path,
     * with no setup required.
     *
     * Public because SearchController needs the same resolution for its
     * own direct CurseForgeClient usage (search/lookup/files/changelog) -
     * it doesn't go through make()/ModpackSource at all, but must still
     * respect the proxy-or-override choice made here, not reimplement it.
     */
    public static function curseForgeClient(BlueprintExtensionLibrary $blueprint): CurseForgeClient
    {
        $override = $blueprint->dbGet('mcmodpack', 'config:curseforge_api_key') ?: null;
        if ($override !== null) {
            return new CurseForgeClient($override);
        }

        $token = $blueprint->dbGet('mcmodpack', 'config:curseforge_proxy_token') ?: self::DEFAULT_PROXY_TOKEN;
        $baseUrl = $blueprint->dbGet('mcmodpack', 'config:curseforge_proxy_base_url') ?: self::DEFAULT_PROXY_BASE_URL;

        return new CurseForgeClient($token ?: null, $baseUrl ?: null);
    }
}
