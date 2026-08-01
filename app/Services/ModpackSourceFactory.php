<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;

class ModpackSourceFactory
{
    public static function make(string $source, BlueprintExtensionLibrary $blueprint): ModpackSource
    {
        return match ($source) {
            ModpackInstallJob::SOURCE_MODRINTH => new ModrinthSource(new ModrinthClient($blueprint->dbGet('modpackinstaller', 'config:modrinth_api_key') ?: null)),
            ModpackInstallJob::SOURCE_FTB => new FtbSource(new FtbClient()),
            ModpackInstallJob::SOURCE_DIRECT_URL => new DirectUrlSource(new CurseForgeSource(new CurseForgeClient($blueprint->dbGet('modpackinstaller', 'config:curseforge_api_key')))),
            ModpackInstallJob::SOURCE_CURSEFORGE => new CurseForgeSource(new CurseForgeClient($blueprint->dbGet('modpackinstaller', 'config:curseforge_api_key'))),
            default => new CurseForgeSource(new CurseForgeClient($blueprint->dbGet('modpackinstaller', 'config:curseforge_api_key'))),
        };
    }

    public static function default(): string
    {
        return ModpackInstallJob::SOURCE_CURSEFORGE;
    }
}
