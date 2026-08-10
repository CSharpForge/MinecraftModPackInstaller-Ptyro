<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\CurseForgeClient;

class CurseForgeClientTest extends HttpFacadeTestCase
{
    public function test_has_api_key_is_false_for_null_or_blank_key(): void
    {
        $this->assertFalse((new CurseForgeClient(null))->hasApiKey());
        $this->assertFalse((new CurseForgeClient(''))->hasApiKey());
    }

    public function test_has_api_key_is_true_for_a_real_key(): void
    {
        $this->assertTrue((new CurseForgeClient('some-key'))->hasApiKey());
    }

    public function test_search_modpacks_sends_the_api_key_header_and_scopes_to_minecraft_modpacks(): void
    {
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        (new CurseForgeClient('secret-key'))->searchModpacks('all the mods');

        Http::assertSent(function (Request $request) {
            return str_starts_with($request->url(), 'https://api.curseforge.com/v1/mods/search?')
                && $request['gameId'] == CurseForgeClient::GAME_ID_MINECRAFT
                && $request['classId'] == CurseForgeClient::CLASS_ID_MODPACKS
                && $request['searchFilter'] === 'all the mods'
                && $request->header('x-api-key')[0] === 'secret-key';
        });
    }

    public function test_search_modpacks_omits_search_filter_when_blank(): void
    {
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        (new CurseForgeClient('secret-key'))->searchModpacks('');

        Http::assertSent(fn (Request $request) => !str_contains($request->url(), 'searchFilter'));
    }

    public function test_search_modpacks_caps_page_size_at_fifty(): void
    {
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        (new CurseForgeClient('secret-key'))->searchModpacks('x', 0, 500);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'pageSize=50'));
    }

    public function test_a_custom_base_url_is_used_instead_of_real_curseforge(): void
    {
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        (new CurseForgeClient('proxy-token', 'https://proxy.test/v1'))->searchModpacks('all the mods');

        Http::assertSent(function (Request $request) {
            return str_starts_with($request->url(), 'https://proxy.test/v1/mods/search?')
                && $request->header('x-api-key')[0] === 'proxy-token';
        });
    }

    public function test_a_null_base_url_falls_back_to_real_curseforge(): void
    {
        Http::fake(['*' => Http::response(['data' => []], 200)]);

        (new CurseForgeClient('secret-key', null))->searchModpacks();

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.curseforge.com/v1/mods/search'));
    }

    public function test_download_sends_the_api_key_header(): void
    {
        $destination = tempnam(sys_get_temp_dir(), 'cfclient-test-');
        Http::fake(['*' => Http::response('file-bytes', 200)]);

        try {
            (new CurseForgeClient('secret-key'))->download('https://example.test/f.zip', $destination);

            Http::assertSent(fn (Request $request) => $request->header('x-api-key')[0] === 'secret-key');
        } finally {
            @unlink($destination);
        }
    }

    public function test_get_mod_files_hits_the_expected_endpoint(): void
    {
        Http::fake(['*' => Http::response(['data' => [['id' => 1]]], 200)]);

        $result = (new CurseForgeClient('secret-key'))->getModFiles(285109);

        $this->assertSame([['id' => 1]], $result['data']);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/mods/285109/files'));
    }

    public function test_get_file_returns_just_the_data_payload(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 4612979, 'downloadUrl' => 'https://example.test/f.zip']], 200)]);

        $file = (new CurseForgeClient('secret-key'))->getFile(285109, 4612979);

        $this->assertSame('https://example.test/f.zip', $file['downloadUrl']);
    }

    public function test_get_mod_returns_just_the_data_payload(): void
    {
        Http::fake(['*' => Http::response(['data' => ['id' => 285109, 'name' => 'RLCraft']], 200)]);

        $mod = (new CurseForgeClient('secret-key'))->getMod(285109);

        $this->assertSame('RLCraft', $mod['name']);
    }

    public function test_get_files_posts_the_requested_file_ids(): void
    {
        Http::fake(['*' => Http::response(['data' => [['id' => 1001], ['id' => 1002]]], 200)]);

        $result = (new CurseForgeClient('secret-key'))->getFiles([1001, 1002]);

        $this->assertCount(2, $result);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.curseforge.com/v1/mods/files'
                && $request['fileIds'] === [1001, 1002];
        });
    }

    public function test_get_files_returns_early_without_a_request_when_given_no_ids(): void
    {
        Http::fake();

        $result = (new CurseForgeClient('secret-key'))->getFiles([]);

        $this->assertSame([], $result);
        Http::assertNothingSent();
    }

    public function test_a_rejected_response_throws(): void
    {
        Http::fake(['*' => Http::response('Forbidden: API Key missing or invalid', 403)]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);

        (new CurseForgeClient('bad-key'))->searchModpacks();
    }

    public function test_a_403_is_not_retried(): void
    {
        Http::fake(['*' => Http::response('Forbidden', 403)]);

        try {
            (new CurseForgeClient('bad-key'))->searchModpacks();
        } catch (\Illuminate\Http\Client\RequestException $exception) {
            // expected - assert below that only one attempt was made
        }

        Http::assertSentCount(1);
    }

    public function test_a_transient_429_is_retried_and_eventually_succeeds(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push('Too Many Requests', 429)
                ->push('Too Many Requests', 429)
                ->push(['data' => []], 200),
        ]);

        $result = (new CurseForgeClient('secret-key'))->searchModpacks();

        $this->assertSame([], $result['data']);
        Http::assertSentCount(3);
    }

    public function test_repeated_5xx_failures_exhaust_retries_and_throw(): void
    {
        Http::fake(['*' => Http::response('Internal Server Error', 500)]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);

        try {
            (new CurseForgeClient('secret-key'))->searchModpacks();
        } finally {
            // Laravel's retry() takes a total attempt count, not a number of
            // *additional* retries - retry(3, ...) is 3 attempts total.
            Http::assertSentCount(3);
        }
    }
}
