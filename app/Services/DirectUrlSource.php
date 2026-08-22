<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services;

use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\AutoDetectManifest;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\RemoteFileDownloader;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\ResolvedManifest;

/**
 * A source whose "project reference" is simply a URL the user pasted, rather
 * than a platform lookup - covers both a full pack zip (Modpacks tab) and a
 * single bare mod jar (Mods tab, which never calls parseManifest() at all -
 * see InstallSingleModJob).
 *
 * For the pack-zip case, this supports "any host serving a CurseForge- or
 * Modrinth-shaped export" via AutoDetectManifest (shared with UploadSource,
 * which needs the exact same auto-detection) - not a fully generic zip of
 * loose mod jars, which would need a different write path this pipeline
 * doesn't have.
 *
 * download() is the one place a URL the user - not an admin-configured API -
 * controls gets fetched from server-side code, so every call goes through
 * RemoteFileDownloader, which guards it with UrlSafetyChecker first (see its
 * docblock for what that blocks).
 */
class DirectUrlSource implements ModpackSource
{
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
        return AutoDetectManifest::parse($extractDir, $this->curseForgeSource);
    }

    public function download(string $url, string $destinationPath): void
    {
        RemoteFileDownloader::download($url, $destinationPath);
    }
}
