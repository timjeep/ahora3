<?php

namespace App\Http\Requests;

use App\Models\Media;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class StoreMediaRequest extends FormRequest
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
            'file' => ['required', File::types(['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf'])->max(10240)],
            'purpose' => ['nullable', Rule::in([Media::PURPOSE_PHOTO, Media::PURPOSE_REPORT])],
        ];
    }
}
