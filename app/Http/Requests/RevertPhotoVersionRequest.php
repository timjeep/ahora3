<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RevertPhotoVersionRequest extends FormRequest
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
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
