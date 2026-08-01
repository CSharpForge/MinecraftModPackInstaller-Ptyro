<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Parses a Modrinth modpack's modrinth.index.json (the file at the root of
 * every exported .mrpack, which is just a zip). Unlike CurseForge's
 * manifest.json, every file entry here already carries a direct download
 * URL + hash - there's no further per-mod API resolution step, so this
 * builds the source-agnostic ResolvedManifest directly instead of an
 * intermediate manifest-specific shape. Framework-free by design, same as
 * ModpackManifest.
 */
class ModrinthManifest
{
    /** Maps a modrinth.index.json dependency key to the loader name token EggCompatibilityChecker recognizes. */
    private const LOADER_DEPENDENCY_KEYS = [
        'forge' => 'forge',
        'neoforge' => 'neoforge',
        'fabric-loader' => 'fabric',
        'quilt-loader' => 'quilt',
    ];

    public static function fromArray(array $manifest): ResolvedManifest
    {
        $dependencies = $manifest['dependencies'] ?? [];
        [$loaderName, $loaderVersion] = self::extractLoader($dependencies);

        $mods = array_values(array_filter(array_map(
            static function (array $file): ?ResolvedModEntry {
                $downloadUrl = $file['downloads'][0] ?? null;
                $path = $file['path'] ?? null;

                if (!$downloadUrl || !$path) {
                    return null;
                }

                $fileName = basename($path);

                return new ResolvedModEntry(
                    fileName: $fileName,
                    downloadUrl: $downloadUrl,
                    displayName: $fileName,
                    sourceProjectId: null,
                    sourceFileId: $file['hashes']['sha1'] ?? $path,
                    sha1: $file['hashes']['sha1'] ?? null,
                );
            },
            $manifest['files'] ?? [],
        )));

        return new ResolvedManifest(
            minecraftVersion: $dependencies['minecraft'] ?? null,
            modLoaderName: $loaderName,
            modLoaderVersion: $loaderVersion,
            // A dedicated server install applies both - server-overrides (if
            // present) takes priority over the base overrides for the same
            // path, per Modrinth's own documented convention. installOverrides()
            // silently skips whichever folder doesn't exist in a given pack.
            overridesFolders: ['overrides', 'server-overrides'],
            mods: $mods,
        );
    }

    public static function fromJson(string $json): ResolvedManifest
    {
        $decoded = json_decode($json, true);

        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('modrinth.index.json does not contain a valid JSON object.');
        }

        return self::fromArray($decoded);
    }

    /**
     * @param array<string, mixed> $dependencies
     * @return array{0: ?string, 1: ?string} [loaderName, loaderVersion]
     */
    private static function extractLoader(array $dependencies): array
    {
        foreach (self::LOADER_DEPENDENCY_KEYS as $dependencyKey => $loaderName) {
            if (isset($dependencies[$dependencyKey])) {
                return [$loaderName, (string) $dependencies[$dependencyKey]];
            }
        }

        return [null, null];
    }
}
