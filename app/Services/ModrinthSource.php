<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModrinthManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedManifest;

/**
 * Adapts ModrinthClient + ModrinthManifest behind the ModpackSource
 * contract. Simpler than CurseForgeSource: a Modrinth version's files are
 * already fully resolved (direct URLs) inside modrinth.index.json, so there's
 * no separate bulk-resolve API call needed here.
 */
class ModrinthSource implements ModpackSource
{
    public function __construct(private ModrinthClient $client)
    {
    }

    public function resolveModpackZip(array $sourceRef): array
    {
        $versionId = $sourceRef['file_id'] ?? null;

        if (!$versionId) {
            return ['downloadUrl' => null, 'name' => null, 'fileName' => null];
        }

        $version = $this->client->getVersion((string) $versionId);
        $primary = self::primaryFile($version['files'] ?? []);

        return [
            'downloadUrl' => $primary['url'] ?? null,
            'name' => $version['name'] ?? $version['version_number'] ?? null,
            'fileName' => $primary['filename'] ?? null,
        ];
    }

    public function parseManifest(string $extractDir): ResolvedManifest
    {
        $manifestPath = $extractDir . '/modrinth.index.json';

        if (!is_file($manifestPath)) {
            throw new \RuntimeException('This file does not contain a valid Modrinth modpack index (modrinth.index.json).');
        }

        return ModrinthManifest::fromJson(file_get_contents($manifestPath));
    }

    public function download(string $url, string $destinationPath): void
    {
        $this->client->download($url, $destinationPath);
    }

    /**
     * @param array<int, array<string, mixed>> $files
     * @return array<string, mixed>|null
     */
    private static function primaryFile(array $files): ?array
    {
        foreach ($files as $file) {
            if (!empty($file['primary'])) {
                return $file;
            }
        }

        return $files[0] ?? null;
    }
}
