<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * The egg's own name alone is not a reliable "is this Minecraft" signal -
 * confirmed live 2026-08-10 that this deployment's Minecraft nest has eggs
 * named "Paper", "Sponge (SpongeVanilla)", "Fabric", "NeoForge", and "Forge
 * Enhanced", none of which contain the substring "minecraft" even though
 * they're all Minecraft servers. The nest name ("Minecraft") is the
 * authoritative per-game grouping and is checked first; egg name is kept as
 * a fallback for panels where an egg happens to name itself directly (e.g.
 * "Vanilla Minecraft") but isn't grouped under an aptly-named nest.
 */
class IsMinecraftEgg
{
    public static function check(?string $eggName, ?string $nestName = null): bool
    {
        return self::containsMinecraft($nestName) || self::containsMinecraft($eggName);
    }

    private static function containsMinecraft(?string $value): bool
    {
        return $value !== null && str_contains(strtolower($value), 'minecraft');
    }
}
