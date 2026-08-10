<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\IsMinecraftEgg;

class IsMinecraftEggTest extends TestCase
{
    public function test_it_is_true_for_vanilla_minecraft_by_egg_name_alone(): void
    {
        $this->assertTrue(IsMinecraftEgg::check('Vanilla Minecraft'));
    }

    public function test_it_is_true_for_forge_minecraft_by_egg_name_alone(): void
    {
        $this->assertTrue(IsMinecraftEgg::check('Forge Minecraft'));
    }

    public function test_it_is_case_insensitive(): void
    {
        $this->assertTrue(IsMinecraftEgg::check('minecraft'));
        $this->assertTrue(IsMinecraftEgg::check('MINECRAFT'));
    }

    public function test_it_is_false_for_a_non_minecraft_egg_with_no_nest_given(): void
    {
        $this->assertFalse(IsMinecraftEgg::check('Custom Java Server'));
    }

    public function test_it_is_false_for_null(): void
    {
        $this->assertFalse(IsMinecraftEgg::check(null));
    }

    public function test_it_is_false_for_an_empty_string(): void
    {
        $this->assertFalse(IsMinecraftEgg::check(''));
    }

    /**
     * Regression coverage: confirmed live 2026-08-10 that a real panel's
     * Minecraft nest has eggs named "Paper", "Sponge (SpongeVanilla)",
     * "Fabric", "NeoForge", and "Forge Enhanced" - none contain "minecraft"
     * in the egg name itself, so the nest name has to be checked too.
     */
    public function test_it_is_true_via_nest_name_when_egg_name_does_not_mention_minecraft(): void
    {
        $this->assertTrue(IsMinecraftEgg::check('Forge Enhanced', 'Minecraft'));
        $this->assertTrue(IsMinecraftEgg::check('Paper', 'Minecraft'));
        $this->assertTrue(IsMinecraftEgg::check('Sponge (SpongeVanilla)', 'Minecraft'));
        $this->assertTrue(IsMinecraftEgg::check('Fabric', 'Minecraft'));
        $this->assertTrue(IsMinecraftEgg::check('NeoForge', 'Minecraft'));
    }

    public function test_it_is_true_via_nest_name_alone_when_egg_name_is_null(): void
    {
        $this->assertTrue(IsMinecraftEgg::check(null, 'Minecraft'));
    }

    public function test_it_is_false_when_neither_egg_nor_nest_name_mention_minecraft(): void
    {
        $this->assertFalse(IsMinecraftEgg::check('Rust', 'Survival Games'));
    }
}
