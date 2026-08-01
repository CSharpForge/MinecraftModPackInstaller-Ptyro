<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedManifest;

/**
 * A modpack source (CurseForge, Modrinth, ...): knows how to resolve a
 * single opaque reference into a downloadable zip, and how to parse that
 * zip's extracted manifest into the source-agnostic ResolvedManifest shape.
 * InstallModpackJob/PreviewModpackJob depend only on this interface, never
 * on a concrete source's client/manifest classes directly.
 */
interface ModpackSource
{
    /**
     * @param array{project_id: ?string, file_id: ?string} $sourceRef
     * @return array{downloadUrl: ?string, name: ?string, fileName: ?string, sha1?: ?string}
     *     sha1, if present, is the file's declared checksum (verified by
     *     InstallSingleModJob against the downloaded bytes via
     *     FileHashVerifier) - sources with no per-file hash metadata (FTB's
     *     zip-resolution step, Direct URL) simply omit the key.
     */
    public function resolveModpackZip(array $sourceRef): array;

    public function parseManifest(string $extractDir): ResolvedManifest;

    public function download(string $url, string $destinationPath): void;
}
