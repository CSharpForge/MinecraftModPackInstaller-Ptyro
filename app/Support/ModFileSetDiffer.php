<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Decides which previously-installed mod jar paths are no longer part of a
 * new manifest, so an update can remove them instead of leaving stale mods
 * behind. Comparison is by exact relative path (what's actually on disk),
 * not CurseForge file/project ID. Framework-free on purpose, same as
 * ModpackManifest, so it's unit testable without booting Pterodactyl/Laravel.
 */
class ModFileSetDiffer
{
    /**
     * @param string[] $previousPaths paths a prior job wrote (still present on the server)
     * @param string[] $newPaths paths the new manifest resolves to
     * @return string[] paths present in $previousPaths but absent from $newPaths
     */
    public static function toRemove(array $previousPaths, array $newPaths): array
    {
        return array_values(array_diff($previousPaths, $newPaths));
    }
}
