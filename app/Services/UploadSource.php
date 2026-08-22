<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services;

use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\AutoDetectManifest;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\RemoteFileDownloader;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\ResolvedManifest;

/**
 * A source whose "project reference" is a file the user uploaded through the
 * dashboard (UploadController) rather than a platform lookup or a pasted
 * URL - covers a full pack zip/.mrpack (Modpacks tab) and a single bare mod
 * jar (Mods tab, same as DirectUrlSource: never calls parseManifest()).
 *
 * $sourceRef['project_id'] is the opaque upload id UploadController handed
 * back (the stored file's name under the uploads directory, no extension).
 * $sourceRef['file_id'] carries the *original* uploaded filename instead of
 * a platform file id (there is no platform, so this field is repurposed the
 * same way DirectUrlSource repurposes it to a constant) - resolveModpackZip()
 * returns that straight back as the display fileName, which both
 * InstallModpackJob and InstallSingleModJob use as-is.
 *
 * download() is handed a "local-upload://{absolute path}" marker for the
 * pack zip itself (resolveModpackZip()'s own doing) - it copies straight off
 * disk instead of making a network request. Any other URL (a CurseForge- or
 * Modrinth-manifest zip's own mod entries, which resolve to real remote CDN
 * URLs) is downloaded exactly like DirectUrlSource would - getting this
 * branch wrong would silently treat every uploaded manifest's mods as
 * missing, same category of bug as FtbSource's JSON-vs-real-file branch.
 */
class UploadSource implements ModpackSource
{
    private const LOCAL_PREFIX = 'local-upload://';

    public function __construct(private CurseForgeSource $curseForgeSource)
    {
    }

    public function resolveModpackZip(array $sourceRef): array
    {
        $uploadId = $sourceRef['project_id'] ?? null;

        if (!$uploadId || !is_string($uploadId) || !preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
            return ['downloadUrl' => null, 'name' => null, 'fileName' => null];
        }

        $path = self::uploadsDir() . '/' . $uploadId;

        if (!is_file($path)) {
            return ['downloadUrl' => null, 'name' => null, 'fileName' => null];
        }

        $fileName = $sourceRef['file_id'] ?? null;

        return [
            'downloadUrl' => self::LOCAL_PREFIX . $path,
            'name' => null,
            'fileName' => is_string($fileName) && $fileName !== '' ? $fileName : 'upload',
        ];
    }

    public function parseManifest(string $extractDir): ResolvedManifest
    {
        return AutoDetectManifest::parse($extractDir, $this->curseForgeSource);
    }

    public function download(string $url, string $destinationPath): void
    {
        if (!str_starts_with($url, self::LOCAL_PREFIX)) {
            RemoteFileDownloader::download($url, $destinationPath);

            return;
        }

        $path = substr($url, strlen(self::LOCAL_PREFIX));
        $real = realpath($path);
        $uploadsDir = realpath(self::uploadsDir());

        if (!$real || !$uploadsDir || !str_starts_with($real, $uploadsDir . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Uploaded modpack file is no longer available.');
        }

        if (!copy($real, $destinationPath)) {
            throw new \RuntimeException('Could not read the uploaded modpack file.');
        }
    }

    public static function uploadsDir(): string
    {
        return storage_path('app/mcmodpack/uploads');
    }
}
