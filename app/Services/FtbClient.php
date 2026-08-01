<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\ConnectionException;

/**
 * Thin, keyless wrapper around the FTB/modpacks.ch public API
 * (https://modpacksch.docs.apiary.io/). Unlike CurseForge/Modrinth, search
 * only returns bare pack IDs - there's no bulk "search with metadata"
 * endpoint - so listing results means one getModpack() call per hit
 * (bounded by the caller's page size, same rate-limit-conscious spirit as
 * the other two clients).
 */
class FtbClient
{
    private const BASE_URL = 'https://api.modpacks.ch/public';

    /** Transient failures worth a retry: connection errors and 429/5xx. A 4xx (not found) never is. */
    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    private function client(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withHeaders(['Accept' => 'application/json'])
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
     * Search modpacks by name. Returns bare pack IDs only (the `packs` key) -
     * the `curseforge` key in the same response is FTB indexing CurseForge
     * packs too, which isn't this source's concern.
     *
     * @return int[]
     */
    public function searchModpacks(string $term, int $limit = 20): array
    {
        $response = $this->client()->get('/modpack/search/' . max(1, min($limit, 50)), [
            'term' => $term,
        ]);

        $response->throw();

        return array_map('intval', $response->json()['packs'] ?? []);
    }

    /**
     * A single modpack's metadata (name/synopsis/art/versions list) - no
     * per-version Minecraft/loader targets here, those need getVersion().
     */
    public function getModpack(int $packId): array
    {
        $response = $this->client()->get("/modpack/{$packId}");
        $response->throw();

        return $response->json();
    }

    /**
     * A single version's full targets (Minecraft/loader) and flat file list.
     */
    public function getVersion(int $packId, int $versionId): array
    {
        $response = $this->client()->get("/modpack/{$packId}/{$versionId}");
        $response->throw();

        return $response->json();
    }

    /**
     * Download a file's raw bytes to a local path (streamed to disk).
     */
    public function download(string $url, string $destinationPath): void
    {
        $response = Http::withOptions(['sink' => $destinationPath])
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
