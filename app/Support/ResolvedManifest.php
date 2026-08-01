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
     * @param ResolvedModEntry[] $mods
     */
    public function __construct(
        public readonly ?string $minecraftVersion,
        public readonly ?string $modLoaderName,
        public readonly ?string $modLoaderVersion,
        public readonly string $overridesFolder,
        public readonly array $mods,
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
