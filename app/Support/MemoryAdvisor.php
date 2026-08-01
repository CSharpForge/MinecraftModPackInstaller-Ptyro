<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Compares a modpack's own declared RAM requirements (only FTB's API exposes
 * this today - CurseForge's manifest.json and Modrinth's modrinth.index.json
 * have no standard memory field) against a server's actual allocated memory.
 * Deliberately produces a plain reason string rather than its own
 * match/mismatch/unknown verdict - callers fold it into the existing
 * EggCompatibilityChecker result's `reasons` array instead of inventing a
 * parallel compatibility channel, so it renders through the same
 * already-existing UI with no frontend changes. Framework-free by design,
 * same as EggCompatibilityChecker.
 */
class MemoryAdvisor
{
    public static function reason(?int $recommendedMb, ?int $minimumMb, int $serverAllocatedMb): ?string
    {
        if ($minimumMb !== null && $serverAllocatedMb < $minimumMb) {
            return sprintf(
                'This modpack recommends at least %dMB RAM (minimum %dMB) - this server has %dMB allocated, which is below the stated minimum.',
                $recommendedMb ?? $minimumMb,
                $minimumMb,
                $serverAllocatedMb,
            );
        }

        if ($recommendedMb !== null && $serverAllocatedMb < $recommendedMb) {
            return sprintf(
                'This modpack recommends %dMB RAM - this server has %dMB allocated, which is below the recommended amount.',
                $recommendedMb,
                $serverAllocatedMb,
            );
        }

        return null;
    }
}
