<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModrinthManifest;

class ModrinthManifestTest extends TestCase
{
    private function sampleManifest(array $overrides = []): array
    {
        return array_replace_recursive([
            'formatVersion' => 1,
            'game' => 'minecraft',
            'versionId' => '1.0.0',
            'name' => 'Sample Pack',
            'dependencies' => [
                'minecraft' => '1.20.1',
                'forge' => '47.2.0',
            ],
            'files' => [
                [
                    'path' => 'mods/sodium-fabric-0.5.jar',
                    'hashes' => ['sha1' => 'abc123'],
                    'downloads' => ['https://cdn.modrinth.com/data/sodium/versions/x/sodium.jar'],
                ],
                [
                    'path' => 'mods/lithium.jar',
                    'hashes' => ['sha1' => 'def456'],
                    'downloads' => ['https://cdn.modrinth.com/data/lithium/versions/y/lithium.jar'],
                ],
            ],
        ], $overrides);
    }

    public function test_it_parses_minecraft_version_and_forge_loader(): void
    {
        $manifest = ModrinthManifest::fromArray($this->sampleManifest());

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
        $this->assertSame('forge', $manifest->modLoaderName);
        $this->assertSame('47.2.0', $manifest->modLoaderVersion);
    }

    public function test_it_recognizes_fabric_loader_dependency_key(): void
    {
        $manifest = ModrinthManifest::fromArray($this->sampleManifest([
            'dependencies' => ['minecraft' => '1.20.1', 'forge' => null, 'fabric-loader' => '0.15.0'],
        ]));

        $this->assertSame('fabric', $manifest->modLoaderName);
        $this->assertSame('0.15.0', $manifest->modLoaderVersion);
    }

    public function test_it_recognizes_quilt_and_neoforge_dependency_keys(): void
    {
        $quilt = ModrinthManifest::fromArray($this->sampleManifest([
            'dependencies' => ['minecraft' => '1.20.1', 'forge' => null, 'quilt-loader' => '0.21.0'],
        ]));
        $this->assertSame('quilt', $quilt->modLoaderName);

        $neoforge = ModrinthManifest::fromArray($this->sampleManifest([
            'dependencies' => ['minecraft' => '1.20.1', 'forge' => null, 'neoforge' => '20.4.190'],
        ]));
        $this->assertSame('neoforge', $neoforge->modLoaderName);
    }

    public function test_it_tolerates_missing_dependencies(): void
    {
        $manifest = ModrinthManifest::fromArray(['files' => []]);

        $this->assertNull($manifest->minecraftVersion);
        $this->assertNull($manifest->modLoaderName);
        $this->assertNull($manifest->modLoaderVersion);
    }

    public function test_it_resolves_mods_directly_with_no_extra_lookup_needed(): void
    {
        $manifest = ModrinthManifest::fromArray($this->sampleManifest());

        $this->assertCount(2, $manifest->mods);
        $this->assertSame('sodium-fabric-0.5.jar', $manifest->mods[0]->fileName);
        $this->assertSame('https://cdn.modrinth.com/data/sodium/versions/x/sodium.jar', $manifest->mods[0]->downloadUrl);
        $this->assertSame('abc123', $manifest->mods[0]->sourceFileId);
        $this->assertSame('abc123', $manifest->mods[0]->sha1);
        $this->assertNull($manifest->mods[0]->sourceProjectId);
    }

    public function test_it_skips_files_missing_a_download_url_or_path(): void
    {
        // Assign 'files' directly rather than via sampleManifest()'s $overrides -
        // array_replace_recursive merges list arrays by index, so passing a
        // shorter/different 'files' list through $overrides would merge with
        // the base sample's entries instead of replacing them.
        $data = $this->sampleManifest();
        $data['files'] = [
            ['path' => 'mods/valid.jar', 'downloads' => ['https://example.com/valid.jar'], 'hashes' => []],
            ['path' => 'mods/no-download.jar', 'downloads' => [], 'hashes' => []],
            ['downloads' => ['https://example.com/no-path.jar'], 'hashes' => []],
        ];

        $manifest = ModrinthManifest::fromArray($data);

        $this->assertCount(1, $manifest->mods);
        $this->assertSame('valid.jar', $manifest->mods[0]->fileName);
    }

    public function test_it_always_lists_overrides_and_server_overrides_as_candidate_folders(): void
    {
        $manifest = ModrinthManifest::fromArray($this->sampleManifest());

        $this->assertSame(['overrides', 'server-overrides'], $manifest->overridesFolders);
    }

    public function test_from_json_parses_a_raw_manifest_string(): void
    {
        $manifest = ModrinthManifest::fromJson(json_encode($this->sampleManifest()));

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
        $this->assertCount(2, $manifest->mods);
    }

    public function test_from_json_rejects_non_object_json(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ModrinthManifest::fromJson('"just a string"');
    }

    public function test_from_json_rejects_invalid_json(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ModrinthManifest::fromJson('{not valid json');
    }
}
