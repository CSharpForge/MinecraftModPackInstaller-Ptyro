<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModpackManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedModEntry;

/**
 * Adapts the existing CurseForgeClient + ModpackManifest pair behind the
 * ModpackSource contract. Contains the "read manifest.json, then
 * bulk-resolve every file ID via CurseForge's /mods/files endpoint"
 * two-step dance internally - this is the one place that shape is allowed
 * to leak, so InstallModpackJob/PreviewModpackJob never see it.
 */
class CurseForgeSource implements ModpackSource
{
    public function __construct(private CurseForgeClient $client)
    {
    }

    public function resolveModpackZip(array $sourceRef): array
    {
        $modId = isset($sourceRef['project_id']) ? (int) $sourceRef['project_id'] : 0;
        $fileId = isset($sourceRef['file_id']) ? (int) $sourceRef['file_id'] : 0;

        $file = $this->client->getFile($modId, $fileId);

        return [
            'downloadUrl' => $file['downloadUrl'] ?? null,
            'name' => $file['displayName'] ?? null,
            'fileName' => $file['fileName'] ?? null,
        ];
    }

    public function parseManifest(string $extractDir): ResolvedManifest
    {
        $manifestPath = $extractDir . '/manifest.json';

        if (!is_file($manifestPath)) {
            throw new \RuntimeException('This file does not contain a valid CurseForge modpack manifest.json.');
        }

        $manifest = ModpackManifest::fromJson(file_get_contents($manifestPath));
        [$loaderName, $loaderVersion] = self::splitLoader($manifest->modLoader);

        $resolvedFiles = $this->client->getFiles($manifest->modFileIds);
        $byFileId = [];
        foreach ($resolvedFiles as $file) {
            if (isset($file['id'])) {
                $byFileId[(int) $file['id']] = $file;
            }
        }

        $mods = array_map(static function (array $entry) use ($byFileId): ResolvedModEntry {
            $file = $byFileId[$entry['fileId']] ?? null;

            return new ResolvedModEntry(
                fileName: $file['fileName'] ?? null,
                downloadUrl: $file['downloadUrl'] ?? null,
                displayName: $file['displayName'] ?? ('File #' . $entry['fileId']),
                sourceProjectId: $entry['projectId'] !== null ? (string) $entry['projectId'] : null,
                sourceFileId: (string) $entry['fileId'],
            );
        }, $manifest->entries);

        return new ResolvedManifest(
            minecraftVersion: $manifest->minecraftVersion,
            modLoaderName: $loaderName,
            modLoaderVersion: $loaderVersion,
            overridesFolders: [$manifest->overridesFolder],
            mods: $mods,
        );
    }

    public function download(string $url, string $destinationPath): void
    {
        $this->client->download($url, $destinationPath);
    }

    /**
     * @return array{0: ?string, 1: ?string} [loaderName, loaderVersion]
     */
    private static function splitLoader(?string $modLoader): array
    {
        if (!$modLoader) {
            return [null, null];
        }

        $parts = explode('-', $modLoader, 2);

        return [$parts[0] ?? null, $parts[1] ?? null];
    }
}
