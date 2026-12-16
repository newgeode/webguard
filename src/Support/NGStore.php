<?php

namespace NewGeode\WebGuard\Support;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;

use Illuminate\Support\Facades\Cache;

use RuntimeException;

class NGStore
{

    /**
     * Get the cache store instance based on the configured cache store in webguard.php.
     *
     * @return Repository
     */
    public function store(): Repository {
        return Cache::store(config('webguard.package.cache.default', 'webguard'));
    }

    /**
     * Increment a counter in the cache with a specified TTL (time-to-live).
     *
     * @param string $key The unique key for the counter.
     * @param int $ttlSeconds The time-to-live in seconds for the counter.
     * @return int The current count after incrementing.
     */
    protected function incrementCounter(string $key, int $ttlSeconds): int {

        $cache = $this->store();
        $store = $cache->getStore();

        $ttlSeconds = max(1, $ttlSeconds);

        // Ensure the cache driver supports atomic locks.
        if(!$store instanceof LockProvider){
            throw new RuntimeException(
                'WebGuard rate limiting requires a cache driver that supports atomic locks. ' .
                'Configured driver: ' . get_class($store)
            );
        }

        // Generate a safe, unique lock key.
        $lockKey = 'webguard:counter-lock:'.hash('sha256', $key);

        return $store->lock($lockKey, 10)->block(5, function ()use(
            $cache,
            $key,
            $ttlSeconds
        ){

            // Initialize the counter with expiration.
            if(!$cache->has($key)){
                $cache->put($key, 1, $ttlSeconds);
                return 1;
            }

            // Increment existing counter.
            return (int) $cache->increment($key);

        });
    }

    /**
     * Increment the requests-per-minute (RPM) counter for a specific bucket key.
     *
     * @param string $bucketKey The unique key for the RPM bucket.
     * @param int $ttlSeconds The time-to-live in seconds for the RPM bucket.
     * @return int The current count of requests in the RPM bucket.
     */
    public function incrementRpm(string $bucketKey, int $ttlSeconds = 600): int {

        return $this->incrementCounter(
            $bucketKey,
            $ttlSeconds
        );
    }

    /**
     * Increment the rate limit counter for a specific key within a rolling window.
     *
     * @param string $key The unique key for the rate limit (e.g., IP address or User ID).
     * @param int $decaySeconds The time-to-live in seconds for the rate limit counter.
     * @return int The current count of requests for the given key.
     */
    public function hitRateLimit(string $key, int $decaySeconds = 60): int {

        return $this->incrementCounter(
            $key,
            $decaySeconds
        );
    }

    /**
     * Ban an IP address for a specified duration.
     *
     * @param string $ip The IP address to ban.
     * @param int $minutes The duration of the ban in minutes (default is 30).
     * @return void
     */
    public function banIp(string $ip, int $minutes = 30): void {

        $this->store()->put(
            $this->banKey($ip),
            true,
            now()->addMinutes($minutes)
        );
    }

    /**
     * Unban an IP address manually.
     *
     * @param string $ip The IP address to unban.
     * @return void
     */
    public function unbanIp(string $ip): void {

        $this->store()->forget($this->banKey($ip));
    }

    /**
     * Check if an IP address is currently in temporary jail.
     *
     * @param string $ip The IP address to check.
     * @return bool
     */
    public function isBanned(string $ip): bool {

        return (bool) $this->store()->get($this->banKey($ip), false);
    }

    /**
     * Activate Panic Shield mode for a set duration.
     *
     * @param int $minutes The duration of the panic mode in minutes (default is 30).
     * @return void
     */
    public function activatePanic(int $minutes = 30): void {

        $this->store()->put(
            'webguard:panic_mode',
            true,
            now()->addMinutes($minutes)
        );
    }

    /**
     * Check if Panic Shield mode is currently active.
     *
     * @return bool
     */
    public function isPanicActive(): bool {

        return (bool) $this->store()->get('webguard:panic_mode', false);
    }

    /**
     * Generate a unique cache key for banning an IP address.
     *
     * @param string $ip The IP address to generate a key for.
     * @return string
     */
    protected function banKey(string $ip): string {

        return 'webguard:ban:'.sha1($ip);
    }
}