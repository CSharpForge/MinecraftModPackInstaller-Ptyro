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
     * TODO: replace with the real deployed proxy's public URL + issued
     * token once proxy/ is built and live at 192.168.0.200 (see CLAUDE.md's
     * proxy architecture note). Left blank on purpose until then, so a
     * misconfigured deploy fails loudly (empty base URL/token -> CurseForge
     * calls 401 against nothing) rather than silently pointing at a
     * placeholder that looks real.
     */
    private const DEFAULT_PROXY_BASE_URL = '';
    private const DEFAULT_PROXY_TOKEN = '';

    public static function make(string $source, BlueprintExtensionLibrary $blueprint): ModpackSource
    {
        return match ($source) {
            ModpackInstallJob::SOURCE_MODRINTH => new ModrinthSource(new ModrinthClient($blueprint->dbGet('mcmodpack', 'config:modrinth_api_key') ?: null)),
            ModpackInstallJob::SOURCE_FTB => new FtbSource(new FtbClient()),
            ModpackInstallJob::SOURCE_DIRECT_URL => new DirectUrlSource(new CurseForgeSource(self::curseForgeClient($blueprint))),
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
     */
    private static function curseForgeClient(BlueprintExtensionLibrary $blueprint): CurseForgeClient
    {
        $override = $blueprint->dbGet('mcmodpack', 'config:curseforge_api_key');
        if (filled($override)) {
            return new CurseForgeClient($override);
        }

        $token = $blueprint->dbGet('mcmodpack', 'config:curseforge_proxy_token') ?: self::DEFAULT_PROXY_TOKEN;
        $baseUrl = $blueprint->dbGet('mcmodpack', 'config:curseforge_proxy_base_url') ?: self::DEFAULT_PROXY_BASE_URL;

        return new CurseForgeClient($token ?: null, $baseUrl ?: null);
    }
}
