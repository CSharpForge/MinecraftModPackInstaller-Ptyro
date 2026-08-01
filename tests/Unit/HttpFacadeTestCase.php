<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Bootstraps just enough of the Laravel container for the Http facade
 * (Illuminate\Support\Facades\Http) to work in isolation, without pulling in
 * the full framework/Testbench. Real network calls are never made - every
 * test using this base class must call Http::fake() before issuing requests.
 */
abstract class HttpFacadeTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container();
        $container->singleton(HttpFactory::class, fn () => new HttpFactory());
        Facade::setFacadeApplication($container);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }
}
