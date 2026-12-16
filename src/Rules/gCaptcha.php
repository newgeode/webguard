<?php

namespace NewGeode\WebGuard\Rules;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Closure;

class gCaptcha implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void {

        $secret = config('webguard.panic_shield.js_challenge.gcaptcha.secret_key');

        if(!is_string($value) || $value === '' || !is_string($secret) || $secret === ''){
            $fail('reCAPTCHA verification is unavailable.');
            return;
        }

        try{
            $response = Http::asForm()
            ->timeout(5)
            ->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => $secret,
                'response' => $value,
                'remoteip' => request()->ip(), // Optional; configure trusted proxies correctly.
            ]);
        }catch(ConnectionException){
            $fail('Unable to verify reCAPTCHA right now.');
            return;
        }

        if(!$response->successful()){
            $fail('Unable to verify reCAPTCHA right now.');
            return;
        }

        $payload = $response->json();

        if(!is_array($payload) || ($payload['success'] ?? false) !== true){
            $fail('The reCAPTCHA verification failed.');
            return;
        }

        $expectedHostname = config('webguard.panic_shield.js_challenge.gcaptcha.hostname');
        if(
            is_string($expectedHostname)
            && $expectedHostname !== ''
            && strcasecmp((string)($payload['hostname'] ?? ''), $expectedHostname) !== 0
        ){
            $fail('The reCAPTCHA verification failed.');
        }
    }
}
