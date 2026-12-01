<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use NewGeode\WebGuard\Rules\gCaptcha;
use NewGeode\WebGuard\Models\WebGuardToken;

Route::post('/ng-webguard-verify-site-connection', function(Request $request){
    $request->validate([
        'g-recaptcha-response' => [
            'required',
            new gCaptcha(),
        ],
    ], [
        'g-recaptcha-response.required' =>
            'Please complete the reCAPTCHA verification.',
    ]);

    try{
        $token = hash_hmac(
            'sha256',
            $request->ip().'|'.$request->userAgent(),
            config('app.key')
        );

        $minutes = (int) config('webguard.panic_shield.js_challenge.token_expiration_minutes', 30);

        $created = WebGuardToken::createToken(
            $token,
            now()->addMinutes($minutes)
        );

        if(!$created){
            throw new RuntimeException('Verification token could not be created.');
        }

        return response()->json([
            'status' => true,
            'duration' => (int) config('webguard.panic_shield.js_challenge.duration_seconds', 30),
        ]);

    }catch(Throwable $exception){
        Log::channel(config('webguard.log_config.channel', 'webguard'))
        ->error('WebGuard verification failed', [
            'exception' => $exception,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'status' => false,
            'message' => 'Unable to complete verification.',
        ], 500);
    }
    
})->name('ng-webguard-vsc');