<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers;

use Throwable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Illuminate\Http\Client\RequestException;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\FtbClient;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

/**
 * Mirrors ModrinthSearchController's shape for FTB, normalizing into the same
 * {id, name, summary, downloadCount, logo} / {id, fileName, displayName,
 * gameVersions, releaseType} shapes. FTB is packs-only (no per-mod search/
 * classId the way CurseForge/Modrinth have), so there is no searchMods() -
 * FTB isn't offered on the Mods tab.
 *
 * FTB's own search endpoint returns bare pack IDs with no metadata, so
 * search() does one getModpack() call per hit to build a result list -
 * bounded by the caller's page size. A single hit's detail fetch failing is
 * skipped rather than failing the whole search.
 */
class FtbSearchController extends Controller
{
    public function __construct(private BlueprintExtensionLibrary $blueprint)
    {
    }

    private function client(): FtbClient
    {
        return new FtbClient();
    }

    private function enabled(): bool
    {
        return $this->blueprint->dbGet('modpackinstaller', 'config:ftb_enabled', '1') !== '0';
    }

    private function guarded(callable $fn): JsonResponse
    {
        try {
            return new JsonResponse($fn());
        } catch (RequestException $exception) {
            $status = $exception->response->status();

            return new JsonResponse([
                'error' => 'ftb_error',
                'status' => $status,
                'message' => $exception->response->body(),
            ], $status === 403 ? 502 : $status);
        } catch (Throwable $exception) {
            return new JsonResponse(['error' => 'ftb_error', 'message' => $exception->getMessage()], 502);
        }
    }

    public function search(Request $request): JsonResponse
    {
        if (!$this->enabled()) {
            return new JsonResponse(['error' => 'ftb_disabled'], 409);
        }

        return $this->guarded(function () use ($request) {
            $limit = max(1, min((int) $request->query('pageSize', 20), 20));
            $ids = $this->client()->searchModpacks((string) $request->query('query', ''), $limit);

            $hits = [];
            foreach ($ids as $id) {
                try {
                    $hits[] = self::normalizeHit($this->client()->getModpack($id));
                } catch (Throwable $exception) {
                    continue;
                }
            }

            return ['data' => $hits];
        });
    }

    public function lookup(string $idOrSlug): JsonResponse
    {
        if (!$this->enabled()) {
            return new JsonResponse(['error' => 'ftb_disabled'], 409);
        }

        $packId = (int) $idOrSlug;

        if ($packId <= 0) {
            return new JsonResponse(['error' => 'ftb_error', 'message' => 'FTB packs are looked up by their numeric pack ID.'], 422);
        }

        return $this->guarded(fn () => ['data' => self::normalizeHit($this->client()->getModpack($packId))]);
    }

    public function versions(string $idOrSlug): JsonResponse
    {
        if (!$this->enabled()) {
            return new JsonResponse(['error' => 'ftb_disabled'], 409);
        }

        $packId = (int) $idOrSlug;

        return $this->guarded(function () use ($packId) {
            $pack = $this->client()->getModpack($packId);

            return ['data' => array_map(self::normalizeVersion(...), $pack['versions'] ?? [])];
        });
    }

    private static function normalizeHit(array $pack): array
    {
        $art = $pack['art'][0]['url'] ?? null;

        return [
            'id' => (string) ($pack['id'] ?? ''),
            'name' => $pack['name'] ?? 'Unknown',
            'summary' => $pack['synopsis'] ?? '',
            'downloadCount' => $pack['installs'] ?? 0,
            'logo' => $art ? ['url' => $art] : null,
        ];
    }

    /**
     * FTB's pack-level `versions` entries don't carry per-version
     * Minecraft/loader targets (that needs a separate getVersion() call,
     * only done at actual resolve/install time) - gameVersions is left
     * empty here rather than doing an extra N+1 fetch just for the list view.
     */
    private static function normalizeVersion(array $version): array
    {
        return [
            'id' => (string) $version['id'],
            'fileName' => null,
            'displayName' => $version['name'] ?? ('Version ' . $version['id']),
            'gameVersions' => [],
            'releaseType' => match ($version['type'] ?? 'release') {
                'beta' => 2,
                'alpha' => 3,
                default => 1,
            },
        ];
    }
}
