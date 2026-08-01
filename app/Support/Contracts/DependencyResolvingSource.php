<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedDependency;

/**
 * Opt-in capability for a ModpackSource that can tell you what a single mod
 * file/version depends on (CurseForge and Modrinth both expose this via
 * their own APIs; FTB has no per-mod dependency concept and Direct URL has
 * no platform metadata to resolve from). Deliberately NOT a 4th method on
 * ModpackSource itself - that would force dead no-op implementations onto
 * sources that structurally can't support it. Callers check `instanceof`.
 */
interface DependencyResolvingSource
{
    /**
     * @param array{project_id: string, file_id: string} $sourceRef
     * @param string[] $gameVersions Compatibility hint pulled from the file
     *     the user already selected client-side (there is no manifest/second
     *     source of truth for a standalone mod install to derive this from).
     * @return ResolvedDependency[]
     */
    public function resolveDependencies(array $sourceRef, array $gameVersions): array;
}
