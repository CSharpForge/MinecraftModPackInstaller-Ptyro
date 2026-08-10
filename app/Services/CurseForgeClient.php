<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services;

use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\ConnectionException;

/**
 * Thin wrapper around the CurseForge REST API (https://docs.curseforge.com).
 * The API key never leaves the server - it is injected here and only ever
 * used for outbound requests to CurseForge.
 */
class CurseForgeClient
{
    private const DEFAULT_BASE_URL = 'https://api.curseforge.com/v1';

    /** Minecraft's CurseForge gameId. */
    public const GAME_ID_MINECRAFT = 432;

    /** The "Modpacks" category (classId) under Minecraft. */
    public const CLASS_ID_MODPACKS = 4471;

    /** The "Mods" category (classId) under Minecraft - for individual mod search, not modpacks. */
    public const CLASS_ID_MODS = 6;

    /** Transient failures worth a retry: connection errors and 429/5xx. A 4xx (bad key, not found) never is. */
    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    private string $baseUrl;

    /**
     * $apiKey is either a real CurseForge key (talking to CurseForge
     * directly, the admin "advanced override" path) or a shared
     * app-identity token (talking to the bundled CurseForge proxy, the
     * default path) - this class doesn't need to know which, it just sends
     * whatever it's given as x-api-key to whatever $baseUrl it's given.
     */
    public function __construct(private ?string $apiKey, ?string $baseUrl = null)
    {
        $this->baseUrl = $baseUrl ?: self::DEFAULT_BASE_URL;
    }

    public function hasApiKey(): bool
    {
        return filled($this->apiKey);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['x-api-key' => $this->apiKey, 'Accept' => 'application/json'])
            ->timeout(20)
            ->retry(3, fn (int $attempt) => $attempt * 250, self::retryPredicate());
    }

    private static function retryPredicate(): \Closure
    {
        return static function (Throwable $exception) {
            if ($exception instanceof ConnectionException) {
                return true;
            }

            return $exception instanceof RequestException
                && in_array($exception->response->status(), self::RETRYABLE_STATUSES, true);
        };
    }

    /**
     * Search Minecraft modpacks.
     */
    public function searchModpacks(string $searchFilter = '', int $index = 0, int $pageSize = 20): array
    {
        $response = $this->client()->get('/mods/search', array_filter([
            'gameId' => self::GAME_ID_MINECRAFT,
            'classId' => self::CLASS_ID_MODPACKS,
            'searchFilter' => $searchFilter ?: null,
            'sortField' => 2, // Popularity
            'sortOrder' => 'desc',
            'index' => $index,
            'pageSize' => min($pageSize, 50),
        ]));

        $response->throw();

        return $response->json();
    }

    /**
     * Search individual Minecraft mods (not modpacks) - used by the Mods tab.
     */
    public function searchMods(string $searchFilter = '', int $index = 0, int $pageSize = 20): array
    {
        $response = $this->client()->get('/mods/search', array_filter([
            'gameId' => self::GAME_ID_MINECRAFT,
            'classId' => self::CLASS_ID_MODS,
            'searchFilter' => $searchFilter ?: null,
            'sortField' => 2, // Popularity
            'sortOrder' => 'desc',
            'index' => $index,
            'pageSize' => min($pageSize, 50),
        ]));

        $response->throw();

        return $response->json();
    }

    /**
     * Look up a single modpack by its CurseForge project ID. Used as a
     * fallback when the search endpoint isn't available for a given key
     * (some keys are scoped without search access, direct ID lookups still work).
     */
    public function getMod(int $modId): array
    {
        $response = $this->client()->get("/mods/{$modId}");
        $response->throw();

        return $response->json()['data'];
    }

    /**
     * List installable files (versions) for a given modpack.
     */
    public function getModFiles(int $modId, int $index = 0, int $pageSize = 50): array
    {
        $response = $this->client()->get("/mods/{$modId}/files", [
            'index' => $index,
            'pageSize' => min($pageSize, 50),
        ]);

        $response->throw();

        return $response->json();
    }

    /**
     * Resolve a single file's metadata (including its downloadUrl).
     */
    public function getFile(int $modId, int $fileId): array
    {
        $response = $this->client()->get("/mods/{$modId}/files/{$fileId}");
        $response->throw();

        return $response->json()['data'];
    }

    /**
     * A single file's changelog text - not included inline on the file
     * object itself, so this is fetched lazily/on-demand (only when a user
     * actually expands one specific version's changelog), not prefetched
     * for every version in a list.
     */
    public function getChangelog(int $modId, int $fileId): string
    {
        $response = $this->client()->get("/mods/{$modId}/files/{$fileId}/changelog");
        $response->throw();

        return $response->json()['data'] ?? '';
    }

    /**
     * Resolve many files at once (used to resolve every mod in a modpack manifest).
     *
     * @param int[] $fileIds
     */
    public function getFiles(array $fileIds): array
    {
        if (empty($fileIds)) {
            return [];
        }

        $response = $this->client()->post('/mods/files', ['fileIds' => array_values($fileIds)]);
        $response->throw();

        return $response->json()['data'];
    }

    /**
     * Download a file's raw bytes to a local path (streamed to disk).
     * CurseForge's CDN (edge.forgecdn.net) requires the same x-api-key
     * header on direct file downloads as of its mid-2026 CDN auth rollout -
     * not just on api.curseforge.com's metadata endpoints - so this has to
     * send it too, whether $url points at the real CDN or the proxy's own
     * download endpoint.
     */
    public function download(string $url, string $destinationPath): void
    {
        $response = Http::withOptions(['sink' => $destinationPath])
            ->withHeaders(['x-api-key' => $this->apiKey])
            ->timeout(300)
            ->retry(3, fn (int $attempt) => $attempt * 250, function (Throwable $exception) use ($destinationPath) {
                if (!self::retryPredicate()($exception)) {
                    return false;
                }

                // A retried sink request must not append to a partial file
                // left by the failed attempt.
                @unlink($destinationPath);

                return true;
            })
            ->get($url);

        $response->throw();
    }
}
