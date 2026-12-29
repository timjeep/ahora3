<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;

class RecaptchaRule implements ValidationRule
{
    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '' || ! $this->passes($value)) {
            $fail(__('contact.recaptcha_failed'));
        }
    }

    private function passes(string $value): bool
    {
        $response = Http::asForm()->post(self::VERIFY_URL, [
            'secret' => config('services.google.recaptcha_secretkey'),
            'response' => $value,
            'remoteip' => request()->ip(),
        ]);

        $body = $response->json();

        if (! is_array($body) || ($body['success'] ?? false) !== true || ! isset($body['score'])) {
            return false;
        }

        return (float) $body['score'] > 0.7;
    }
}
