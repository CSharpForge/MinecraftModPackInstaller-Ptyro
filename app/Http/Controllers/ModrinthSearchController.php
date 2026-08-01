<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers;

use Throwable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Illuminate\Http\Client\RequestException;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ModrinthClient;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

/**
 * Mirrors SearchController's shape for Modrinth, but normalizes every
 * response into the same {id, name, summary, downloadCount, logo} /
 * {id, fileName, displayName, gameVersions, releaseType} shapes CurseForge's
 * controller already returns, so the frontend can render either source
 * through the same Modpack/ModpackFile components without knowing which
 * source it's looking at.
 */
class ModrinthSearchController extends Controller
{
    public function __construct(private BlueprintExtensionLibrary $blueprint)
    {
    }

    private function client(): ModrinthClient
    {
        return new ModrinthClient($this->blueprint->dbGet('modpackinstaller', 'config:modrinth_api_key') ?: null);
    }

    private function enabled(): bool
    {
        return $this->blueprint->dbGet('modpackinstaller', 'config:modrinth_enabled', '1') !== '0';
    }

    private function guarded(callable $fn): JsonResponse
    {
        try {
            return new JsonResponse($fn());
        } catch (RequestException $exception) {
            $status = $exception->response->status();

            return new JsonResponse([
                'error' => 'modrinth_error',
                'status' => $status,
                'message' => $exception->response->body(),
            ], $status === 403 ? 502 : $status);
        } catch (Throwable $exception) {
            return new JsonResponse(['error' => 'modrinth_error', 'message' => $exception->getMessage()], 502);
        }
    }

    public function search(Request $request): JsonResponse
    {
        if (!$this->enabled()) {
            return new JsonResponse(['error' => 'modrinth_disabled'], 409);
        }

        return $this->guarded(function () use ($request) {
            $result = $this->client()->searchModpacks(
                (string) $request->query('query', ''),
                (int) $request->query('index', 0),
                (int) $request->query('pageSize', 20),
            );

            return ['data' => array_map(self::normalizeHit(...), $result['hits'] ?? [])];
        });
    }

    /**
     * Search individual mods (not modpacks) - used by the Mods tab. Shares
     * lookup()/versions() with the modpack flow unchanged, since those
     * endpoints resolve by raw project ID/slug regardless of category.
     */
    public function searchMods(Request $request): JsonResponse
    {
        if (!$this->enabled()) {
            return new JsonResponse(['error' => 'modrinth_disabled'], 409);
        }

        return $this->guarded(function () use ($request) {
            $result = $this->client()->searchMods(
                (string) $request->query('query', ''),
                (int) $request->query('index', 0),
                (int) $request->query('pageSize', 20),
            );

            return ['data' => array_map(self::normalizeHit(...), $result['hits'] ?? [])];
        });
    }

    public function lookup(string $idOrSlug): JsonResponse
    {
        if (!$this->enabled()) {
            return new JsonResponse(['error' => 'modrinth_disabled'], 409);
        }

        return $this->guarded(fn () => ['data' => self::normalizeHit($this->client()->getProject($idOrSlug))]);
    }

    public function versions(string $idOrSlug): JsonResponse
    {
        if (!$this->enabled()) {
            return new JsonResponse(['error' => 'modrinth_disabled'], 409);
        }

        return $this->guarded(function () use ($idOrSlug) {
            $versions = $this->client()->getProjectVersions($idOrSlug);

            return ['data' => array_map(self::normalizeVersion(...), $versions)];
        });
    }

    private static function normalizeHit(array $hit): array
    {
        return [
            'id' => (string) ($hit['project_id'] ?? $hit['id'] ?? $hit['slug'] ?? ''),
            'name' => $hit['title'] ?? $hit['slug'] ?? 'Unknown',
            'summary' => $hit['description'] ?? '',
            'downloadCount' => $hit['downloads'] ?? 0,
            'logo' => isset($hit['icon_url']) ? ['url' => $hit['icon_url']] : null,
        ];
    }

    private static function normalizeVersion(array $version): array
    {
        $primary = null;
        foreach ($version['files'] ?? [] as $file) {
            if (!empty($file['primary'])) {
                $primary = $file;
                break;
            }
        }
        $primary = $primary ?? ($version['files'][0] ?? null);

        return [
            'id' => (string) $version['id'],
            'fileName' => $primary['filename'] ?? null,
            'displayName' => $version['name'] ?? $version['version_number'] ?? ('Version ' . $version['id']),
            'gameVersions' => $version['game_versions'] ?? [],
            'releaseType' => match ($version['version_type'] ?? 'release') {
                'beta' => 2,
                'alpha' => 3,
                default => 1,
            },
            // Already included by Modrinth's own version-list response by
            // default (no extra API call needed) - unlike CurseForge, which
            // needs a dedicated on-demand endpoint (see SearchController::changelog()).
            'changelog' => $version['changelog'] ?? null,
        ];
    }
}
