<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * The source-agnostic shape every ModpackSource::parseManifest() produces,
 * regardless of whether the underlying file was CurseForge's manifest.json
 * or Modrinth's modrinth.index.json. InstallModpackJob/PreviewModpackJob
 * only ever work with this shape, never a source-specific manifest class.
 */
class ResolvedManifest
{
    /**
     * @param string[] $overridesFolders folder names to apply in order - later
     *     folders win on a conflicting relative path (e.g. Modrinth's
     *     server-overrides taking priority over its base overrides for a
     *     server install). A missing folder is simply skipped, so sources
     *     with only one folder (CurseForge) just pass a single-item array.
     * @param ResolvedModEntry[] $mods
     * @param ResolvedModEntry[] $remoteOverrides Individually-hosted files
     *     (each carrying its own ResolvedModEntry::$destinationPath) that
     *     behave like overrides - always idempotently reapplied on update,
     *     never diffed/removed the way $mods is - rather than files sitting
     *     in a folder inside the downloaded zip. Only FTB populates this so
     *     far, since its file list has no mods/ + overrides/ zip split.
     * @param ?int $minimumMemoryMb RAM (in MB) the pack's own metadata
     *     declares as required, if any - only FTB's API exposes this today
     *     (CurseForge's manifest.json and Modrinth's modrinth.index.json have
     *     no standard memory field), surfaced via MemoryAdvisor as an extra
     *     reason string folded into the existing egg_compatibility check,
     *     not a separate mechanism.
     * @param ?int $recommendedMemoryMb Same, for the pack's recommended (not
     *     just minimum) RAM.
     */
    public function __construct(
        public readonly ?string $minecraftVersion,
        public readonly ?string $modLoaderName,
        public readonly ?string $modLoaderVersion,
        public readonly array $overridesFolders,
        public readonly array $mods,
        public readonly array $remoteOverrides = [],
        public readonly ?int $minimumMemoryMb = null,
        public readonly ?int $recommendedMemoryMb = null,
    ) {
    }

    /**
     * Reconstructs the "{loaderName}-{loaderVersion}" display string
     * (e.g. "forge-47.2.0") stored on the job for history/UI display and
     * fed into EggCompatibilityChecker, which already expects that format.
     */
    public function loaderDisplayString(): ?string
    {
        if (!$this->modLoaderName) {
            return null;
        }

        return $this->modLoaderVersion
            ? sprintf('%s-%s', $this->modLoaderName, $this->modLoaderVersion)
            : $this->modLoaderName;
    }
}
