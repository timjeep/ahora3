<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SavePhotoVersionRequest extends FormRequest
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
            'media_id' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:2'],
            'edit' => ['nullable', 'array'],
            'edit.arrows' => ['nullable', 'array'],
            'edit.arrows.*.color' => ['required', 'string', 'max:32'],
            'edit.arrows.*.x1' => ['required', 'numeric'],
            'edit.arrows.*.y1' => ['required', 'numeric'],
            'edit.arrows.*.x2' => ['required', 'numeric'],
            'edit.arrows.*.y2' => ['required', 'numeric'],
        ];
    }
}
