# NewGeode WebGuard

**NewGeode WebGuard** is a Laravel middleware package that adds configurable request-level security checks: IP allow/block lists, trusted-proxy handling, HTTPS redirection, trap routes, rate limiting, traffic-spike protection, optional JavaScript/reCAPTCHA verification, Cloudflare Under Attack Mode integration, basic bot heuristics, honeypot detection, input sanitization, and security-event logging.

WebGuard is an additional layer, not a replacement for Laravel authentication, authorization, validation, CSRF protection, output escaping, or infrastructure-level DDoS protection.

## Requirements

- PHP **8.2 or later**
- Laravel components **10, 11, 12, or 13**
- A database connection for WebGuard's migrations and database-backed records/logs
- Google reCAPTCHA v2 keys only if reCAPTCHA verification is enabled

The package declares dependencies on `illuminate/support`, `illuminate/http`, `illuminate/cache`, and `illuminate/database`.

## Installation

Install through Composer:

```bash
composer require newgeode/webguard
```

Laravel package auto-discovery registers `NewGeode\WebGuard\WebGuardServiceProvider`.

Publish the configuration:

```bash
php artisan vendor:publish --tag=webguard-publish-config
```

This creates `config/webguard.php`. Run the application's migrations:

```bash
php artisan migrate
```

The package loads its migration automatically. It creates the verification-token table used by the challenge flow. The database log table is also used when the configured logging driver is `database`.

## Enable and register the middleware

WebGuard is disabled by default. Set the master switch in `.env`:

```env
WG_ENABLED=true
```

The service provider registers the `webguard` middleware alias. Apply it to the routes or route groups that should be protected:

```php
use Illuminate\Support\Facades\Route;

Route::middleware('webguard')->group(function () {
    Route::get('/dashboard', fn () => view('dashboard'));
});
```

You can also register the middleware globally.

**Laravel 11–13** — add it to the existing `withMiddleware` callback in `bootstrap/app.php`:

```php
use NewGeode\WebGuard\Http\Middleware\WebGuard;
use Illuminate\Foundation\Configuration\Middleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->append(WebGuard::class);
})
```

**Laravel 10** — add `NewGeode\WebGuard\Http\Middleware\WebGuard::class` to the global `$middleware` array in `app/Http/Kernel.php`.

Choose route-level or global registration as appropriate; avoid applying it twice to the same request. If you need user-specific rate limits, ensure WebGuard executes after the session and authentication middleware have resolved the current user.

## Configuration

Edit `config/webguard.php`. The master switch and individual security features are disabled by default. Enable only the features you have configured and tested.

| Configuration | Purpose | Default |
|---|---|---|
| `enabled` | Master middleware switch | `false` |
| `package.route_prefix` | Prefix for the package's verification route | `newgeode-webguard` |
| `package.cache.default` | Cache store used for counters and temporary bans | `webguard` |
| `package.cache.webguard` | Built-in file cache store | `file` |
| `package.log.default` | Security-event log destination | `database` |
| `package.log.database.table_name` | Database log table name | `ng_webguard_logs` |
| `package.log.file.channel` | Laravel log channel name | `webguard` |
| `trusted_proxies.enabled` | Configure trusted proxy addresses | `false` |
| `force_https` | Redirect non-local HTTP requests to HTTPS | `false` |
| `except` | Request paths excluded from WebGuard checks | `up`, `api/*`, `webhooks/*`, `livewire/*` |
| `ip_restriction.enabled` | Enable IP allow/block lists | `false` |
| `trap_routes.enabled` | Enable trap-path detection | `false` |
| `rate_limit.enabled` | Enable request rate limits | `false` |
| `panic_shield.enabled` | Enable global traffic-spike detection | `false` |
| `cloudflare.enabled` | Enable Cloudflare security-level integration | `false` |
| `bot_protection.enabled` | Enable user-agent/header heuristics | `false` |
| `honeypot.enabled` | Enable hidden-field detection | `false` |
| `sanitize.enabled` | Modify incoming string input | `false` |

Example environment configuration:

```env
WG_ENABLED=true
WG_ROUTE_PREFIX=newgeode-webguard
WG_TRUST_PROXY=false
WG_PROXY_LIST=
WG_FORCE_HTTPS=false
WG_EXCEPT_ROUTES=
WG_IP_RESTRICTION=false
WG_TRAP_ROUTE=false
WG_RATE_LIMIT=false
WG_PANIC_SHIELD=false
WG_CLOUDFLARE=false
WG_CLOUDFLARE_ZONE_ID=
WG_CLOUDFLARE_TOKEN=
WG_CLOUDFLARE_DEFAULT_SECURITY_LEVEL=medium
WG_BOT_PROTECTION=false
WG_HONEYPOT=false
WG_SANITIZE=false
```

Most feature-specific values can be configured through `config/webguard.php` or the corresponding `WG_*` environment variables. After changing configuration in an environment with cached configuration, run:

```bash
php artisan config:clear
```

## Security features

### IP allowlist and blocklist

Enable IP restrictions and provide individual IP addresses or CIDR ranges:

```php
'ip_restriction' => [
    'enabled' => true,
    'ip_allowlist' => [
        '192.0.2.10',
        '198.51.100.0/24',
    ],
    'ip_blocklist' => [
        '203.0.113.25',
    ],
],
```

The blocklist is checked first. If the allowlist contains entries, any IP not matching it is denied. WebGuard uses Laravel's resolved client IP, so proxy configuration must be correct when the application is behind a load balancer or reverse proxy.

### Trusted proxies

Enable this only when the application is behind a trusted proxy. Configure the actual proxy IP addresses or CIDR ranges:

```php
'trusted_proxies' => [
    'enabled' => true,
    'proxies' => [
        '10.0.0.10',
        '192.168.1.0/24',
    ],
],
```

Do **not** use `'*'` on an internet-facing application. In this package, `'*'` trusts all IPv4 and IPv6 addresses, which can allow untrusted clients to influence forwarded IP/host information. Use the proxy ranges supplied by your hosting or infrastructure provider.

### HTTPS enforcement

```php
'force_https' => true,
```

When enabled, WebGuard redirects non-local HTTP requests to HTTPS with a permanent redirect. Configure valid TLS certificates and correct proxy headers before enabling this feature.

### Trap routes

Trap routes identify requests for common sensitive-file or administrative paths. Configure the patterns and temporary-ban duration:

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

A matching request is logged, the requesting IP is temporarily banned, and WebGuard returns HTTP `403`. Review patterns carefully so they do not match legitimate application routes.

### Rate limiting

```php
'rate_limit' => [
    'enabled' => true,
    'guest_per_minute' => 60,
    'auth_per_minute' => 300,
    'ban_guest_on_exceed' => true,
    'ban_minutes' => 5,
],
```

Authenticated requests are counted using the authenticated user's identifier; guest requests are counted by IP address. When configured, guests that exceed the limit can be temporarily banned. Authenticated users are throttled but are not automatically IP-banned by this feature.

**Implementation note:** counters expire a fixed duration after the first hit; this is not a continuously sliding window or a calendar-aligned minute bucket. User-specific limits require WebGuard to run after authentication middleware.

### Panic Shield

Panic Shield counts global requests and activates temporary elevated protection when the configured requests-per-minute threshold is reached:

```php
'panic_shield' => [
    'enabled' => true,
    'spike_rpm_threshold' => 1000,
    'duration_minutes' => 30,
    'panic_guest_rpm' => 20,
    'js_challenge' => [
        'enabled' => true,
        'duration_seconds' => 10,
        'token_expiration_minutes' => 30,
    ],
],
```

During active Panic Shield mode, unverified guests can be shown the JavaScript challenge. The challenge is bound to the visitor's IP address and user agent, and its countdown is validated server-side. A successful challenge creates a verification token stored in the database; the token is not a browser cookie.

The stricter guest RPM limit is applied by the rate-limiting feature, so enable `rate_limit.enabled` as well if you want that limit enforced during Panic Shield mode.

### Optional Google reCAPTCHA v2 verification

reCAPTCHA is optional and disabled by default. To require it as part of the JavaScript challenge, configure:

```php
'panic_shield' => [
    'js_challenge' => [
        'gcaptcha' => [
            'enabled' => true,
            'public_key' => env('WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_PUBLIC_KEY'),
            'secret_key' => env('WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_SECRET_KEY'),
            'hostname' => env('WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_HOSTNAME'),
        ],
    ],
],
```

Set the corresponding environment variables:

```env
WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA=true
WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_PUBLIC_KEY=
WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_SECRET_KEY=
WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_HOSTNAME=example.com
```

Use the reCAPTCHA v2 site and secret keys for the registered domain. The hostname check is skipped when the configured hostname is empty.

### Cloudflare Under Attack Mode

WebGuard can update a Cloudflare zone's security level when Panic Shield activates:

```php
'cloudflare' => [
    'enabled' => true,
    'zone_id' => env('WG_CLOUDFLARE_ZONE_ID'),
    'token' => env('WG_CLOUDFLARE_TOKEN'),
    'default_security_level' => env('WG_CLOUDFLARE_DEFAULT_SECURITY_LEVEL', 'medium'),
    'timeout' => 10,
    'file_path' => 'webguard/under-attack.json',
],
```

The API token must have permission to edit the target zone's security level. The configured default security level must be a valid Cloudflare value supported by this package (`low`, `medium`, or `high`). WebGuard stores the state in the configured local storage path so the previous setting can be restored.

Artisan commands:

```bash
# Enable Under Attack Mode for 30 minutes
php artisan webguard:under-attack on --duration=30

# Enable it without an automatic duration
php artisan webguard:under-attack on --duration=0

# Disable Under Attack Mode and restore the configured default level
php artisan webguard:under-attack off

# Check whether the stored duration has expired and disable if needed
php artisan webguard:auto-disable-under-attack
```

To check for expiration automatically, schedule the command every minute:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('webguard:auto-disable-under-attack')->everyMinute();
```

### Bot heuristics

```php
'bot_protection' => [
    'enabled' => true,
    'block_empty_user_agent' => true,
    'accept_language' => false,
    'blocked_agents' => [
        'curl/',
        'python-requests',
        'Go-http-client',
        'libwww-perl',
        'wget',
    ],
],
```

WebGuard can reject an empty user agent, configured user-agent substrings (case-insensitive), and requests missing the `Accept` header. If `accept_language` is enabled, the request must also include `Accept-Language`.

These checks are heuristics, not definitive bot detection. Test API clients, uptime monitors, mobile apps, and other integrations before enabling them.

### Honeypot field

Enable the honeypot and add its configured hidden field to forms where it should be checked:

```php
'honeypot' => [
    'enabled' => true,
    'field' => 'webguard_field',
    'ban_minutes' => 30,
],
```

Example HTML:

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

The middleware checks unauthenticated `POST` requests. A non-empty honeypot field triggers a temporary IP ban and an HTTP `403` response.

### Input sanitization

```php
'sanitize' => [
    'enabled' => true,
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

When enabled, the configured operations are applied recursively to string request-input values. Excluded field names are left untouched.

Sanitization changes submitted data and may be inappropriate for rich text, HTML content, passwords, signatures, or other fields where exact input matters. It does not replace validation, output escaping, or a context-aware HTML sanitizer.

## Excluded routes

The default excluded patterns are:

```php
'except' => [
    'up',
    'api/*',
    'webhooks/*',
    'livewire/*',
],
```

Excluded requests bypass WebGuard's security checks after trusted-proxy setup and HTTPS enforcement. In particular, the default `api/*` exclusion means API routes do not receive WebGuard's IP restrictions, trap-route checks, bot heuristics, Panic Shield checks, rate limits, honeypot checks, temporary-ban checks, or input sanitization. Adjust the patterns if those routes should be protected.

The package's own verification endpoint is also excluded from middleware processing to avoid interfering with the challenge flow.

## Responses

WebGuard renders its package views for blocked requests:

| View | Trigger | HTTP status |
|---|---|---:|
| `access-denied` | Trap route accessed | `403` |
| `user-banned` | IP blocked or temporarily banned | `403` |
| `suspicious-traffic` | Bot heuristic rejects request | `403` |
| `too-many-requests` | Rate limit exceeded | `429` |
| `spam-detected` | Honeypot field is filled | `403` |
| `verify-connection` | Panic Shield JavaScript challenge | `202` |

Views are loaded under the `WGResourcesViews` namespace.

## Logging

The default log destination is the database table `ng_webguard_logs`:

```php
'package' => [
    'log' => [
        'default' => 'database',
        'database' => [
            'table_name' => 'ng_webguard_logs',
        ],
    ],
],
```

To use Laravel's logging system instead:

```php
'package' => [
    'log' => [
        'default' => 'file',
        'file' => [
            'channel' => 'webguard',
            'webguard' => [
                'driver' => 'daily',
                'path' => storage_path('logs/webguard/webguard.log'),
                'level' => 'debug',
                'days' => 30,
            ],
        ],
    ],
],
```

The service provider defines the configured `webguard` channel only if that channel does not already exist. Ensure the log destination is writable and that the database migration has run when using database logging.

## Cache configuration and multiple servers

WebGuard uses Laravel's cache system for request counters, temporary IP bans, Panic Shield state, and challenge state. By default, the package defines a dedicated file cache store under:

```text
storage/framework/cache/webguard/
```

For a multi-server deployment, use a shared cache backend such as Redis and set `package.cache.default` to the name of a cache store configured in the Laravel application. All application instances should share the same cache backend for consistent counters and ban state.

## Artisan command: prune expired tokens

Expired verification tokens can be deleted with:

```bash
php artisan webguard:prune-tokens
```

Schedule the command daily:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('webguard:prune-tokens')->daily();
```

On Laravel 11 and later, scheduler definitions are commonly placed in `routes/console.php`. On Laravel 10, use the application's console kernel. Ensure Laravel's scheduler is invoked by the server's cron configuration.

## Operational and security notes

- Keep WebGuard disabled until you have reviewed the configuration and tested the enabled features in your environment.
- Do not trust all proxies with `'*'`; specify known proxy addresses or ranges.
- Review the default excluded paths, especially `api/*`, before assuming every request is protected.
- Bot heuristics can block legitimate non-browser clients. Test integrations before enabling them.
- Rate-limit counters use a fixed TTL from the first hit, not a true rolling window.
- Use a shared cache store for multi-instance deployments.
- Run the token-pruning command periodically.
- Ensure WebGuard runs after authentication middleware if you rely on per-user limits.
- Keep Laravel, PHP, dependencies, and the host's web server patched. Use infrastructure-level protections for large-scale traffic attacks.

## Troubleshooting

**Configuration changes are not taking effect**

```bash
php artisan config:clear
```

If required, rebuild the configuration cache:

```bash
php artisan config:cache
```

**Challenge verification fails**

- Confirm the token-table migration has run.
- Check that the visitor's IP address and user agent remain consistent during the challenge.
- If reCAPTCHA is enabled, verify the v2 site key, secret key, and configured hostname.
- Check the configured WebGuard log destination for errors.

**API, webhook, or Livewire requests are not checked**

Review the `except` patterns. These paths are excluded by default.

**Legitimate clients are blocked**

Review the IP lists, trap-route patterns, blocked user-agent substrings, and required request headers. Disable individual features temporarily to isolate the rule causing the block.

## License

This package is distributed under the MIT License. See the package's license information for details.

## Author

**New Geode**

Composer package: [`newgeode/webguard`](https://packagist.org/packages/newgeode/webguard)
