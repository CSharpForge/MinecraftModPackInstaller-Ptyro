<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;

/**
 * Thin wrapper around the CurseForge REST API (https://docs.curseforge.com).
 * The API key never leaves the server - it is injected here and only ever
 * used for outbound requests to CurseForge.
 */
class CurseForgeClient
{
    private const BASE_URL = 'https://api.curseforge.com/v1';

    /** Minecraft's CurseForge gameId. */
    public const GAME_ID_MINECRAFT = 432;

    /** The "Modpacks" category (classId) under Minecraft. */
    public const CLASS_ID_MODPACKS = 4471;

    public function __construct(private ?string $apiKey)
    {
    }

    public function hasApiKey(): bool
    {
        return filled($this->apiKey);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withHeaders(['x-api-key' => $this->apiKey, 'Accept' => 'application/json'])
            ->timeout(20);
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
     */
    public function download(string $url, string $destinationPath): void
    {
        $response = Http::withOptions(['sink' => $destinationPath])->timeout(300)->get($url);
        $response->throw();
    }
}
