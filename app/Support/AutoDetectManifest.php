<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support;

use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\CurseForgeSource;

/**
 * Parses whichever recognized modpack manifest is present in an extracted
 * zip, auto-detected by which manifest file exists - shared by every
 * ModpackSource whose "project reference" isn't itself a platform lookup
 * (DirectUrlSource, UploadSource), since both cover "any zip shaped like a
 * CurseForge or Modrinth export" the same way. A modrinth.index.json is
 * self-contained (ModrinthManifest parses it directly); a manifest.json only
 * carries {projectId, fileId} pairs, so that branch delegates to a real
 * CurseForgeSource to do the same bulk-resolve-by-ID step CurseForgeSource
 * itself would, rather than duplicating it.
 */
class AutoDetectManifest
{
    public static function parse(string $extractDir, CurseForgeSource $curseForgeSource): ResolvedManifest
    {
        if (is_file($extractDir . '/modrinth.index.json')) {
            return ModrinthManifest::fromJson(file_get_contents($extractDir . '/modrinth.index.json'));
        }

        if (is_file($extractDir . '/manifest.json')) {
            return $curseForgeSource->parseManifest($extractDir);
        }

        throw new \RuntimeException('This zip does not contain a recognized modpack manifest (expected manifest.json or modrinth.index.json).');
    }
}
