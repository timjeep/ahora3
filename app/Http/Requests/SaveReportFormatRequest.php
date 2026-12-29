<?php

namespace App\Http\Requests;

use App\Support\ReportFormatDefinition;
use Illuminate\Foundation\Http\FormRequest;

class SaveReportFormatRequest extends FormRequest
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

        foreach (ReportFormatDefinition::rules() as $key => $rule) {
            $rules['definition.'.$key] = $rule;
        }

        return $rules;
    }
}
