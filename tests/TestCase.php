<?php

namespace NewGeode\WebGuard\Tests;

use NewGeode\WebGuard\WebGuardServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [WebGuardServiceProvider::class];
    }
}