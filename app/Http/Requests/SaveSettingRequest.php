<?php

namespace App\Http\Requests;

use App\Models\Setting;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $setting = $this->route('setting');
        $uniqueKey = Rule::unique('settings', 'key');
        if ($setting) {
            $uniqueKey->ignore($setting);
        }

        $type = $this->input('type');

        return [
            'key' => ['required', 'string', 'max:255', $uniqueKey],
            'type' => ['required', 'string', Rule::in(Setting::types())],
            'value' => [
                Rule::excludeIf($type === Setting::TYPE_MODEL),
                Rule::requiredIf(in_array($type, [Setting::TYPE_INTEGER, Setting::TYPE_DECIMAL], true)),
                Rule::when($type === Setting::TYPE_INTEGER, ['integer']),
                Rule::when($type === Setting::TYPE_DECIMAL, ['numeric']),
                Rule::when($type === Setting::TYPE_TEXT, ['nullable', 'string', 'max:5000']),
                Rule::when($type === Setting::TYPE_BOOLEAN, ['nullable', 'boolean']),
            ],
            'model' => [
                Rule::excludeIf($type !== Setting::TYPE_MODEL),
                Rule::requiredIf($type === Setting::TYPE_MODEL),
                'string',
                Rule::in(array_keys(Setting::MODELS)),
            ],
            'model_id' => [
                Rule::excludeIf($type !== Setting::TYPE_MODEL),
                Rule::requiredIf($type === Setting::TYPE_MODEL),
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->input('type') !== Setting::TYPE_MODEL || ! is_string($value) || $value === '') {
                        return;
                    }

                    $class = Setting::MODELS[$this->input('model')] ?? null;
                    if (! $class) {
                        return;
                    }

                    $exists = $class::query()->where((new $class)->getKeyName(), $value)->exists();
                    if (! $exists) {
                        $fail('Choose a record from the selected model.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array{key: string, type: string, value: ?string, model_type: ?string, model_id: ?string}
     */
    public function settingAttributes(): array
    {
        $data = $this->validated();
        $type = $data['type'];

        $attributes = [
            'key' => $data['key'],
            'type' => $type,
            'value' => null,
            'model_type' => null,
            'model_id' => null,
        ];

        if ($type === Setting::TYPE_BOOLEAN) {
            $attributes['value'] = $this->boolean('value') ? '1' : '0';
        } elseif ($type === Setting::TYPE_MODEL) {
            $attributes['model_type'] = $data['model'];
            $attributes['model_id'] = $data['model_id'];
        } elseif ($type === Setting::TYPE_INTEGER) {
            $attributes['value'] = (string) (int) $data['value'];
        } else {
            $value = $data['value'] ?? null;
            $attributes['value'] = $value === null || $value === '' ? null : (string) $value;
        }

        return $attributes;
    }
}
