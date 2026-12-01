<?php

return [

    'enabled' => env('WG_ENABLED', true),

    /*
     * Use 'redis' or 'memcached' for multi-server/high-traffic setups.
     * Defaults to 'file' so it works out-of-the-box on without DB load.
     * Other options: 'file', 'database', 'redis', 'memcached'
     */
    'cache_store' => env('WG_CACHE_STORE', 'file'),


    /*
     * Log Configuration
     * Define the log channel configuration for WebGuard.
     */
    'log_config' => [

        /*
         * Log channel name.
         * This is the name of the log channel that will be used for WebGuard logs.
         */
        'channel' => env('WG_LOG_CHANNEL', 'webguard'),

        /*
         * Log channel driver.
         * Options: 'single', 'daily', 'slack', 'syslog', 'errorlog', etc.
         */
        'driver' => 'daily',

        /*
         * Log file path.
         * This is where the WebGuard log file will be stored.
         */
        'path' => storage_path('logs/webguard.log'),

        /*
         * Log level.
         * Options: 'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'
         */
        'level' => 'debug',

        /*
         * Number of days to retain log files.
         * Older log files will be automatically deleted after this period.
         */
        'retention_days' => 30,
    ],


    /*
     * Route Exclusions
     * Routes that match these patterns will be excluded from WebGuard checks.
     */
    'except' => [
        'up',
        'api/*',
        'webhooks/*',
        'livewire/*',
        'ng-webguard-verify-site-connection',
    ],

    /*
     * Trusted Proxies
     */
    'trusted_proxies' => [

        'enabled' => false,

        /*
         * List of trusted proxy IP addresses or CIDR ranges.
         * Example: ['192.168.1.1', '10.0.0.0/8']
         */
        'proxies' => '*',
    ],

    
    /*
     * HTTPS Enforcement
     * Make sure to configure your web server and SSL certificates properly before enabling this option.
     * Not working on localhost without proper SSL setup, so use with caution in development environments.
     */
    'force_https' => env('WG_FORCE_HTTPS', false),


    /*
     * IP Restriction
     * Allowlist and blocklist for IP addresses.
     */
    'ip_restriction' => [

        'enabled' => false,

        /*
         * List of IP addresses or CIDR ranges that are allowed to access the application.
         * If this list is not empty, only these IPs will be allowed.
         */
        'ip_allowlist' => [
            // '127.0.0.1',
        ],

        /*
         * List of IP addresses or CIDR ranges that are blocked from accessing the application.
         * If an IP is in this list, it will be denied access regardless of the allowlist.
         */
        'ip_blocklist' => [
            // Static permanently blocked IPs or CIDRs
        ],
    ],

    
    /*
     * Trap Routes
     * Routes that match these patterns will be treated as honeypots and trigger a ban if accessed.
     */
    'trap_routes' => [

        'enabled' => true,

        /*
         * Duration of the ban in minutes for routes that match the trap patterns.
         */
        'ban_minutes' => 1440, // 24 hours

        /*
         * List of route patterns to treat as traps.
         * Use wildcards (*) to match multiple routes.
         */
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


    /*
     * Rate Limiting
     * Configure rate limits for guests and authenticated users.
     */
    'rate_limit' => [

        'enabled' => false,

        /*
         * Guests typically have lower limits to prevent abuse.
         */
        'guest_per_minute' => 60,

        /*
         * Authenticated users typically have higher limits,
         * especially for SaaS applications where users may be auto-saving or editing content frequently.
         */
        'auth_per_minute' => 300,

        /*
         * If true, guests will be banned when they exceed the rate limit.
         * Authenticated users will not be auto-banned, but their requests will be throttled.
         */
        'ban_guest_on_exceed' => true,

        /*
         * Duration of the ban in minutes for guests who exceed the rate limit.
         */
        'ban_minutes' => 5,
    ],


    /*
     * Panic Shield
     * Automatically triggers stricter rate limits and JS challenges during traffic spikes.
     * Google reCAPTCHA v2 is required for the JS challenge to work.
     * You can obtain a public and secret key from Google reCAPTCHA.
     * Make sure to configure the public and secret keys in the 'gcaptcha' section below
     */
    'panic_shield' => [

        'enabled' => false,
        
        /*
         * Spike detection thresholds.
         * If the current requests per minute (RPM) exceeds either of these thresholds,
         * the panic shield will activate stricter limits and JS challenges.
         */
        'spike_rpm_threshold' => 2000, // If current RPM exceeds 2000, activate panic shield

        /*
         * Duration of the panic shield in minutes.
         * After this duration, the system will automatically recover to normal limits.
         */
        'duration_minutes' => 10, // Auto-recover after 10 minutes

        /*
         * Stricter limits during panic shield activation.
         * These limits apply to unverified guests during a traffic spike.
         */
        'panic_guest_rpm' => 20, // Strict limit for unverified guests during spike


        /*
         * Enable a 10-second JavaScript challenge for unverified guests during panic shield activation.
         * This helps to filter out bots and automated traffic.
         */
        'js_challenge' => [

            'enabled' => true,

            /*
             * Google reCAPTCHA v2 configuration.
             * You need to obtain a public and secret key from Google reCAPTCHA.
             */
            'gcaptcha' => [

                /*
                 * You need to obtain a public and secret key from Google reCAPTCHA.
                 */
                'public_key' => '',

                /*
                 * You need to obtain a public and secret key from Google reCAPTCHA.
                 */
                'secret_key' => '',

                /*
                 * Optional: Specify the expected hostname for reCAPTCHA verification.
                 * This adds an extra layer of security by ensuring that the reCAPTCHA response is coming from your domain.
                 * If you leave this empty, the hostname check will be skipped.
                 * example: 'example.com' or 'subdomain.example.com'
                 */
                'hostname' => '',
            ],

            /*
             * Duration of the JavaScript challenge in seconds.
             * Guests must complete the challenge within this time frame to continue accessing the site.
             * Default 10 seconds for JS challenge
             */
            'duration_seconds' => 10,

            /*
             * Token expiration in minutes.
             * The token generated after completing the JS challenge will expire after this duration.
             */
            'token_expiration_minutes' => 30, // Token expires after 30 minutes
        ],
    ],


    /*
     * Bot & Form Protection
     * Protects against bots and automated form submissions.
     */
    'bot_protection' => [

        'enabled' => true,

        /*
         * Block requests with empty User-Agent headers.
         * Many bots and scrapers do not set a User-Agent, so this is a simple way to block them.
         */
        'block_empty_user_agent' => true,

        /*
         * List of known bot user agents to block.
         * This is not exhaustive, but covers common bots and scrapers.
         */
        'blocked_agents' => [
            'curl/',
            'python-requests',
            'Go-http-client',
            'libwww-perl',
            'wget',
        ],
    ],

    /*
     * Honeypot Protection
     * Protects against automated form submissions.
     */
    'honeypot' => [

        'enabled' => false,

        /*
         * The name of the honeypot field.
         * This field will be hidden from users but visible to bots and scrapers.
         */
        'field' => 'webguard_field',

        /*
         * Duration to ban IP addresses for honeypot violations.
         * This helps to prevent repeated automated submissions.
         */
        'ban_minutes' => 30,
    ],

    /*
     * Input Sanitization
     * Sanitizes user input to prevent XSS and other injection attacks.
     */
    'sanitize' => [

        'enabled' => false,

        /*
         * Trim whitespace from input strings.
         */
        'trim_strings' => true,

        /*
         * Strip null bytes from input strings.
         */
        'strip_null_bytes' => true,

        /*
         * Strip HTML tags from input strings.
         */
        'strip_tags' => true,

        /*
         * List of input fields to exclude from sanitization.
         * These fields will not be trimmed, stripped of null bytes, or stripped of HTML tags.
         */
        'except_fields' => [
            'password',
            'confirm_password',
            'password_confirmation',
            'current_password',
            'html_body',
        ],
    ],
];