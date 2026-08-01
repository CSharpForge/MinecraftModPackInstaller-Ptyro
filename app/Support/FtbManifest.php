<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Parses a decoded FTB/modpacks.ch version payload (the JSON returned by
 * GET /public/modpack/{packId}/{versionId}) into a ResolvedManifest.
 *
 * Unlike CurseForge's manifest.json or Modrinth's modrinth.index.json, FTB
 * has no mods/ + overrides/ zip split at all - every file (mod jar, config,
 * script) sits in one flat `files` array, each tagged with its own `path`.
 * Files whose path resolves to `mods` are bucketed into $mods (fileName-only,
 * always written to mods/{fileName}, diffed on update like any other mod);
 * everything else becomes a $remoteOverrides entry carrying its own
 * destinationPath, so e.g. a `config/foo.cfg` entry lands at that exact path
 * and is idempotently reapplied rather than diffed/removed. Framework-free
 * by design, same as ModrinthManifest.
 */
class FtbManifest
{
    /** Target names that aren't a mod loader (skipped when detecting the loader). */
    private const NON_LOADER_TARGETS = ['minecraft', 'java'];

    public static function fromArray(array $version): ResolvedManifest
    {
        $targets = $version['targets'] ?? [];
        [$minecraftVersion, $loaderName, $loaderVersion] = self::extractTargets($targets);

        $mods = [];
        $remoteOverrides = [];

        foreach ($version['files'] ?? [] as $file) {
            if (!empty($file['clientonly'])) {
                // Client-only content (e.g. a client-side renderer mod) has no
                // purpose on a dedicated server.
                continue;
            }

            $name = $file['name'] ?? null;
            $url = $file['url'] ?? null;

            if (!$name || !$url) {
                continue;
            }

            $path = self::normalizePath($file['path'] ?? null);
            $curseforge = $file['curseforge'] ?? null;

            if ($path === 'mods' || ($file['type'] ?? null) === 'mod') {
                $mods[] = new ResolvedModEntry(
                    fileName: $name,
                    downloadUrl: $url,
                    displayName: $name,
                    sourceProjectId: isset($curseforge['project']) ? (string) $curseforge['project'] : null,
                    sourceFileId: isset($curseforge['file']) ? (string) $curseforge['file'] : ($file['sha1'] ?? null),
                    sha1: $file['sha1'] ?? null,
                );

                continue;
            }

            $remoteOverrides[] = new ResolvedModEntry(
                fileName: $name,
                downloadUrl: $url,
                displayName: $name,
                sourceProjectId: null,
                sourceFileId: $file['sha1'] ?? null,
                destinationPath: ($path !== '' ? $path . '/' : '') . $name,
                sha1: $file['sha1'] ?? null,
            );
        }

        $specs = $version['specs'] ?? [];

        return new ResolvedManifest(
            minecraftVersion: $minecraftVersion,
            modLoaderName: $loaderName,
            modLoaderVersion: $loaderVersion,
            overridesFolders: [],
            mods: $mods,
            remoteOverrides: $remoteOverrides,
            minimumMemoryMb: $specs['minimum'] ?? null,
            recommendedMemoryMb: $specs['recommended'] ?? null,
        );
    }

    public static function fromJson(string $json): ResolvedManifest
    {
        $decoded = json_decode($json, true);

        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('This does not contain a valid FTB version JSON object.');
        }

        return self::fromArray($decoded);
    }

    /**
     * @param array<int, array<string, mixed>> $targets
     * @return array{0: ?string, 1: ?string, 2: ?string} [minecraftVersion, loaderName, loaderVersion]
     */
    private static function extractTargets(array $targets): array
    {
        $minecraftVersion = null;
        $loaderName = null;
        $loaderVersion = null;

        foreach ($targets as $target) {
            $name = $target['name'] ?? null;
            $version = $target['version'] ?? null;

            if ($name === 'minecraft') {
                $minecraftVersion = $version;
            } elseif (!in_array($name, self::NON_LOADER_TARGETS, true) && $name !== null) {
                $loaderName = $name;
                $loaderVersion = $version;
            }
        }

        return [$minecraftVersion, $loaderName, $loaderVersion];
    }

    private static function normalizePath(?string $path): string
    {
        if (!$path) {
            return '';
        }

        return trim(str_replace('\\', '/', $path), './');
    }
}
