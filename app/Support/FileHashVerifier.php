<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Verifies a downloaded file's bytes against the sha1 hash its source
 * manifest declared (Modrinth/FTB/CurseForge all provide one). Framework-free
 * by design, same as ModFileSetDiffer/UndoActionResolver, so it's unit
 * testable without booting Pterodactyl/Laravel.
 */
class FileHashVerifier
{
    public static function matches(?string $expectedSha1, string $content): bool
    {
        if (!$expectedSha1) {
            // Not every file/author provides a hash - nothing to verify against.
            return true;
        }

        return hash_equals(strtolower($expectedSha1), sha1($content));
    }
}
