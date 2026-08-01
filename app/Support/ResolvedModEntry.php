<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * One mod resolved out of a modpack manifest, already carrying a real
 * download URL - regardless of whether the source manifest addressed it by
 * numeric ID needing an API resolve step (CurseForge) or listed the URL
 * directly (Modrinth's modrinth.index.json).
 */
class ResolvedModEntry
{
    public function __construct(
        public readonly ?string $fileName,
        public readonly ?string $downloadUrl,
        public readonly string $displayName,
        public readonly ?string $sourceProjectId,
        public readonly ?string $sourceFileId,
    ) {
    }
}
