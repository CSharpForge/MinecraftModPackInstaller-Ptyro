<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\DependencyResolvingSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModpackManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedDependency;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedModEntry;

/**
 * Adapts the existing CurseForgeClient + ModpackManifest pair behind the
 * ModpackSource contract. Contains the "read manifest.json, then
 * bulk-resolve every file ID via CurseForge's /mods/files endpoint"
 * two-step dance internally - this is the one place that shape is allowed
 * to leak, so InstallModpackJob/PreviewModpackJob never see it.
 */
class CurseForgeSource implements ModpackSource, DependencyResolvingSource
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
            'sha1' => self::sha1FromHashes($file['hashes'] ?? []),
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
                sha1: self::sha1FromHashes($file['hashes'] ?? []),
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

    public function resolveDependencies(array $sourceRef, array $gameVersions): array
    {
        $modId = (int) $sourceRef['project_id'];
        $fileId = (int) $sourceRef['file_id'];

        $file = $this->client->getFile($modId, $fileId);
        $entries = [];

        foreach ($file['dependencies'] ?? [] as $dep) {
            // relationType: 1=EmbeddedLibrary (already bundled), 2=OptionalDependency,
            // 3=RequiredDependency, 4=Tool, 5=Incompatible, 6=Include - only
            // 2/3 mean "the user should install this mod too".
            $relationType = $dep['relationType'] ?? null;

            if (!in_array($relationType, [2, 3], true)) {
                continue;
            }

            $entries[] = $this->resolveDependency((int) $dep['modId'], $relationType === 3, $gameVersions);
        }

        return $entries;
    }

    private function resolveDependency(int $depModId, bool $required, array $gameVersions): ResolvedDependency
    {
        $project = null;
        try {
            $project = $this->client->getMod($depModId);
        } catch (Throwable) {
        }

        $files = [];
        try {
            $files = $this->client->getModFiles($depModId, 0, 50)['data'] ?? [];
        } catch (Throwable) {
        }

        // getModFiles() returns newest-first; each file's own `gameVersions`
        // array interleaves MC version strings and loader tags (CurseForge
        // doesn't separate them) - a non-empty intersection with the
        // caller's hint is good-enough compatibility evidence without a
        // second API round trip.
        $best = null;
        $verified = false;

        foreach ($files as $candidate) {
            if ($gameVersions && array_intersect($candidate['gameVersions'] ?? [], $gameVersions)) {
                $best = $candidate;
                $verified = true;
                break;
            }
        }

        // Fallback: no game_versions hint available, or nothing matched -
        // take the newest file period rather than resolving nothing at all.
        $best = $best ?? ($files[0] ?? null);

        return new ResolvedDependency(
            sourceProjectId: (string) $depModId,
            sourceFileId: $best ? (string) $best['id'] : null,
            displayName: $project['name'] ?? ('Mod #' . $depModId),
            fileName: $best['fileName'] ?? null,
            required: $required,
            versionVerified: $verified,
        );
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

    /**
     * CurseForge file objects carry a `hashes` array of {value, algo} pairs -
     * algo 1 is sha1, 2 is md5. Pull the sha1 out for FileHashVerifier;
     * not every file/author provides one, so this can come back null.
     *
     * @param array<int, array{value?: string, algo?: int}> $hashes
     */
    private static function sha1FromHashes(array $hashes): ?string
    {
        foreach ($hashes as $hash) {
            if (($hash['algo'] ?? null) === 1) {
                return $hash['value'] ?? null;
            }
        }

        return null;
    }
}
