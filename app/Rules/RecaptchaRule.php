<?php

namespace App\Rules;

use Closure;
use GuzzleHttp\Client;
use Illuminate\Contracts\Validation\ValidationRule;

class RecaptchaRule implements ValidationRule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    const CLIENT_API = 'https://www.google.com/recaptcha/api.js';

    const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->passes($attribute, $value)) {
            $fail($this->message());
        }
    }

    public function __construct()
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        return $this->verifyResponse($value);
    }

    public function verifyResponse($response, $clientIp = null)
    {
        if (empty($response)) {
            return false;
        }

        $verifyResponse = $this->sendRequestVerify([
            'secret' => config('services.google.recaptcha_secretkey'),
            'response' => $response,
            'remoteip' => $clientIp,
        ]);

        if (isset($verifyResponse['success']) && ($verifyResponse['success'] === true) && isset($verifyResponse['score'])) {
            return floatval($verifyResponse['score']) > 0.7;
        } else {
            return false;
        }
    }

    protected function sendRequestVerify(array $query = [])
    {
        $options = [];
        $http = new Client($options);

        $response = $http->request('POST', static::VERIFY_URL, [
            'form_params' => $query,
        ]);

        return json_decode($response->getBody(), true);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'Google reCAPTCHA check Failed.';
    }
}
