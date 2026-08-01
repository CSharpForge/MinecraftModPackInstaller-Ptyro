<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\DependencyResolvingSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModrinthManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedDependency;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedManifest;

/**
 * Adapts ModrinthClient + ModrinthManifest behind the ModpackSource
 * contract. Simpler than CurseForgeSource: a Modrinth version's files are
 * already fully resolved (direct URLs) inside modrinth.index.json, so there's
 * no separate bulk-resolve API call needed here.
 */
class ModrinthSource implements ModpackSource, DependencyResolvingSource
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
            'sha1' => $primary['hashes']['sha1'] ?? null,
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

    public function resolveDependencies(array $sourceRef, array $gameVersions): array
    {
        $versionId = (string) $sourceRef['file_id'];
        $version = $this->client->getVersion($versionId);
        $entries = [];

        foreach ($version['dependencies'] ?? [] as $dep) {
            $dependencyType = $dep['dependency_type'] ?? null;

            // Drop 'incompatible' and 'embedded' for the same reason as
            // CurseForgeSource's relationType filter - only these two mean
            // "the user should install this too".
            if (!in_array($dependencyType, ['required', 'optional'], true)) {
                continue;
            }

            $entries[] = $this->resolveDependency($dep, $dependencyType === 'required', $gameVersions);
        }

        return $entries;
    }

    private function resolveDependency(array $dep, bool $required, array $gameVersions): ResolvedDependency
    {
        // Author pinned an exact version - no selection ambiguity, use it as-is.
        if (!empty($dep['version_id'])) {
            $depVersion = $this->client->getVersion($dep['version_id']);
            $primary = self::primaryFile($depVersion['files'] ?? []);
            $project = null;
            try {
                $project = $this->client->getProject($depVersion['project_id']);
            } catch (Throwable) {
            }

            return new ResolvedDependency(
                sourceProjectId: (string) $depVersion['project_id'],
                sourceFileId: (string) $depVersion['id'],
                displayName: $project['title'] ?? $depVersion['name'] ?? ($dep['file_name'] ?? null),
                fileName: $primary['filename'] ?? $dep['file_name'] ?? null,
                required: $required,
                versionVerified: true,
            );
        }

        // Only project_id known ("any compatible version") - pick the
        // newest version whose game_versions intersects the caller's hint.
        $projectId = (string) $dep['project_id'];
        $versions = [];
        try {
            $versions = $this->client->getProjectVersions($projectId);
        } catch (Throwable) {
        }

        $best = null;
        $verified = false;

        foreach ($versions as $candidate) {
            if ($gameVersions && array_intersect($candidate['game_versions'] ?? [], $gameVersions)) {
                $best = $candidate;
                $verified = true;
                break;
            }
        }

        $best = $best ?? ($versions[0] ?? null); // fallback: newest overall

        $project = null;
        try {
            $project = $this->client->getProject($projectId);
        } catch (Throwable) {
        }

        $primary = $best ? self::primaryFile($best['files'] ?? []) : null;

        return new ResolvedDependency(
            sourceProjectId: $projectId,
            sourceFileId: $best ? (string) $best['id'] : null,
            displayName: $project['title'] ?? $projectId,
            fileName: $primary['filename'] ?? null,
            required: $required,
            versionVerified: $verified,
        );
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
