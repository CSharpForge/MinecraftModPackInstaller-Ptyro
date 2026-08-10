<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers;

use Throwable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Illuminate\Http\Client\RequestException;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\CurseForgeClient;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\ModpackSourceFactory;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

class SearchController extends Controller
{
    public function __construct(private BlueprintExtensionLibrary $blueprint)
    {
    }

    /**
     * Shares ModpackSourceFactory's proxy-or-override resolution rather
     * than constructing its own key/client - this controller doesn't go
     * through ModpackSourceFactory::make()/ModpackSource for anything else,
     * but CurseForge access still has to respect the same choice.
     */
    private function client(): CurseForgeClient
    {
        return ModpackSourceFactory::curseForgeClient($this->blueprint);
    }

    /**
     * Wrap a CurseForge call so a rejected/misconfigured API key surfaces as
     * a clean JSON error instead of a raw 500. Some CurseForge keys are
     * scoped without access to /mods/search specifically even though direct
     * ID lookups work - callers can fall back to lookupById() in that case.
     */
    private function guarded(callable $fn): JsonResponse
    {
        try {
            return new JsonResponse($fn());
        } catch (RequestException $exception) {
            $status = $exception->response->status();

            return new JsonResponse([
                'error' => 'curseforge_error',
                'status' => $status,
                'message' => $exception->response->body(),
            ], $status === 403 ? 502 : $status);
        } catch (Throwable $exception) {
            return new JsonResponse(['error' => 'curseforge_error', 'message' => $exception->getMessage()], 502);
        }
    }

    public function search(Request $request): JsonResponse
    {
        $client = $this->client();

        if (!$client->hasApiKey()) {
            return new JsonResponse(['error' => 'no_api_key'], 409);
        }

        return $this->guarded(fn () => $client->searchModpacks(
            (string) $request->query('query', ''),
            (int) $request->query('index', 0),
            (int) $request->query('pageSize', 20),
        ));
    }

    /**
     * Search individual mods (not modpacks) - used by the Mods tab. Shares
     * lookupById()/files() with the modpack flow unchanged, since those
     * endpoints resolve by raw project/file ID regardless of category.
     */
    public function searchMods(Request $request): JsonResponse
    {
        $client = $this->client();

        if (!$client->hasApiKey()) {
            return new JsonResponse(['error' => 'no_api_key'], 409);
        }

        return $this->guarded(fn () => $client->searchMods(
            (string) $request->query('query', ''),
            (int) $request->query('index', 0),
            (int) $request->query('pageSize', 20),
        ));
    }

    /**
     * Look up a single modpack by its CurseForge project ID. This is the
     * fallback path for keys that can't use /mods/search.
     */
    public function lookupById(int $modId): JsonResponse
    {
        $client = $this->client();

        if (!$client->hasApiKey()) {
            return new JsonResponse(['error' => 'no_api_key'], 409);
        }

        return $this->guarded(fn () => ['data' => $client->getMod($modId)]);
    }

    public function files(Request $request, int $modId): JsonResponse
    {
        $client = $this->client();

        if (!$client->hasApiKey()) {
            return new JsonResponse(['error' => 'no_api_key'], 409);
        }

        return $this->guarded(fn () => $client->getModFiles($modId, (int) $request->query('index', 0)));
    }

    /**
     * Fetched on-demand only when a user expands one specific version's
     * changelog in the dashboard - not prefetched for every listed version.
     */
    public function changelog(int $modId, int $fileId): JsonResponse
    {
        $client = $this->client();

        if (!$client->hasApiKey()) {
            return new JsonResponse(['error' => 'no_api_key'], 409);
        }

        return $this->guarded(fn () => ['data' => $client->getChangelog($modId, $fileId)]);
    }
}
