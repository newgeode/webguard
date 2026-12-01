# NewGeode WebGuard

NewGeode WebGuard is Laravel middleware for IP restrictions, request filtering, rate limiting, temporary IP bans, bot heuristics, honeypots, input cleanup, and traffic-spike handling.

WebGuard supplements Laravel's security features; it does not replace authentication, authorization, validation, CSRF protection, output escaping, or infrastructure-level controls.

## Requirements

- PHP 8.1+
- Laravel 10, 11, 12, or 13
- Database support for the package's verification-token migration
- Google reCAPTCHA v2 keys if the Panic Shield challenge is enabled

The package declares `illuminate/support`, `illuminate/http`, `illuminate/cache`, and `illuminate/database` dependencies.

## Installation

Install the package:

```bash
composer require newgeode/webguard
```

Laravel package auto-discovery registers the service provider. Publish the configuration:

```bash
php artisan vendor:publish --tag=webguard-publish-config
```

This publishes `config/webguard.php`. Run the application's migrations to create the verification-token table:

```bash
php artisan migrate
```

## Registering the middleware

The package registers the `webguard` middleware alias. You can apply it to a route or route group:

```php
use Illuminate\Support\Facades\Route;

Route::middleware(['webguard'])->group(function () {
    Route::get('/dashboard', fn () => view('dashboard'));
});
```

Alternatively, add `WebGuard` to the global middleware stack. For Laravel 11–13, import the middleware in `bootstrap/app.php`:

```php
use NewGeode\WebGuard\Http\Middleware\WebGuard;
```

Then add it to the existing `withMiddleware` callback:

```php
$middleware->append(WebGuard::class);
```

For Laravel 10, add the middleware to the global `$middleware` array in `app/Http/Kernel.php`.

Use either global registration or route-specific registration, not both for the same requests. If you rely on user-specific rate limits or exemptions, ensure WebGuard runs after session and authentication middleware; global middleware can run before those have resolved the current user.

## Configuration

Edit the published `config/webguard.php`. WebGuard itself is enabled by default, but its main protections (IP restriction, traps, rate limiting, Panic Shield, bot protection, honeypot, and sanitization) are disabled by default.

Relevant configuration sections:

| Key | Purpose | Package default |
|---|---|---|
| `enabled` | Master middleware switch | `true` |
| `cache_store` | Cache store for counters and bans | `file` |
| `log_config` | Security log channel settings | `webguard`, daily |
| `except` | Paths that skip WebGuard checks | `up`, `api/*`, `webhooks/*`, `livewire/*`, verification endpoint |
| `trusted_proxies.enabled` | Whether to configure trusted proxies | `false` |
| `force_https` | Redirect HTTP requests to HTTPS | `false` |
| `ip_restriction.enabled` | Enable IP allow/block lists | `false` |
| `trap_routes.enabled` | Enable trap-path detection | `false` |
| `rate_limit.enabled` | Enable request counters and limits | `false` |
| `panic_shield.enabled` | Enable global traffic spike checks | `false` |
| `bot_protection.enabled` | Enable user-agent/header heuristics | `false` |
| `honeypot.enabled` | Enable hidden-field detection | `false` |
| `sanitize.enabled` | Modify incoming string values | `false` |

Most environment settings are read when configuration is loaded:

```env
WG_ENABLED=true
WG_CACHE_STORE=redis
WG_LOG_CHANNEL=webguard
WG_FORCE_HTTPS=false
```

There is no `WG_LOG_DAYS` setting in the current package configuration. Set `log_config.retention_days` in `config/webguard.php`.

## Security features

### IP restrictions

Enable the feature and configure individual IP addresses or CIDR ranges:

```php
'ip_restriction' => [
    'enabled' => true,
    'ip_allowlist' => ['192.0.2.10', '198.51.100.0/24'],
    'ip_blocklist' => ['203.0.113.25'],
],
```

The middleware checks the blocklist first. When the allowlist is non-empty, other IPs are denied. IP checks use the client IP reported by Laravel, so configure trusted proxies carefully.

### Trusted proxies

Only enable trusted proxy handling when the application is behind a proxy, and list the actual proxy addresses or CIDRs:

```php
'trusted_proxies' => [
    'enabled' => true,
    'proxies' => ['10.0.0.10', '192.168.1.0/24'],
],
```

**Do not use `'*'` on an internet-facing application.** In the current middleware, `'*'` is expanded to all IPv4 and IPv6 addresses. That trusts forwarded headers from any client and can allow IP or host spoofing. If your hosting platform uses dynamic proxy addresses, follow its documented trusted-proxy configuration.

### HTTPS enforcement

```php
'force_https' => env('WG_FORCE_HTTPS', false),
```

When enabled, non-local HTTP requests receive a permanent HTTPS redirect. Configure TLS and proxy headers correctly before enabling this option.

### Trap routes

Trap paths can catch common scans for sensitive files and administrative endpoints:

```php
'trap_routes' => [
    'enabled' => true,
    'ban_minutes' => 1440,
    'paths' => [
        '*.env*',
        'wp-admin*',
        'wp-login.php',
        'xmlrpc.php',
        '*.git*',
        'phpmyadmin*',
        'vendor/phpunit/*',
    ],
],
```

A matching request is logged, its IP is temporarily banned, and the middleware returns HTTP 403. Review patterns for your application to avoid matching legitimate routes.

### Rate limiting

Configure per-minute thresholds and whether to temporarily ban guests that exceed them:

```php
'rate_limit' => [
    'enabled' => true,
    'guest_per_minute' => 60,
    'auth_per_minute' => 300,
    'ban_guest_on_exceed' => true,
    'ban_minutes' => 10,
],
```

Authenticated-user limits use the user's auth identifier; guest limits use the client IP. The current cache key expires a fixed time after its first hit; it is not a true rolling window or a calendar-aligned minute bucket. Ensure middleware ordering allows Laravel to resolve the authenticated user before relying on separate user limits.

### Panic Shield and reCAPTCHA challenge

Panic Shield tracks global requests per minute and can apply a stricter guest limit and challenge during a traffic spike:

```php
'panic_shield' => [
    'enabled' => true,
    'spike_rpm_threshold' => 2000,
    'duration_minutes' => 10,
    'panic_guest_rpm' => 20,
    'js_challenge' => [
        'enabled' => true,
        'duration_seconds' => 10,
        'token_expiration_minutes' => 30,
        'gcaptcha' => [
            'public_key' => 'your-site-key',
            'secret_key' => 'your-secret-key',
            'hostname' => 'example.com',
        ],
    ],
],
```

Register keys for reCAPTCHA v2 and set the expected hostname for production. The hostname check is skipped when `hostname` is empty. The challenge page asks the visitor to complete reCAPTCHA, waits for the configured countdown, then reloads the page. A successful verification creates a database token tied to the visitor's IP and user agent; it does **not** create a browser cookie.

The `spike_multiplier` option shown in some older configuration examples is not used by the current middleware. The current implementation activates Panic Shield when the RPM counter exceeds `spike_rpm_threshold`.

### Bot heuristics

```php
'bot_protection' => [
    'enabled' => true,
    'block_empty_user_agent' => true,
    'blocked_agents' => [
        'curl/',
        'python-requests',
        'Go-http-client',
        'libwww-perl',
        'wget',
    ],
],
```

When enabled, WebGuard can reject an empty user agent (controlled by `block_empty_user_agent`), configured user-agent substrings (case-insensitive), and requests without `Accept` or `Accept-Language` headers. These are heuristics, not proof that a client is a bot; test integrations and API clients before enabling the feature.

### Honeypot

Enable a hidden form field to identify some automated submissions:

```php
'honeypot' => [
    'enabled' => true,
    'field' => 'webguard_field',
    'ban_minutes' => 10,
],
```

Add the field to relevant forms:

```html
<input
    type="text"
    name="webguard_field"
    value=""
    autocomplete="off"
    tabindex="-1"
    style="position:absolute;left:-9999px;"
>
```

The middleware checks unauthenticated POST requests. A filled field triggers a temporary IP ban and an HTTP 403 response.

### Input sanitization

```php
'sanitize' => [
    'enabled' => false,
    'trim_strings' => true,
    'strip_null_bytes' => true,
    'strip_tags' => true,
    'except_fields' => [
        'password',
        'confirm_password',
        'password_confirmation',
        'current_password',
        'html_body',
    ],
],
```

When enabled, configured operations are applied recursively to string input values. This can change submitted data. Sanitization does not replace validation, output escaping, authorization, or context-aware HTML sanitization.

## Excluded routes and responses

The default exclusions are `up`, `api/*`, `webhooks/*`, `livewire/*`, and `ng-webguard-verify-site-connection`. Excluded requests skip WebGuard's checks after trusted-proxy setup and HTTPS enforcement. In particular, the default `api/*` exclusion means API routes do not receive WebGuard's IP restrictions, bans, rate limits, bot checks, honeypot checks, or sanitization.

WebGuard returns package views for these conditions:

| View | Condition | Status |
|---|---|---:|
| `access-denied` | Trap path | 403 |
| `user-banned` | Blocked or temporarily banned IP | 403 |
| `suspicious-traffic` | Bot heuristic rejects the request | 403 |
| `too-many-requests` | Rate limit exceeded | 429 |
| `spam-detected` | Honeypot field is filled | 403 |
| `verify-connection` | Panic Shield challenge | 202 |

The package loads views under the `WGResourcesViews` namespace. If a security view fails to render, the current middleware returns an empty HTML response with the intended status.

## Logging

WebGuard registers a log channel if the configured channel name does not already exist. Its package defaults are:

```php
'log_config' => [
    'channel' => env('WG_LOG_CHANNEL', 'webguard'),
    'driver' => 'daily',
    'path' => storage_path('logs/webguard.log'),
    'level' => 'debug',
    'retention_days' => 30,
],
```

The provider maps `retention_days` to Laravel's daily channel `days` option when it creates the channel. If your application already defines that channel in `config/logging.php`, configure its `days` value there; WebGuard leaves existing channels unchanged.

Security events include trap-route hits, guest rate-limit bans, honeypot detections, and Panic Shield activation. Check that the selected channel and log path are valid and writable.

## Cache and operational notes

WebGuard stores counters, bans, and Panic Shield state in the configured Laravel cache store. For multiple application servers, use a shared backend such as Redis and configure `WG_CACHE_STORE` accordingly. A local file cache is not shared across servers.

Current implementation caveats to review before relying on these protections under production traffic:

- Counter initialization currently stores `0` while reporting the first hit as `1`, causing counter values to be off by one.
- Rate-limit counters use a fixed TTL from the first request, not a rolling window.
- The middleware's `'*'` trusted-proxy setting trusts all IP addresses; use explicit proxy ranges instead.
- Expired verification tokens are deleted during token lookups. For high-volume use, move pruning to a scheduled job and index `expires_at`.
- User-specific behavior depends on WebGuard running after session/authentication middleware.

## Testing

The package includes PHPUnit and Orchestra Testbench development dependencies. From the package directory, install them and run the test suite:

```bash
composer install
composer test
```

The current package tests include a cache-counter test. Add coverage for middleware decisions, the CAPTCHA rule, token expiry, and route behavior before relying on those features in production.

## Troubleshooting

**Configuration changes do not take effect**

```bash
php artisan config:clear
```

If configuration is cached in production, rebuild it after making changes:

```bash
php artisan config:cache
```

**Verification keeps failing**

- Confirm the Google reCAPTCHA v2 site and secret keys are correct.
- Confirm the configured hostname matches the hostname Google returns.
- Confirm the token table migration has run.
- Check that the IP address and user agent are consistent between verification and the redirected request.
- Check the configured log channel for verification errors.

**API, webhook, or Livewire requests bypass WebGuard**

Review the `except` patterns. Excluded requests skip most WebGuard checks by design.

**Legitimate clients are blocked**

Review the bot-protection headers and blocked-agent list, and ensure the route is not unintentionally affected by IP allowlists or trap patterns.

## License

This package is open-source software licensed under the [MIT License](https://opensource.org/licenses/MIT).

## Author

New Geode — `newgeode/webguard`
