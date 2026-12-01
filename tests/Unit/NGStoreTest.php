<?php

namespace NewGeode\WebGuard\Tests\Unit;

use NewGeode\WebGuard\Support\NGStore;
use NewGeode\WebGuard\Tests\TestCase;
use Illuminate\Support\Facades\Cache;

class NGStoreTest extends TestCase
{
    public function test_rate_limit_counter_increments(): void
    {
        config()->set('webguard.cache_store', 'array');
        Cache::store('array')->flush();

        $store = app(NGStore::class);

        $this->assertSame(1, $store->hitRateLimit('test:key'));
        $this->assertSame(2, $store->hitRateLimit('test:key'));
    }
}