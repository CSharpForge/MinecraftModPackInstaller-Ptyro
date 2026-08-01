<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModpackManifest;

class ModpackManifestTest extends TestCase
{
    private function sampleManifest(array $overrides = []): array
    {
        return array_replace_recursive([
            'minecraft' => [
                'version' => '1.20.1',
                'modLoaders' => [
                    ['id' => 'forge-47.2.0', 'primary' => true],
                ],
            ],
            'overrides' => 'overrides',
            'files' => [
                ['projectID' => 111, 'fileID' => 1001, 'required' => true],
                ['projectID' => 222, 'fileID' => 1002, 'required' => true],
            ],
        ], $overrides);
    }

    public function test_it_parses_minecraft_version_and_primary_loader(): void
    {
        $manifest = ModpackManifest::fromArray($this->sampleManifest());

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
        $this->assertSame('forge-47.2.0', $manifest->modLoader);
    }

    public function test_it_picks_the_loader_explicitly_marked_primary_when_multiple_are_listed(): void
    {
        $manifest = ModpackManifest::fromArray($this->sampleManifest([
            'minecraft' => [
                'modLoaders' => [
                    ['id' => 'forge-47.2.0', 'primary' => false],
                    ['id' => 'fabric-0.15.0', 'primary' => true],
                ],
            ],
        ]));

        $this->assertSame('fabric-0.15.0', $manifest->modLoader);
    }

    public function test_it_falls_back_to_the_first_loader_when_none_is_marked_primary(): void
    {
        $manifest = ModpackManifest::fromArray($this->sampleManifest([
            'minecraft' => [
                'modLoaders' => [
                    ['id' => 'forge-47.2.0'],
                    ['id' => 'fabric-0.15.0'],
                ],
            ],
        ]));

        $this->assertSame('forge-47.2.0', $manifest->modLoader);
    }

    public function test_it_extracts_mod_file_ids_in_order(): void
    {
        $manifest = ModpackManifest::fromArray($this->sampleManifest());

        $this->assertSame([1001, 1002], $manifest->modFileIds);
    }

    public function test_it_defaults_the_overrides_folder_when_missing(): void
    {
        $data = $this->sampleManifest();
        unset($data['overrides']);

        $manifest = ModpackManifest::fromArray($data);

        $this->assertSame('overrides', $manifest->overridesFolder);
    }

    public function test_it_respects_a_custom_overrides_folder_name(): void
    {
        $manifest = ModpackManifest::fromArray($this->sampleManifest(['overrides' => 'clientoverrides']));

        $this->assertSame('clientoverrides', $manifest->overridesFolder);
    }

    public function test_it_tolerates_missing_minecraft_version_and_loader(): void
    {
        $manifest = ModpackManifest::fromArray(['files' => []]);

        $this->assertNull($manifest->minecraftVersion);
        $this->assertNull($manifest->modLoader);
        $this->assertSame([], $manifest->modFileIds);
    }

    public function test_it_skips_file_entries_missing_a_fileID(): void
    {
        $data = $this->sampleManifest();
        $data['files'] = [
            ['projectID' => 111, 'fileID' => 1001],
            ['projectID' => 333],
        ];

        $manifest = ModpackManifest::fromArray($data);

        $this->assertSame([1001], $manifest->modFileIds);
    }

    public function test_it_exposes_project_and_file_id_pairs_for_each_entry(): void
    {
        $manifest = ModpackManifest::fromArray($this->sampleManifest());

        $this->assertSame([
            ['projectId' => 111, 'fileId' => 1001],
            ['projectId' => 222, 'fileId' => 1002],
        ], $manifest->entries);
    }

    public function test_entries_omit_project_id_when_missing_but_keep_file_id(): void
    {
        $data = $this->sampleManifest();
        $data['files'] = [['fileID' => 1001]];

        $manifest = ModpackManifest::fromArray($data);

        $this->assertSame([['projectId' => null, 'fileId' => 1001]], $manifest->entries);
        $this->assertSame([1001], $manifest->modFileIds);
    }

    public function test_from_json_parses_a_raw_manifest_string(): void
    {
        $manifest = ModpackManifest::fromJson(json_encode($this->sampleManifest()));

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
        $this->assertCount(2, $manifest->modFileIds);
    }

    public function test_from_json_rejects_non_object_json(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ModpackManifest::fromJson('"just a string"');
    }

    public function test_from_json_rejects_invalid_json(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ModpackManifest::fromJson('{not valid json');
    }
}
