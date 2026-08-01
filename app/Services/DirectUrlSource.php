<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\ConnectionException;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModrinthManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedManifest;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\UrlSafetyChecker;

/**
 * A source whose "project reference" is simply a URL the user pasted, rather
 * than a platform lookup - covers both a full pack zip (Modpacks tab) and a
 * single bare mod jar (Mods tab, which never calls parseManifest() at all -
 * see InstallSingleModJob).
 *
 * For the pack-zip case, this supports "any host serving a CurseForge- or
 * Modrinth-shaped export" by reusing the exact same manifest parsers those
 * two sources already have (auto-detected from whichever manifest file is
 * present after extraction) - not a fully generic zip of loose mod jars,
 * which would need a different write path this pipeline doesn't have.
 * CurseForge-shaped zips only carry {projectId, fileId} pairs, not direct
 * URLs, so that branch delegates to a real CurseForgeSource to do the same
 * bulk-resolve step CurseForgeSource itself would - no logic duplicated.
 *
 * download() is the one place a URL the user - not an admin-configured API -
 * controls gets fetched from server-side code, so every call is guarded by
 * UrlSafetyChecker first (see its docblock for what that blocks).
 */
class DirectUrlSource implements ModpackSource
{
    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    public function __construct(private CurseForgeSource $curseForgeSource)
    {
    }

    public function resolveModpackZip(array $sourceRef): array
    {
        $url = $sourceRef['project_id'] ?? null;

        if (!$url || !is_string($url)) {
            return ['downloadUrl' => null, 'name' => null, 'fileName' => null];
        }

        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $fileName = rawurldecode(basename($path));

        return [
            'downloadUrl' => $url,
            'name' => null,
            'fileName' => $fileName !== '' ? $fileName : 'download',
        ];
    }

    public function parseManifest(string $extractDir): ResolvedManifest
    {
        if (is_file($extractDir . '/modrinth.index.json')) {
            return ModrinthManifest::fromJson(file_get_contents($extractDir . '/modrinth.index.json'));
        }

        if (is_file($extractDir . '/manifest.json')) {
            return $this->curseForgeSource->parseManifest($extractDir);
        }

        throw new \RuntimeException('This zip does not contain a recognized modpack manifest (expected manifest.json or modrinth.index.json).');
    }

    public function download(string $url, string $destinationPath): void
    {
        UrlSafetyChecker::assertSafe($url);

        $response = Http::withOptions(['sink' => $destinationPath])
            ->timeout(300)
            ->retry(3, fn (int $attempt) => $attempt * 250, function (Throwable $exception) use ($destinationPath) {
                $retryable = $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && in_array($exception->response->status(), self::RETRYABLE_STATUSES, true));

                if (!$retryable) {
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
