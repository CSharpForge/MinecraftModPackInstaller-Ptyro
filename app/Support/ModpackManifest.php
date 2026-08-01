<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Parses a CurseForge modpack's manifest.json (the file at the root of every
 * exported modpack zip) into the pieces the install job needs. Framework-free
 * on purpose so it can be unit tested without booting Pterodactyl/Laravel.
 */
class ModpackManifest
{
    /**
     * @param array<int, array{projectId: int, fileId: int}> $entries
     * @param int[] $modFileIds
     */
    private function __construct(
        public readonly ?string $minecraftVersion,
        public readonly ?string $modLoader,
        public readonly string $overridesFolder,
        public readonly array $entries,
        public readonly array $modFileIds,
    ) {
    }

    public static function fromArray(array $manifest): self
    {
        $primaryLoader = $manifest['minecraft']['modLoaders'][0]['id'] ?? null;

        // manifest.json can list multiple loaders (rare); prefer the one
        // explicitly marked primary if present.
        foreach ($manifest['minecraft']['modLoaders'] ?? [] as $loader) {
            if (!empty($loader['primary'])) {
                $primaryLoader = $loader['id'] ?? $primaryLoader;
                break;
            }
        }

        $entries = array_values(array_filter(array_map(
            static fn (array $entry) => isset($entry['fileID']) ? [
                'projectId' => isset($entry['projectID']) ? (int) $entry['projectID'] : null,
                'fileId' => (int) $entry['fileID'],
            ] : null,
            $manifest['files'] ?? [],
        )));

        $fileIds = array_values(array_map(static fn (array $entry) => $entry['fileId'], $entries));

        return new self(
            minecraftVersion: $manifest['minecraft']['version'] ?? null,
            modLoader: $primaryLoader,
            overridesFolder: $manifest['overrides'] ?? 'overrides',
            entries: $entries,
            modFileIds: $fileIds,
        );
    }

    public static function fromJson(string $json): self
    {
        $decoded = json_decode($json, true);

        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('manifest.json does not contain a valid JSON object.');
        }

        return self::fromArray($decoded);
    }
}
