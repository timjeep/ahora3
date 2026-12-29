<?php

namespace App\Http\Requests;

use App\Support\FormDefinition;
use Illuminate\Foundation\Http\FormRequest;

class SaveFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('form.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'definition' => ['required', 'array'],
        ];

        foreach (FormDefinition::rules() as $key => $rule) {
            $rules['definition.'.$key] = $rule;
        }

        return $rules;
    }
}
