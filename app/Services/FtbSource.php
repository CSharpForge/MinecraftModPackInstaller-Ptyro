<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use ZipArchive;
use Illuminate\Support\Facades\Http;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\FtbManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedManifest;

/**
 * Adapts FtbClient + FtbManifest behind the ModpackSource contract.
 *
 * FTB's API returns a version's full file list as plain JSON - there is no
 * zip to download at all, unlike CurseForge/Modrinth. Rather than changing
 * InstallModpackJob/PreviewModpackJob's shared "download -> unzip -> parse
 * manifest file from disk" pipeline, download() here bridges the mismatch by
 * fetching that JSON and wrapping it into a small real zip (one entry,
 * ftb-index.json) at the requested destination - parseManifest() then just
 * reads that entry back out like any other manifest file.
 */
class FtbSource implements ModpackSource
{
    private const MANIFEST_ENTRY_NAME = 'ftb-index.json';

    public function __construct(private FtbClient $client)
    {
    }

    public function resolveModpackZip(array $sourceRef): array
    {
        $packId = isset($sourceRef['project_id']) ? (int) $sourceRef['project_id'] : 0;
        $versionId = isset($sourceRef['file_id']) ? (int) $sourceRef['file_id'] : 0;

        if (!$packId || !$versionId) {
            return ['downloadUrl' => null, 'name' => null, 'fileName' => null];
        }

        return [
            // The "download URL" here is just the version API endpoint itself -
            // download() below fetches it and repackages the JSON as a zip.
            'downloadUrl' => sprintf('https://api.modpacks.ch/public/modpack/%d/%d', $packId, $versionId),
            'name' => null,
            'fileName' => self::MANIFEST_ENTRY_NAME,
        ];
    }

    public function parseManifest(string $extractDir): ResolvedManifest
    {
        $manifestPath = $extractDir . '/' . self::MANIFEST_ENTRY_NAME;

        if (!is_file($manifestPath)) {
            throw new \RuntimeException('This file does not contain a valid FTB version index.');
        }

        return FtbManifest::fromJson(file_get_contents($manifestPath));
    }

    /**
     * download() is reused by InstallModpackJob/PreviewModpackJob for two
     * very different things: the one-time initial pack resolution (the
     * synthetic FTB API URL from resolveModpackZip(), needing the JSON-to-zip
     * bridge below) and every individual mod/config file afterward (a real
     * CDN URL that must be streamed to disk as-is, same as any other
     * source). Only URLs matching the former get the special treatment.
     */
    public function download(string $url, string $destinationPath): void
    {
        if (!str_starts_with($url, 'https://api.modpacks.ch/public/modpack/')) {
            $this->client->download($url, $destinationPath);

            return;
        }

        $response = Http::timeout(20)->retry(3, fn (int $attempt) => $attempt * 250)->get($url);
        $response->throw();

        $zip = new ZipArchive();
        if ($zip->open($destinationPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create a local archive for the FTB version index.');
        }
        $zip->addFromString(self::MANIFEST_ENTRY_NAME, $response->body());
        $zip->close();
    }
}
