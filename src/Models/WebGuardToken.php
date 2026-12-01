<?php

namespace NewGeode\WebGuard\Models;


use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

use Exception;
use Throwable;

class WebGuardToken extends Model {

    protected $table = 'ng_webguard_token';

    protected $fillable = [
        'token',
        'expires_at',
        'metadata',
    ];

    static function createToken(string $token, string $expires_at): bool {
        try{
            self::create([
                'token' => $token,
                'expires_at' => $expires_at,
                'metadata' => json_encode([
                    'ip' => request()->ip(),
                    'method' => request()->method(),
                    'path' => request()->path(),
                    'ua' => request()->userAgent(),
                ], JSON_UNESCAPED_SLASHES),
            ]);

            return true;
        } catch (Throwable $exception) {
            Log::channel(config('webguard.log_config.channel', 'webguard'))
                ->error('Unable to create WebGuard verification token', [
                    'exception' => $exception,
                    'ip' => request()->ip(),
                ]);

            throw $exception;
        }
    }

    static function getToken(string $token){
        return static::where('token', $token)
        ->where('expires_at', '>', now())
        ->latest()
        ->first();
    }
    
}