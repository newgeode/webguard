<?php

namespace NewGeode\WebGuard\Models;


use Illuminate\Database\Eloquent\Model;

use Throwable;

class WebGuardToken extends Model {

    protected $table = 'ng_webguard_token';

    protected $fillable = [
        'token',
        'expires_at',
        'metadata',
    ];

    public function __construct(array $attributes = []){
        parent::__construct($attributes);
        $this->table = config('webguard.panic_shield.js_challenge.table_name', 'ng_webguard_token');
    }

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
        }catch(Throwable $exception){

            WebGuardLogs::logEvent(request(), 'token_creation_failed', 'Failed to create WebGuard token.', 500);
            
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