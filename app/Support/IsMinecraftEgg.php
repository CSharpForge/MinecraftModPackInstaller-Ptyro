<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

class IsMinecraftEgg
{
    public static function check(?string $eggName): bool
    {
        return $eggName !== null && str_contains(strtolower($eggName), 'minecraft');
    }
}
