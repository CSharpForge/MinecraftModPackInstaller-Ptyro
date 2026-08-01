<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\MemoryAdvisor;

class MemoryAdvisorTest extends TestCase
{
    public function test_it_returns_null_when_the_pack_declares_no_memory_spec(): void
    {
        $this->assertNull(MemoryAdvisor::reason(null, null, 1024));
    }

    public function test_it_returns_null_when_the_server_meets_the_recommended_amount(): void
    {
        $this->assertNull(MemoryAdvisor::reason(4096, 2048, 4096));
        $this->assertNull(MemoryAdvisor::reason(4096, 2048, 8192));
    }

    public function test_it_warns_when_below_the_recommended_amount(): void
    {
        $reason = MemoryAdvisor::reason(4096, 2048, 3000);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('4096MB', $reason);
        $this->assertStringContainsString('3000MB', $reason);
    }

    public function test_it_warns_more_strongly_when_below_the_stated_minimum(): void
    {
        $reason = MemoryAdvisor::reason(4096, 2048, 1024);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('minimum 2048MB', $reason);
        $this->assertStringContainsString('1024MB', $reason);
    }

    public function test_it_checks_only_minimum_when_no_recommended_value_is_given(): void
    {
        $this->assertNull(MemoryAdvisor::reason(null, 2048, 2048));
        $this->assertNotNull(MemoryAdvisor::reason(null, 2048, 1024));
    }
}
