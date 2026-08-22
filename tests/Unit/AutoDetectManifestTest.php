<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Http;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\CurseForgeClient;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\CurseForgeSource;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\AutoDetectManifest;

/**
 * Covers the auto-detection dance shared by DirectUrlSource and UploadSource
 * (both delegate parseManifest() here). Uses HttpFacadeTestCase because the
 * manifest.json branch delegates to a real CurseForgeSource, whose
 * parseManifest() bulk-resolves file IDs over HTTP.
 */
class AutoDetectManifestTest extends HttpFacadeTestCase
{
    private string $extractDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extractDir = sys_get_temp_dir() . '/mpi-autodetect-' . uniqid();
        mkdir($this->extractDir, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->extractDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->extractDir);
        parent::tearDown();
    }

    public function test_it_parses_a_modrinth_index_json_without_any_http_call(): void
    {
        file_put_contents($this->extractDir . '/modrinth.index.json', json_encode([
            'formatVersion' => 1,
            'game' => 'minecraft',
            'versionId' => '1.0.0',
            'name' => 'Sample Pack',
            'dependencies' => ['minecraft' => '1.20.1', 'forge' => '47.2.0'],
            'files' => [],
        ]));

        $manifest = AutoDetectManifest::parse($this->extractDir, new CurseForgeSource(new CurseForgeClient('unused')));

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
    }

    public function test_it_delegates_a_manifest_json_to_curseforge_source(): void
    {
        Http::fake(['*' => Http::response(['data' => [
            ['id' => 111, 'fileName' => 'examplemod.jar', 'displayName' => 'Example Mod', 'downloadUrl' => 'https://cdn.test/examplemod.jar'],
        ]], 200)]);

        file_put_contents($this->extractDir . '/manifest.json', json_encode([
            'minecraft' => ['version' => '1.20.1', 'modLoaders' => [['id' => 'forge-47.2.0', 'primary' => true]]],
            'files' => [['projectID' => 222, 'fileID' => 111]],
            'overrides' => 'overrides',
        ]));

        $manifest = AutoDetectManifest::parse($this->extractDir, new CurseForgeSource(new CurseForgeClient('secret')));

        $this->assertSame('1.20.1', $manifest->minecraftVersion);
        $this->assertSame('examplemod.jar', $manifest->mods[0]->fileName);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/mods/files'));
    }

    public function test_it_throws_when_neither_manifest_is_present(): void
    {
        $this->expectException(\RuntimeException::class);

        AutoDetectManifest::parse($this->extractDir, new CurseForgeSource(new CurseForgeClient('unused')));
    }
}
