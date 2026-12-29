<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveAnswersRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) ($user?->hasPermission('job.do') || $user?->hasPermission('job.edit'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array'],
            'answers.*.block_id' => ['required', 'uuid'],
            'answers.*.section_kind' => ['required', 'string', 'max:32'],
            'answers.*.equipment_type' => ['nullable', 'string', 'max:255'],
            'answers.*.equipment_id' => ['nullable', 'uuid'],
            'answers.*.value' => ['nullable'],
        ];
    }
}
