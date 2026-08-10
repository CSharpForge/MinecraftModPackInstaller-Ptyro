<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\IsMinecraftEgg;

class IsMinecraftEggTest extends TestCase
{
    public function test_it_is_true_for_vanilla_minecraft(): void
    {
        $this->assertTrue(IsMinecraftEgg::check('Vanilla Minecraft'));
    }

    public function test_it_is_true_for_forge_minecraft(): void
    {
        $this->assertTrue(IsMinecraftEgg::check('Forge Minecraft'));
    }

    public function test_it_is_case_insensitive(): void
    {
        $this->assertTrue(IsMinecraftEgg::check('minecraft'));
        $this->assertTrue(IsMinecraftEgg::check('MINECRAFT'));
    }

    public function test_it_is_false_for_a_non_minecraft_egg(): void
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
}
