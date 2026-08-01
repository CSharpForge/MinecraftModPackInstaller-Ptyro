<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\ConnectionException;

/**
 * Thin wrapper around the Modrinth API (https://docs.modrinth.com). Unlike
 * CurseForge, most read endpoints here are keyless - $apiKey is optional and
 * only attached (as a raw personal access token, no "Bearer" prefix per
 * Modrinth's own docs) when configured, mainly to raise rate limits.
 */
class ModrinthClient
{
    private const BASE_URL = 'https://api.modrinth.com/v2';

    /** Transient failures worth a retry: connection errors and 429/5xx. A 4xx (not found) never is. */
    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    public function __construct(private ?string $apiKey = null)
    {
    }

    private function client(): PendingRequest
    {
        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => 'modpackinstaller/1.0 (Pterodactyl Blueprint extension)',
        ];

        if (filled($this->apiKey)) {
            $headers['Authorization'] = $this->apiKey;
        }

        return Http::baseUrl(self::BASE_URL)
            ->withHeaders($headers)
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
    public function searchModpacks(string $query = '', int $offset = 0, int $limit = 20): array
    {
        $response = $this->client()->get('/search', array_filter([
            'query' => $query ?: null,
            'facets' => json_encode([['project_type:modpack']]),
            'offset' => $offset,
            'limit' => min($limit, 50),
        ]));

        $response->throw();

        return $response->json();
    }

    /**
     * Search individual Minecraft mods (not modpacks) - used by the Mods tab.
     */
    public function searchMods(string $query = '', int $offset = 0, int $limit = 20): array
    {
        $response = $this->client()->get('/search', array_filter([
            'query' => $query ?: null,
            'facets' => json_encode([['project_type:mod']]),
            'offset' => $offset,
            'limit' => min($limit, 50),
        ]));

        $response->throw();

        return $response->json();
    }

    /**
     * Look up a single project by its ID or slug.
     */
    public function getProject(string $idOrSlug): array
    {
        $response = $this->client()->get("/project/{$idOrSlug}");
        $response->throw();

        return $response->json();
    }

    /**
     * List a project's versions (newest first, per Modrinth's default ordering).
     */
    public function getProjectVersions(string $idOrSlug): array
    {
        $response = $this->client()->get("/project/{$idOrSlug}/version");
        $response->throw();

        return $response->json();
    }

    /**
     * Resolve a single version's metadata (including its file download URLs).
     */
    public function getVersion(string $versionId): array
    {
        $response = $this->client()->get("/version/{$versionId}");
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
