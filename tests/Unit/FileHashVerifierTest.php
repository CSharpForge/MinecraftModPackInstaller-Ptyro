<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\FileHashVerifier;

class FileHashVerifierTest extends TestCase
{
    public function test_it_passes_when_no_hash_is_expected(): void
    {
        $this->assertTrue(FileHashVerifier::matches(null, 'anything at all'));
        $this->assertTrue(FileHashVerifier::matches('', 'anything at all'));
    }

    public function test_it_passes_when_the_hash_matches(): void
    {
        $content = 'hello world';
        $this->assertTrue(FileHashVerifier::matches(sha1($content), $content));
    }

    public function test_it_is_case_insensitive(): void
    {
        $content = 'hello world';
        $this->assertTrue(FileHashVerifier::matches(strtoupper(sha1($content)), $content));
    }

    public function test_it_fails_when_the_hash_does_not_match(): void
    {
        $this->assertFalse(FileHashVerifier::matches(sha1('expected content'), 'different content'));
    }
}
