<?php

namespace NewGeode\WebGuard\Console\Commands;

use Illuminate\Console\Command;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;

class UnderAttack extends Command {

    protected $signature = 'webguard:under-attack {state : "on" or "off"} {--duration=30 : Minutes before auto-disable (0 to stay on indefinitely)}';

    protected $description = 'Turn Cloudflare Under Attack Mode on or off';

    public function handle(): int {

        if(config('webguard.enabled') !== true){

            $this->warn('Webguard is not enable.');
            return self::FAILURE;
        }
       
        if(config('webguard.cloudflare.enabled') !== true){

            $this->warn('Cloudflare is not enabled in the webguard configuration.');
            return self::FAILURE;
        }

        $state = strtolower($this->argument('state'));
        if(!in_array($state, ['on', 'off'])){

            $this->warn('Invalid state. Use "on" or "off".');
            return self::INVALID;
        }

        $default_security_level = config('webguard.cloudflare.default_security_level');
        if(!in_array($default_security_level, ['low', 'medium', 'high'])){

            $this->warn('Cloudflare: Invalid security level in the webguard configuration. Use "low", "medium" or  "high".');
            return self::INVALID;
        }

        $zone_id = trim((string) config('webguard.cloudflare.zone_id'));
        if(empty($zone_id)){

            $this->warn('Cloudflare: zone_id is not set in the webguard configuration.');
            return self::INVALID;
        }

        $token = trim((string) config('webguard.cloudflare.token'));
        if(empty($token)){

            $this->warn('Cloudflare: token is not set in the webguard configuration.');
            return self::INVALID;
        }

        try{

            $response = Http::withToken($token)
            ->timeout((int) config('webguard.cloudflare.timeout', 10))
            ->patch("https://api.cloudflare.com/client/v4/zones/{$zone_id}/settings/security_level", [
                'value' => $state === 'on' ? 'under_attack' : $default_security_level,
            ]);

        }catch(\Illuminate\Http\Client\ConnectionException $e){

            $this->error('Cloudflare Connection Error: '.$e->getMessage());
            return self::FAILURE;
        }

        if($response->failed() || $response->json('success') !== true){

            $this->error('Cloudflare API Error: ' . json_encode($response->json('errors') ?? $response->body()));
            return self::FAILURE;
        }

        $disk = Storage::disk('local');
        $path = (string) config('webguard.cloudflare.file_path', 'webguard/under-attack.json');
        $existing = $disk->exists($path) ? (json_decode($disk->get($path), true) ?? []) : [];
        
        $minutes = (int) $this->option('duration');

        $expires_at = $minutes > 0 ? now()->addMinutes($minutes)->toDateTimeString() : null;

        $data['under_attack'] = false;
        $data['expires_at']   = null;
        $data['disabled_at']  = now()->toDateTimeString();
        $data['api_response'] = $response->json();

        $msg = 'Cloudflare Live: Under Attack Mode DISABLED ('.$default_security_level.').';

        if($state === 'on'){

            $data['under_attack'] = true;
            $data['enabled_at']   = now()->toDateTimeString();
            $data['expires_at']   = $expires_at;
            $data['disabled_at']  = null;

            $msg = 'Cloudflare Live: Under Attack Mode ENABLED' . ($minutes > 0 ? " (expires at {$expires_at})." : '.');
        }

        $disk->put($path, json_encode(array_merge($existing, $data), JSON_PRETTY_PRINT));

        $this->info($msg);
        return self::SUCCESS;
    }
}