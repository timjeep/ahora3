<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PhotoUploadRequest extends FormRequest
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
            'block_id' => ['required', 'uuid'],
            'section_kind' => ['required', 'string', 'max:32'],
            'equipment_type' => ['nullable', 'string', 'max:255'],
            'equipment_id' => ['nullable', 'uuid'],
            'original_name' => ['nullable', 'string', 'max:255'],
        ];
    }
}
