<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use NewGeode\WebGuard\Support\NGStore;
use NewGeode\WebGuard\Rules\gCaptcha;

use NewGeode\WebGuard\Models\WebGuardToken;

Route::group([
    'prefix' => config('webguard.package.route_prefix', 'newgeode-webguard'),
], function(){
    
    Route::post('verify-site-connection', function(Request $request){

        $request->validate([
            'challenge_id' => ['required', 'string', 'size:64'],
        ]);

        $key = 'webguard:challenge:'.hash('sha256', $request->input('challenge_id'));

        $challenge = app(NGStore::class)->store()->get($key);

        if(!$challenge){
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired challenge.',
            ], 403);
        }

        // Validate visitor identity
        if($challenge['ip'] !== $request->ip() || $challenge['user_agent'] !== hash('sha256', (string)$request->userAgent())){
            return response()->json([
                'status' => false,
                'message' => 'Challenge verification failed.',
            ], 403);
        }

        // Validate server-side countdown
        $duration = (int)config('webguard.panic_shield.js_challenge.duration_seconds', 30);
        $elapsed = now()->timestamp - $challenge['started_at'];

        if($elapsed < $duration){
            return response()->json([
                'status' => false,
                'message' => 'Please wait until the countdown finishes.',
                'remaining' => $duration - $elapsed,
            ], 429);
        }

        // Validate Google reCAPTCHA.
        if(config('webguard.panic_shield.js_challenge.gcaptcha.enabled')){
            $request->validate([
                'g-recaptcha-response' => [
                    'required',
                    new gCaptcha(),
                ],
            ]);
        }

        // Consume challenge to prevent reuse.
        app(NGStore::class)->store()->forget($key);

        $token = hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), config('app.key'));

        $minutes = (int)config( 'webguard.panic_shield.js_challenge.token_expiration_minutes', 30);

        $created = WebGuardToken::createToken($token, now()->addMinutes($minutes));

        if(!$created){
            return response()->json([
                'status' => false,
                'message' => 'Unable to create verification token.',
            ], 500);
        }

        return response()->json([
            'status' => true,
            'message' => 'Verified successfully.',
        ]);

    })->name('newgeode.webguard.vsc');

});