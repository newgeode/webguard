<?php

return [

    'enabled' => env('WG_ENABLED', false),
    
    'package' => [

        /*
         * Route Prefix:
         * 
         * - Define a prefix for the package's routes.
         * - This is useful if you want to group the package's routes under a specific URL segment.
         * - For example, if you set this to 'newgeode-webguard', the routes will be accessible at '/newgeode-webguard/...'.
         * - If you leave this empty, the routes will be accessible at the root level.
         */
        'route_prefix' => env('WG_ROUTE_PREFIX', 'newgeode-webguard'),

        /*
         * Cache Configuration:
         * 
         * - Define the cache store configuration for WebGuard.
         * - Note: Do not change this unless you know what you're doing.
         */
        'cache' => [

            /*
             * Default cache store for WebGuard.
             * This is the cache store that will be used for all WebGuard caching operations.
             * Defaults to 'webguard' so it works out-of-the-box on without DB load.
             * Other options: 'file', 'database', 'redis', 'memcached', etc.
             * Check Laravel's cache documentation for more options.
             */
            'default' => 'webguard',

            /*
             * Cache store configuration for WebGuard.
             * This defines the settings for the 'webguard' cache store.
             * Do not change this unless you know what you're doing.
             * If you want to use a different cache store, change the 'default' option above.
             */
            'webguard' => [

                'driver' => 'file',

                'path' => storage_path('framework/cache/webguard/data'),

                'lock_path' => storage_path('framework/cache/webguard/locks'),
            ],
        ],

        /*
         * Log Configuration:
         * 
         * - Define the log channel configuration for WebGuard.
         * - Note: Do not change this unless you know what you're doing.
         */
        'log' => [

            'default' => 'database', // 'database' or 'file'.

            /*
             * This config stores logs in the database table "ng_webguard_logs"
             */
            'database' => [

                'table_name' => 'ng_webguard_logs'
            ],

            /* 
             * This config stores logs in files in "storage/logs/webguard/webguard.log"
             */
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

    /*
     * Trusted Proxies
     */
    'trusted_proxies' => [

        'enabled' => env('WG_TRUST_PROXY', false),

        /*
         * List of trusted proxy IP addresses or CIDR ranges.
         * Example: ['127.0.0.1', '10.0.0.0/8']
         */
        'proxies' => env('WG_PROXY_LIST', ''),
    ],

    
    /*
     * HTTPS Enforcement
     * Make sure to configure your web server and SSL certificates properly before enabling this option.
     * Not working on localhost without proper SSL setup, so use with caution in development environments.
     */
    'force_https' => env('WG_FORCE_HTTPS', false),


    /*
     * Route Exclusions
     * Routes that match these patterns will be excluded from WebGuard checks.
     */
    'except' => env('WG_EXCEPT_ROUTES', [
        'up',
        'api/*',
        'webhooks/*',
        'livewire/*',
    ]),


    /*
     * IP Restriction
     * Allowlist and blocklist for IP addresses.
     */
    'ip_restriction' => [

        'enabled' => env('WG_IP_RESTRICTION', false),

        /*
         * List of IP addresses or CIDR ranges that are allowed to access the application.
         * If this list is not empty, only these IPs will be allowed.
         */
        'ip_allowlist' => env('WG_IP_RESTRICTION_ALLOW_LIST', [
            // '127.0.0.1',
        ]),

        /*
         * List of IP addresses or CIDR ranges that are blocked from accessing the application.
         * If an IP is in this list, it will be denied access regardless of the allowlist.
         */
        'ip_blocklist' => env('WG_IP_RESTRICTION_BLOCK_LIST', [
            // Static permanently blocked IPs or CIDRs
        ]),
    ],

    
    /*
     * Trap Routes
     * Routes that match these patterns will be treated as honeypots and trigger a ban if accessed.
     */
    'trap_routes' => [

        'enabled' => env('WG_TRAP_ROUTE', false),

        /*
         * Duration of the ban in minutes for routes that match the trap patterns.
         */
        'ban_minutes' => env('WG_TRAP_ROUTE_BAN_MINUTE', 1440), // 24 hours

        /*
         * List of route patterns to treat as traps.
         * Use wildcards (*) to match multiple routes.
         */
        'paths' => env('WG_TRAP_ROUTE_PATH', [
            '*.env*',
            'wp-admin*',
            'wp-login.php',
            'xmlrpc.php',
            '*.git*',
            'phpmyadmin*',
            'vendor/phpunit/*',
        ]),
    ],


    /*
     * Rate Limiting
     * Configure rate limits for guests and authenticated users.
     */
    'rate_limit' => [

        'enabled' => env('WG_RATE_LIMIT', false),

        /*
         * Guests typically have lower limits to prevent abuse.
         */
        'guest_per_minute' => env('WG_RATE_LIMIT_GUEST_PER_MINUTE', 60),

        /*
         * Authenticated users typically have higher limits,
         * especially for SaaS applications where users may be auto-saving or editing content frequently.
         */
        'auth_per_minute' => env('WG_RATE_LIMIT_AUTH_PER_MINUTE', 300),

        /*
         * If true, guests will be banned when they exceed the rate limit.
         * Authenticated users will not be auto-banned, but their requests will be throttled.
         */
        'ban_guest_on_exceed' => env('WG_RATE_LIMIT_BAN_GUEST_ON_EXCEED', true),

        /*
         * Duration of the ban in minutes for guests who exceed the rate limit.
         */
        'ban_minutes' => env('WG_RATE_LIMIT_BAN_MINUTE', 5),
    ],


    /*
     * Panic Shield
     * Automatically triggers stricter rate limits and JS challenges during traffic spikes.
     * Google reCAPTCHA v2 is required for the JS challenge to work.
     * You can obtain a public and secret key from Google reCAPTCHA.
     * Make sure to configure the public and secret keys in the 'gcaptcha' section below
     */
    'panic_shield' => [

        'enabled' => env('WG_PANIC_SHIELD', false),
        
        /*
         * Spike detection thresholds.
         * If the current requests per minute (RPM) exceeds either of these thresholds,
         * the panic shield will activate stricter limits and JS challenges.
         */
        'spike_rpm_threshold' => env('WG_PANIC_SHIELD_SPIKE_RPM_THRESHOLD', 1000), // If current RPM exceeds 1000, activate panic shield

        /*
         * Duration of the panic shield in minutes.
         * After this duration, the system will automatically recover to normal limits.
         */
        'duration_minutes' => env('WG_PANIC_SHIELD_DURATION_MINUTES', 30), // Auto-recover after 30 minutes

        /*
         * Stricter limits during panic shield activation.
         * These limits apply to unverified guests during a traffic spike.
         */
        'panic_guest_rpm' => env('WG_PANIC_SHIELD_GUEST_RPM', 20),

        /*
         * Enable a 10-second JavaScript challenge for unverified guests during panic shield activation.
         * This helps to filter out bots and automated traffic.
         */
        'js_challenge' => [

            'enabled' => env('WG_PANIC_SHIELD_JS_CHALLENGE', true),

            /*
             * Database table name for storing JS challenge tokens.
             * This table will store the tokens generated after guests complete the JS challenge.
             * Make sure to run the migration to create the table before using this option.
             * You can also customize the table name here.
             */
            'table_name' => 'ng_webguard_token',

            /*
             * Duration of the JavaScript challenge in seconds.
             * Guests must complete the challenge within this time frame to continue accessing the site.
             * Default 10 seconds for JS challenge
             */
            'duration_seconds' => env('WG_PANIC_SHIELD_JS_CHALLENGE_DURATION_SECONDS', 10),

            /*
             * Token expiration in minutes.
             * The token generated after completing the JS challenge will expire after this duration.
             */
            'token_expiration_minutes' => env('WG_PANIC_SHIELD_JS_CHALLENGE_TOKEN_EXPIRATION_MINUTES', 30), // Token expires after 30 minutes

            /*
             * Google reCAPTCHA v2 configuration.
             * You need to obtain a public and secret key from Google reCAPTCHA.
             */
            'gcaptcha' => [

                'enabled' => env('WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA', false),

                /*
                 * You need to obtain a public and secret key from Google reCAPTCHA.
                 */
                'public_key' => env('WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_PUBLIC_KEY', ''),

                /*
                 * You need to obtain a public and secret key from Google reCAPTCHA.
                 */
                'secret_key' => env('WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_SECRET_KEY', ''),

                /*
                 * Optional: Specify the expected hostname for reCAPTCHA verification.
                 * This adds an extra layer of security by ensuring that the reCAPTCHA response is coming from your domain.
                 * If you leave this empty, the hostname check will be skipped.
                 * example: 'example.com' or 'subdomain.example.com'
                 */
                'hostname' => env('WG_PANIC_SHIELD_JS_CHALLENGE_GCAPTCHA_HOSTNAME', ''),
            ],
        ],
    ],

     /*
     * Cloudflare:
     * 
     * - If enabled, the package will automatically toggle Cloudflare's "Under Attack Mode" when the panic shield is activated.
     * - This provides an additional layer of protection against bots and automated traffic during traffic spikes.
     */
    'cloudflare' => [

        'enabled' => env('WG_CLOUDFLARE', false),

        'zone_id' => env('WG_CLOUDFLARE_ZONE_ID', ''),
        
        'token' => env('WG_CLOUDFLARE_TOKEN', ''),

        'default_security_level' => env('WG_CLOUDFLARE_DEFAULT_SECURITY_LEVEL', 'medium'),

        'timeout' => 10,

        'file_path' => 'webguard/under-attack.json',
    ],


    /*
     * Bot Protection:
     *
     *  - Protects against bots and automated form submissions.
     */
    'bot_protection' => [

        'enabled' => env('WG_BOT_PROTECTION', false),

        /*
         * Block requests with empty User-Agent headers.
         * Many bots and scrapers do not set a User-Agent, so this is a simple way to block them.
         */
        'block_empty_user_agent' => env('WG_BOT_PROTECTION_BLOCK_EMPTY_USER_AGENT', true),

        /*
         * Block requests with empty Accept-Language headers.
         * Many bots and scrapers do not set an Accept-Language, so this is a simple way to block them.
         */
        'accept_language' => env('WG_BOT_PROTECTION_ACCEPT_LANGUAGE', false),

        /*
         * List of known bot user agents to block.
         * This is not exhaustive, but covers common bots and scrapers.
         */
        'blocked_agents' => env('WG_BOT_PROTECTION_BLOCKED_AGENTS', [
            'curl/',
            'python-requests',
            'Go-http-client',
            'libwww-perl',
            'wget',
        ]),
    ],

    /*
     * Honeypot Protection:
     * 
     * - Protects against automated form submissions.
     */
    'honeypot' => [

        'enabled' => env('WG_HONEYPOT', false),

        /*
         * The name of the honeypot field.
         * This field will be hidden from users but visible to bots and scrapers.
         */
        'field' => env('WG_HONEYPOT_FIELD', 'webguard_field'),

        /*
         * Duration to ban IP addresses for honeypot violations.
         * This helps to prevent repeated automated submissions.
         */
        'ban_minutes' => env('WG_HONEYPOT_BAN_MINUTES', 30),
    ],

    /*
     * Input Sanitization:
     * 
     * - Sanitizes user input to prevent XSS and other injection attacks.
     */
    'sanitize' => [

        'enabled' => env('WG_SANITIZE', false),

        /*
         * Trim whitespace from input strings.
         */
        'trim_strings' => env('WG_SANITIZE_TRIM_STRINGS', true),

        /*
         * Strip null bytes from input strings.
         */
        'strip_null_bytes' => env('WG_SANITIZE_STRIP_NULL_BYTES', true),

        /*
         * Strip HTML tags from input strings.
         */
        'strip_tags' => env('WG_SANITIZE_STRIP_TAGS', true),

        /*
         * List of input fields to exclude from sanitization.
         * These fields will not be trimmed, stripped of null bytes, or stripped of HTML tags.
         */
        'except_fields' => env('WG_SANITIZE_EXCEPT_FIELDS', [
            'password',
            'confirm_password',
            'password_confirmation',
            'current_password',
            'html_body',
        ]),
    ],
];