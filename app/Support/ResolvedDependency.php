<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * One dependency resolved for a single mod file/version, already carrying a
 * concrete installable file/version reference (or null if none could be
 * determined) - see Contracts\DependencyResolvingSource.
 */
final class ResolvedDependency
{
    public function __construct(
        public readonly string $sourceProjectId,
        public readonly ?string $sourceFileId,
        public readonly ?string $displayName,
        public readonly ?string $fileName,
        public readonly bool $required,
        /** False when compatibility couldn't be confirmed and this fell back to "newest available". */
        public readonly bool $versionVerified,
    ) {
    }
}
