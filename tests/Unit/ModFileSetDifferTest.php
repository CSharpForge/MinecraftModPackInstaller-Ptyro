<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModFileSetDiffer;

class ModFileSetDifferTest extends TestCase
{
    public function test_it_finds_paths_present_in_previous_but_not_new(): void
    {
        $removed = ModFileSetDiffer::toRemove(
            ['mods/a.jar', 'mods/b.jar', 'mods/c.jar'],
            ['mods/a.jar', 'mods/c.jar'],
        );

        $this->assertSame(['mods/b.jar'], $removed);
    }

    public function test_a_fresh_install_with_no_previous_paths_removes_nothing(): void
    {
        $removed = ModFileSetDiffer::toRemove([], ['mods/a.jar', 'mods/b.jar']);

        $this->assertSame([], $removed);
    }

    public function test_identical_sets_remove_nothing(): void
    {
        $paths = ['mods/a.jar', 'mods/b.jar'];

        $this->assertSame([], ModFileSetDiffer::toRemove($paths, $paths));
    }

    public function test_everything_removed_when_new_set_is_empty(): void
    {
        $removed = ModFileSetDiffer::toRemove(['mods/a.jar', 'mods/b.jar'], []);

        $this->assertSame(['mods/a.jar', 'mods/b.jar'], $removed);
    }

    public function test_comparison_is_exact_and_case_sensitive(): void
    {
        $removed = ModFileSetDiffer::toRemove(['mods/JEI-1.20.jar'], ['mods/jei-1.20.jar']);

        $this->assertSame(['mods/JEI-1.20.jar'], $removed);
    }
}
