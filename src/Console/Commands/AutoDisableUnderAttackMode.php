<?php

namespace NewGeode\WebGuard\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class AutoDisableUnderAttackMode extends Command
{
    protected $signature = 'webguard:auto-disable-under-attack';

    protected $description = 'Automatically disable Cloudflare Under Attack Mode if the duration has expired.';

    public function handle(): int {

        if(config('webguard.enabled') !== true){

            $this->warn('Webguard is not enabled.');
            return self::SUCCESS;
        }

        if(config('webguard.cloudflare.enabled') !== true){

            $this->warn('Cloudflare is not enabled in the webguard configuration.');
            return self::SUCCESS;
        }

        $disk = Storage::disk('local');
        $path = (string) config('webguard.cloudflare.file_path', 'webguard/under-attack.json');

        if(!$disk->exists($path)){

            $this->info('No Under Attack Mode state file found. Assuming Under Attack Mode is not active.');
            return self::SUCCESS;
        }

        $state = json_decode($disk->get($path), true) ?? [];

        if(empty($state['under_attack'])){

            $this->info('Under Attack Mode is not active. No action needed.');
            return self::SUCCESS;
        }

        $rawExpires = $state['expires_at'] ?? 0;
        $expiresAt  = is_numeric($rawExpires)
            ? (int) $rawExpires
            : (int) strtotime((string) $rawExpires);

        if(empty($state['expires_at'])){

            $this->info('Under Attack Mode has no expiration (indefinite). No action needed.');
            return self::SUCCESS;
        }

        if(now()->timestamp < $expiresAt){

            $this->info('Under Attack Mode is still active. No action needed.');
            return self::SUCCESS;
        }

        return $this->call('webguard:under-attack', [
            'state' => 'off',
        ]);
    }
}
