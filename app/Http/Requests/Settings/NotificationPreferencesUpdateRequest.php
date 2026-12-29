<?php

namespace App\Http\Requests\Settings;

use App\Support\NotificationCatalog;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class NotificationPreferencesUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $allowed = array_keys(NotificationCatalog::availableFor($this->user()));

        return [
            'preferences' => [
                'required',
                'array',
                function (string $attribute, mixed $value, Closure $fail) use ($allowed): void {
                    if (! is_array($value)) {
                        return;
                    }

                    foreach (array_keys($value) as $type) {
                        if (! in_array($type, $allowed, true)) {
                            $fail('Choose a notification type that is available for your current role.');
                        }
                    }
                },
            ],
            'preferences.*' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'preferences.required' => 'Choose which notifications you want to receive.',
            'preferences.array' => 'Choose which notifications you want to receive.',
            'preferences.*.boolean' => 'Each notification choice must be on or off.',
        ];
    }
}
