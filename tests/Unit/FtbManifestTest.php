<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\FtbManifest;

class FtbManifestTest extends TestCase
{
    private function sampleVersion(array $overrides = []): array
    {
        return array_replace_recursive([
            'status' => 'success',
            'targets' => [
                ['name' => 'minecraft', 'version' => '1.20.1', 'id' => 5],
                ['name' => 'java', 'version' => '17.0.1', 'id' => -1],
                ['name' => 'forge', 'version' => '47.2.0', 'id' => 6],
            ],
            'files' => [
                [
                    'name' => 'jei-1.20.1.jar',
                    'path' => 'mods',
                    'url' => 'https://edge.forgecdn.net/files/jei.jar',
                    'sha1' => 'abc123',
                    'type' => 'mod',
                    'clientonly' => false,
                    'serveronly' => false,
                ],
                [
                    'name' => 'server.cfg',
                    'path' => './config',
                    'url' => 'https://api.modpacks.ch/files/server.cfg',
                    'sha1' => 'def456',
                    'type' => 'config',
                    'clientonly' => false,
                    'serveronly' => false,
                ],
                [
                    'name' => 'client-only-mod.jar',
                    'path' => 'mods',
                    'url' => 'https://edge.forgecdn.net/files/clientonly.jar',
                    'sha1' => 'ghi789',
                    'type' => 'mod',
                    'clientonly' => true,
                    'serveronly' => false,
                ],
            ],
        ], $overrides);
    }

    public function test_it_parses_minecraft_version_and_forge_loader(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion());

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
        $this->assertSame('forge', $manifest->modLoaderName);
        $this->assertSame('47.2.0', $manifest->modLoaderVersion);
    }

    public function test_it_ignores_java_as_a_loader_target(): void
    {
        $manifest = FtbManifest::fromArray([
            'targets' => [
                ['name' => 'minecraft', 'version' => '1.20.1'],
                ['name' => 'java', 'version' => '17.0.1'],
            ],
            'files' => [],
        ]);

        $this->assertNull($manifest->modLoaderName);
        $this->assertNull($manifest->modLoaderVersion);
    }

    public function test_it_buckets_mod_typed_files_into_mods_written_to_mods_folder(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion());

        $this->assertCount(1, $manifest->mods);
        $this->assertSame('jei-1.20.1.jar', $manifest->mods[0]->fileName);
        $this->assertSame('https://edge.forgecdn.net/files/jei.jar', $manifest->mods[0]->downloadUrl);
        $this->assertNull($manifest->mods[0]->destinationPath);
    }

    public function test_it_buckets_non_mod_files_into_remote_overrides_with_their_own_path(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion());

        $this->assertCount(1, $manifest->remoteOverrides);
        $this->assertSame('config/server.cfg', $manifest->remoteOverrides[0]->destinationPath);
        $this->assertSame('https://api.modpacks.ch/files/server.cfg', $manifest->remoteOverrides[0]->downloadUrl);
    }

    public function test_it_skips_clientonly_files(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion());

        $fileNames = array_map(static fn ($entry) => $entry->fileName, $manifest->mods);
        $this->assertNotContains('client-only-mod.jar', $fileNames);
    }

    public function test_it_has_no_folder_based_overrides(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion());

        $this->assertSame([], $manifest->overridesFolders);
    }

    public function test_it_exposes_sha1_for_mods_and_remote_overrides(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion());

        $this->assertSame('abc123', $manifest->mods[0]->sha1);
        $this->assertSame('def456', $manifest->remoteOverrides[0]->sha1);
    }

    public function test_it_parses_memory_specs(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion([
            'specs' => ['minimum' => 4096, 'recommended' => 6144],
        ]));

        $this->assertSame(4096, $manifest->minimumMemoryMb);
        $this->assertSame(6144, $manifest->recommendedMemoryMb);
    }

    public function test_it_tolerates_missing_specs(): void
    {
        $manifest = FtbManifest::fromArray($this->sampleVersion());

        $this->assertNull($manifest->minimumMemoryMb);
        $this->assertNull($manifest->recommendedMemoryMb);
    }

    public function test_it_tolerates_missing_targets_and_files(): void
    {
        $manifest = FtbManifest::fromArray([]);

        $this->assertNull($manifest->minecraftVersion);
        $this->assertNull($manifest->modLoaderName);
        $this->assertSame([], $manifest->mods);
        $this->assertSame([], $manifest->remoteOverrides);
    }

    public function test_it_skips_files_missing_a_name_or_url(): void
    {
        $manifest = FtbManifest::fromArray([
            'targets' => [],
            'files' => [
                ['name' => 'no-url.jar', 'path' => 'mods'],
                ['url' => 'https://example.com/no-name.jar', 'path' => 'mods'],
            ],
        ]);

        $this->assertSame([], $manifest->mods);
    }

    public function test_from_json_parses_a_raw_version_string(): void
    {
        $manifest = FtbManifest::fromJson(json_encode($this->sampleVersion()));

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
        $this->assertCount(1, $manifest->mods);
        $this->assertCount(1, $manifest->remoteOverrides);
    }

    public function test_from_json_rejects_non_object_json(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        FtbManifest::fromJson('"just a string"');
    }

    public function test_from_json_rejects_invalid_json(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        FtbManifest::fromJson('{not valid json');
    }
}
