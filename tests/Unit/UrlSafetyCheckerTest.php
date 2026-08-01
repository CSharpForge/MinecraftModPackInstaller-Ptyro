<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\UrlSafetyChecker;

/**
 * Sticks to IP-literal URLs so this stays a true, network-independent unit
 * test - hostname resolution (gethostbyname()/dns_get_record()) depends on
 * the runtime environment's resolver, so hostname-based cases are covered by
 * the manual verification pass after deploy instead (see UrlSafetyChecker's
 * own docblock).
 */
class UrlSafetyCheckerTest extends TestCase
{
    public function test_it_allows_a_public_ipv4_url(): void
    {
        $this->assertTrue(UrlSafetyChecker::isSafe('https://93.184.216.34/pack.zip'));
        $this->assertTrue(UrlSafetyChecker::isSafe('http://93.184.216.34/pack.zip'));
    }

    public function test_it_rejects_non_http_schemes(): void
    {
        $this->assertFalse(UrlSafetyChecker::isSafe('ftp://93.184.216.34/pack.zip'));
        $this->assertFalse(UrlSafetyChecker::isSafe('file:///etc/passwd'));
    }

    public function test_it_rejects_malformed_urls(): void
    {
        $this->assertFalse(UrlSafetyChecker::isSafe('not a url'));
        $this->assertFalse(UrlSafetyChecker::isSafe('//no-scheme.example.com/pack.zip'));
    }

    public function test_it_rejects_loopback_addresses(): void
    {
        $this->assertFalse(UrlSafetyChecker::isSafe('http://127.0.0.1/pack.zip'));
        $this->assertFalse(UrlSafetyChecker::isSafe('http://[::1]/pack.zip'));
    }

    public function test_it_rejects_private_range_addresses(): void
    {
        $this->assertFalse(UrlSafetyChecker::isSafe('http://10.0.0.5/pack.zip'));
        $this->assertFalse(UrlSafetyChecker::isSafe('http://172.16.0.5/pack.zip'));
        $this->assertFalse(UrlSafetyChecker::isSafe('http://192.168.1.5/pack.zip'));
    }

    public function test_it_rejects_the_link_local_cloud_metadata_address(): void
    {
        // 169.254.169.254 is the AWS/GCP/Azure instance-metadata endpoint -
        // the classic SSRF-to-credential-theft target.
        $this->assertFalse(UrlSafetyChecker::isSafe('http://169.254.169.254/latest/meta-data/'));
    }

    public function test_assert_safe_throws_for_an_unsafe_url(): void
    {
        $this->expectException(\RuntimeException::class);

        UrlSafetyChecker::assertSafe('http://127.0.0.1/pack.zip');
    }

    public function test_assert_safe_does_not_throw_for_a_safe_url(): void
    {
        UrlSafetyChecker::assertSafe('https://93.184.216.34/pack.zip');
        $this->addToAssertionCount(1);
    }
}
