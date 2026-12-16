<?php

namespace NewGeode\WebGuard\Http\Middleware;


use Illuminate\Http\Request;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;

use Illuminate\Console\Command;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\IpUtils;

use Throwable;
use Exception;
use Closure;

use NewGeode\WebGuard\Support\NGStore;
use NewGeode\WebGuard\Models\WebGuardToken;
use NewGeode\WebGuard\Models\WebGuardLogs as WGLogs;

class WebGuard
{

    /**
     * Constructor for the WebGuard middleware.
     *
     * @param NGStore $store The NGStore instance for caching and rate limiting.
     */
    public function __construct(protected NGStore $store){ }


    /**
     * Handle an incoming request and apply WebGuard security checks.
     *
     * @param Request $request The incoming HTTP request.
     * @param Closure $next The next middleware in the chain.
     * @return Response The rendered response.
     */
    public function handle(Request $request, Closure $next): Response
    {

        // 1. Check if WebGuard is enabled
        if(config('webguard.enabled') == false){ return $next($request); }

        // 2. Apply Trusted Proxies Configuration
        $this->applyTrustedProxies($request);

        // 3. Enforce HTTPS if configured
        if(config('webguard.force_https') == true){
            if(!$request->secure() && !app()->environment('local')){
                return redirect()->secure($request->getRequestUri(), 301);
            }
        }

        // 4. Check for excluded routes
        if($this->isExcludedRoute($request)){
            return $next($request);
        }

        $ip = $request->ip();

        // 5. IP Restriction Check
        if(config('webguard.ip_restriction.enabled') == true){

            // Check blocklist first
            $blocklist = config('webguard.ip_restriction.ip_blocklist', []);
            $bl_array = is_string($blocklist) ? array_map('trim', explode(',', $blocklist)) : $blocklist;
            if($this->ipMatchList($ip, $bl_array)){
                return $this->renderPages('user-banned', 403, ['status' => 403]);
            }

            // Check allowlist if configured
            $allowlist = config('webguard.ip_restriction.ip_allowlist', []);
            $al_array = is_string($allowlist) ? array_map('trim', explode(',', $allowlist)) : $allowlist;
            if(count($al_array) > 0 && !$this->ipMatchList($ip, $al_array)){
                return $this->renderPages('user-banned', 403, ['status' => 403]);
            }
        }

        // 6. Check for trap routes and ban if accessed
        if($this->hitsTrapRoute($request)){
            return $this->renderPages('access-denied', 403, ['status' => 403]);
        }

        // 7. Basic bot detection: Check for suspicious traffic patterns
        if(config('webguard.bot_protection.enabled') == true){
            if(!$this->looksLikeRealBrowser($request)){
                return $this->renderPages('suspicious-traffic', 403, ['status' => 403]);
            }
        }

        // 8. Track global traffic and detect spikes for Panic Shield
        $this->trackGlobalTrafficAndDetectSpike($request);

        $user = $request->user();

        // 9. Panic Shield Mode: If active, apply additional checks for unauthenticated users
        if(config('webguard.panic_shield.enabled', false) === true){
            if($this->store->isPanicActive() && !$user && !$this->hasValidToken($request)){
                if(config('webguard.panic_shield.js_challenge.enabled')){
                    return $this->serveJsChallenge($request);
                }
            }
        }

        // 10. SaaS-Aware Rate Limiting (Keyed by User ID for logged-in users, IP for guests)
        if(config('webguard.rate_limit.enabled', true)){
            if($this->enforceRateLimit($request, $user, $ip)){
                return $this->renderPages('too-many-requests', 429, ['status' => 429]);
            }
        }

        // 11. Detect honeypot traps
        if(!$user && $request->isMethod('POST')){
            if($this->detectHoneypot($request, $ip) == true){
                return $this->renderPages('spam-detected', 403, ['status' => 403]);
            }
        }

        // 12. Check if the IP is banned
        if($this->store->isBanned($ip)){
            return $this->renderPages('user-banned', 403, ['status' => 403]);
        }

        // 13. Check if Under Attack Mode should be auto-disabled
        $this->checkAutoDisableUnderAttack($request);

        // 14. Sanitize request input and continue processing
        return $this->sanitizeAndContinue($request, $next);
    }


    /**
     * Apply trusted proxies configuration based on the package settings.
     *
     * @param Request $request The incoming HTTP request.
     * @return void
     */
    protected function applyTrustedProxies(Request $request): void {

        if(!config('webguard.trusted_proxies.enabled', false)){ return; }

        $proxies = config('webguard.trusted_proxies.proxies', []);

        if($proxies === '*'){
            $proxies = [
                '0.0.0.0/0',
                '::/0',
            ];
        }elseif(is_string($proxies)){
            $proxies = array_filter(array_map('trim', explode(',', $proxies)));
        }else{ $proxies = (array) $proxies; }

        if($proxies === []){ return; }

        Request::setTrustedProxies(
            $proxies,
            Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
        );
    }

    /**
     * Check if the request matches any excluded route patterns.
     *
     * @param Request $request The incoming HTTP request.
     * @return bool True if the request is excluded, false otherwise.
     */
    protected function isExcludedRoute(Request $request): bool {

        $config = config('webguard.except', []);
        
        $except = is_string($config) ? array_map('trim', explode(',', $config)) : $config;
        if(is_array($except)){
            $prefix = config('webguard.package.route_prefix', 'newgeode-webguard');
            array_push($except, $prefix.'/*');
        }
       
        foreach($except as $pattern){
            if($request->is($pattern)){
                return true;
            }
        }

        return false;
    }

    /**
     * Check if an IP address matches any pattern in a given list (allowlist or blocklist).
     *
     * @param string $ip The IP address to check.
     * @param array $list The list of patterns to match against.
     * @return bool True if the IP matches any pattern, false otherwise.
     */
    protected function ipMatchList(string $ip, array $list): bool {
        
        return ! empty($list) && IpUtils::checkIp($ip, $list);
    }

    /**
     * Check if the request hits a configured trap route.
     *
     * @param Request $request The incoming HTTP request.
     * @return bool True if the request hits a trap route, false otherwise.
     */
    protected function hitsTrapRoute(Request $request): bool {

        if(!config('webguard.trap_routes.enabled', true)){
            return false;
        }

        $path = ltrim($request->path(), '/');

        $config = config('webguard.trap_routes.paths', []);
        $trap_routes = is_string($config) ? array_map('trim', explode(',', $config)) : $config;

        foreach($trap_routes as $pattern){
            if(Str::is($pattern, $path)){
                $banMinutes = config('webguard.trap_routes.ban_minutes', 1440);
                
                $this->store->banIp($request->ip(), $banMinutes);

                $this->logEvent($request, 'trap_route_hit', "Auto-banned for {$banMinutes}m", 403);

                return true;
            }
        }

        return false;
    }

    /**
     * Track global requests-per-minute and activate Panic Shield if a spike is detected.
     *
     * @return void
     */
    protected function trackGlobalTrafficAndDetectSpike(Request $request): void {

        if(!config('webguard.panic_shield.enabled', false)){ return; }

        $now = now();
        $currentRpm = $this->store->incrementRpm('webguard:rpm:' . $now->format('YmdHi'));
        $threshold = (int) config('webguard.panic_shield.spike_rpm_threshold', 1000);
        
        if($currentRpm >= $threshold && !$this->store->isPanicActive()){

            $minutes = (int) config('webguard.panic_shield.duration_minutes', 30);

            $this->store->activatePanic($minutes);

            $this->logEvent($request, 'panic_shield_activated', "Global RPM reached {$currentRpm}.", 200);

            if(config('webguard.cloudflare.enabled') === true){
                
                $exit_code = Artisan::call('webguard:under-attack', [
                    'state' => 'on',
                    '--duration' => $minutes,
                ]);

                $output = Artisan::output();

                $status = match ($exit_code){
                    Command::SUCCESS => 200, // 0 -> Success
                    Command::INVALID => 422, // 2 -> Unprocessable Entity (bad input/options)
                    Command::FAILURE => 503, // 1 -> Service Unavailable (command failed)
                    default          => 500, // 1 -> Internal Server Error (unexpected exit code)
                };

                $this->logEvent($request, 'under_attack_mode_auto_activated', $output, $status);
            }
        }
    }

    /**
     * Check if the request has a valid trust cookie set by the JS challenge.
     *
     * @param Request $request The incoming HTTP request.
     * @return bool True if the request has a valid token, false otherwise.
     */
    protected function hasValidToken(Request $request): bool {

        $expected = hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), config('app.key'));

        $token = WebGuardToken::getToken($expected);
        if(isset($token)){

            if(now()->timestamp > strtotime($token->expires_at)){
                return false;
            }

            return is_string($token->token) && hash_equals($expected, $token->token);
        }

        return false;
    }

    /**
     * Basic heuristic to determine if the request looks like it comes from a real browser.
     *
     * @param Request $request The incoming HTTP request.
     * @return bool True if the request looks like it comes from a real browser, false otherwise.
     */
    protected function looksLikeRealBrowser(Request $request): bool {

        $ua = trim((string) $request->userAgent());
        if($ua === '' && config('webguard.bot_protection.block_empty_user_agent', true)){
            return false;
        }

        $config = config('webguard.bot_protection.blocked_agents', []);
        $blockedAgents = is_string($config) ? array_map('trim', explode(',', $config)) : $config;

        $normalizedUa = strtolower($ua);

        foreach($blockedAgents as $blockedAgent){
            if($blockedAgent !== '' && str_contains($normalizedUa, strtolower((string)$blockedAgent))){
                return false;
            }
        }

        if(config('webguard.bot_protection.accept_language', false) == true){
            return $request->hasHeader('Accept') && $request->hasHeader('Accept-Language');
        }
        
        return $request->hasHeader('Accept');
    }

    /**
     * Serve a simple JavaScript challenge page to verify the client is a real browser.
     *
     * @param Request $request The incoming HTTP request.
     * @return Response The rendered response.
     */
    protected function serveJsChallenge(Request $request){

        $challenge_id = Str::random(64);

        $duration = (int)config('webguard.panic_shield.js_challenge.duration_seconds', 30);

        $this->store->store()->put(
            'webguard:challenge:' . hash('sha256', $challenge_id),
            [
                'started_at' => now()->timestamp,
                'ip' => $request->ip(),
                'user_agent' => hash('sha256', (string) $request->userAgent()),
            ],
            now()->addMinutes(10)
        );

        return $this->renderPages(
            'verify-connection',
            202,
            [
                'status' => 202,
                'challenge_id' => $challenge_id,
                'duration' => $duration,
            ]
        );
    }

    /**
     * Enforce rate limiting based on user ID for authenticated users or IP for guests.
     *
     * @param Request $request The incoming HTTP request.
     * @param mixed $user The authenticated user or null.
     * @param string $ip The client's IP address.
     * @return bool True if the rate limit is exceeded, false otherwise.
     */
    protected function enforceRateLimit(Request $request, mixed $user, string $ip) : bool {

        $isPanic = $this->store->isPanicActive();

        if($user){
            $key = 'webguard:rl:user:'.$user->getAuthIdentifier();
            $limit = config('webguard.rate_limit.auth_per_minute', 300);
        }else{
            $key = 'webguard:rl:ip:'.$ip;
            $limit = $isPanic
                ? config('webguard.panic_shield.panic_guest_rpm', 20)
                : config('webguard.rate_limit.guest_per_minute', 60);
        }

        $hits = $this->store->hitRateLimit($key, 60);

        if($hits > $limit){
            // Only auto-ban anonymous guests, never authenticated SaaS customers
            if(!$user && config('webguard.rate_limit.ban_guest_on_exceed', true)){
                $this->store->banIp($ip, config('webguard.rate_limit.ban_minutes', 30));
                $this->logEvent($request, 'rate_limit_ban', "Exceeded {$limit} RPM", 429);
            }
            
            return true;

        }

        return false;
    }

    /**
     * Detect if the request is a honeypot trap.
     *
     * @param Request $request The incoming HTTP request.
     * @param string $ip The client's IP address.
     * @return bool True if the request is a honeypot trap, false otherwise.
     */
    protected function detectHoneypot(Request $request, string $ip): bool {
        
        if(config('webguard.honeypot.enabled', false) == true){

            $honeypot = config('webguard.honeypot.field', 'webguard_field');

            if($honeypot && $request->filled($honeypot)){
                $this->store->banIp($ip, config('webguard.honeypot.ban_minutes', 10));
                $this->logEvent($request, 'honeypot_triggered', 'Bot filled hidden field', 403);
                return true;
            }
        }

        return false;
    }

    /**
     * Sanitize request input and continue processing.
     *
     * @param Request $request The incoming HTTP request.
     * @param Closure $next The next middleware in the chain.
     * @return Response The rendered response.
     */
    protected function sanitizeAndContinue(Request $request, Closure $next): Response {

        if(config('webguard.sanitize.enabled') == true){

            $config = config('webguard.sanitize.except_fields', []);
            $except = is_string($config) ? array_map('trim', explode(',', $config)) : $config;

            $input = $request->all();

            array_walk_recursive($input, function (&$value, $key) use ($except){
                if(!is_string($value) || in_array($key, $except, true)){ return; }
                if(config('webguard.sanitize.strip_null_bytes', true)){ $value = str_replace("\0", '', $value); }
                if(config('webguard.sanitize.trim_strings', true)){ $value = trim($value); }
                if(config('webguard.sanitize.strip_tags', false)){ $value = strip_tags($value); }
            });

            $request->merge($input);
        }

        return $next($request);
    }

    /**
     * Check if Under Attack Mode should be automatically disabled based on expiration.
     *
     * @param Request $request The incoming HTTP request.
     * @return void
     */
    protected function checkAutoDisableUnderAttack(Request $request): void {

        try{

            if($this->store->isPanicActive()){
                return;
            }

            if(config('webguard.enabled') !== true || config('webguard.cloudflare.enabled') !== true){
                return;
            }

            $disk = Storage::disk('local');
            $path = (string) config('webguard.cloudflare.file_path', 'webguard/under-attack.json');

            if(!$disk->exists($path)){
                return;
            }

            $state = json_decode($disk->get($path), true) ?? [];

            if(empty($state['under_attack'])){
                return;
            }

            $rawExpires = $state['expires_at'] ?? 0;
            $expiresAt  = is_numeric($rawExpires)
                ? (int) $rawExpires
                : (int) strtotime((string) $rawExpires);

            if(empty($state['expires_at'])){
                return;
            }

            if(now()->timestamp < $expiresAt){
                return;
            }

            $lock = Cache::lock('webguard:auto-disable-uam', 30);
            if($lock->get()){
                try{
                    $exit_code = Artisan::call('webguard:auto-disable-under-attack');

                    $output = Artisan::output();

                    $status = match ($exit_code){
                        Command::SUCCESS => 200, // 0 -> Success
                        Command::INVALID => 422, // 2 -> Unprocessable Entity (bad input/options)
                        Command::FAILURE => 503, // 1 -> Service Unavailable (command failed)
                        default          => 500, // 1 -> Internal Server Error (unexpected exit code)
                    };

                    $this->logEvent($request, 'under_attack_mode_auto_deactivated', $output, $status);
                }finally{
                    $lock->release();
                }
            }
        }catch(Throwable $e){

            $this->logEvent($request, 'under_attack_mode_auto_deactivation_failed', $e->getMessage(), 500);
        }
        
    }

    /**
     * Render security pages for error handling.
     *
     * @param string $page The name of the page to render.
     * @param int $status The HTTP status code.
     * @param array $data The data to pass to the view.
     * @return Response The rendered response.
     */
    protected function renderPages(string $page, int $status, array $data = []): Response {
        
        try{
            $html = view('WGResourcesViews::'.$page, $data)->render();
        }catch(Exception $e){ $html = ''; }
        
        return response($html, $status)->header('Content-Type', 'text/html');
    }

    /**
     * Log security events for monitoring and auditing.
     *
     * @param Request $request The incoming HTTP request.
     * @param string $reason The reason for the event.
     * @param string $message The event message.
     * @param int $status The HTTP status.
     * @return void
     */
    protected function logEvent(Request $request, string $reason, string $message, int $status): void {

        WGLogs::logEvent($request, $reason, $message, $status);
    }
    
}