<?php

namespace NewGeode\WebGuard\Models;


use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

use Throwable;

class WebGuardToken extends Model {

    protected $table = 'ng_webguard_token';

    protected $fillable = [
        'token',
        'expires_at',
        'metadata',
    ];

    /**
     * Create a new token in the database.
     *
     * @param string $token The token string to store.
     * @param string $expires_at The expiration datetime for the token.
     * @return bool True if the token was created successfully, false otherwise.
     * @throws Throwable If there is an error during token creation.
     */
    public static function createToken(string $token, string $expires_at): bool {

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

    /**
     * Retrieve a valid token from the database.
     *
     * @param string $token The token string to look up.
     * @return WebGuardToken|null The token model if found and valid, otherwise null.
     */
    public static function getToken(string $token){

        return static::where('token', $token)
        ->where('expires_at', '>', now())
        ->latest()
        ->first();
    }

    /**
     * Delete expired tokens from the database.
     *
     * @return int The number of deleted tokens.
     */
    public static function deleteExpired(): int {

        return static::where('expires_at', '<=', now())->delete();
    }
    
}