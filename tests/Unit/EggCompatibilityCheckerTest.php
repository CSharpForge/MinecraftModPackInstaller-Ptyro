<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\EggCompatibilityChecker;

class EggCompatibilityCheckerTest extends TestCase
{
    public function test_it_matches_when_egg_name_contains_the_loader(): void
    {
        $result = EggCompatibilityChecker::check('forge-47.2.0', '1.20.1', 'Forge Minecraft', 'ghcr.io/pterodactyl/yolks:java_8', 'java -jar server.jar');

        $this->assertSame(EggCompatibilityChecker::RESULT_MATCH, $result['result']);
        $this->assertContains('egg name', $result['matched_on']);
    }

    public function test_it_mismatches_when_egg_name_looks_like_a_different_loader(): void
    {
        $result = EggCompatibilityChecker::check('fabric-0.15.0', '1.20.1', 'Forge Minecraft', 'ghcr.io/pterodactyl/yolks:java_8', 'java -jar server.jar');

        $this->assertSame(EggCompatibilityChecker::RESULT_MISMATCH, $result['result']);
    }

    public function test_it_mismatches_when_egg_name_looks_vanilla(): void
    {
        $result = EggCompatibilityChecker::check('forge-47.2.0', '1.20.1', 'Vanilla Minecraft', 'ghcr.io/pterodactyl/yolks:java_8', 'java -jar server.jar');

        $this->assertSame(EggCompatibilityChecker::RESULT_MISMATCH, $result['result']);
    }

    public function test_it_is_unknown_when_no_loader_token_is_recognized_anywhere(): void
    {
        $result = EggCompatibilityChecker::check('forge-47.2.0', '1.20.1', 'Custom Java Server', 'ghcr.io/pterodactyl/yolks:java_8', 'java -jar server.jar');

        $this->assertSame(EggCompatibilityChecker::RESULT_UNKNOWN, $result['result']);
    }

    public function test_it_is_unknown_when_the_manifest_declares_no_loader(): void
    {
        $result = EggCompatibilityChecker::check(null, '1.20.1', 'Forge Minecraft', null, null);

        $this->assertSame(EggCompatibilityChecker::RESULT_UNKNOWN, $result['result']);
    }

    public function test_it_is_unknown_when_egg_info_could_not_be_read_at_all(): void
    {
        $result = EggCompatibilityChecker::check('forge-47.2.0', '1.20.1', null, null, null);

        $this->assertSame(EggCompatibilityChecker::RESULT_UNKNOWN, $result['result']);
    }

    public function test_it_matches_via_startup_command_even_if_egg_name_is_generic(): void
    {
        $result = EggCompatibilityChecker::check('fabric-0.15.0', '1.20.1', 'Custom Java Server', 'ghcr.io/pterodactyl/yolks:java_17', 'java -jar fabric-server-launch.jar');

        $this->assertSame(EggCompatibilityChecker::RESULT_MATCH, $result['result']);
        $this->assertContains('startup command', $result['matched_on']);
    }

    public function test_it_is_case_insensitive(): void
    {
        $result = EggCompatibilityChecker::check('FORGE-47.2.0', '1.20.1', 'forge minecraft', null, null);

        $this->assertSame(EggCompatibilityChecker::RESULT_MATCH, $result['result']);
    }

    public function test_it_ignores_unrecognized_loader_names(): void
    {
        $result = EggCompatibilityChecker::check('somethingcustom-1.0', '1.20.1', 'Forge Minecraft', null, null);

        $this->assertSame(EggCompatibilityChecker::RESULT_UNKNOWN, $result['result']);
    }

    public function test_reasons_mention_minecraft_version_when_not_found_anywhere(): void
    {
        $result = EggCompatibilityChecker::check('forge-47.2.0', '1.20.1', 'Forge Minecraft', 'ghcr.io/pterodactyl/yolks:java_8', 'java -jar server.jar');

        $this->assertSame(EggCompatibilityChecker::RESULT_MATCH, $result['result']);
        $this->assertNotEmpty(array_filter($result['reasons'], static fn (string $reason) => str_contains($reason, '1.20.1')));
    }
}
