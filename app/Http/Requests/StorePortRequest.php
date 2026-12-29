<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesSiteEquipment;
use App\Models\Port;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePortRequest extends FormRequest
{
    use AuthorizesSiteEquipment;

    public function authorize(): bool
    {
        return $this->authorizeSitePermission('site.edit');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'generation' => $this->input('generation') === '' ? null : $this->input('generation'),
            'technology' => $this->input('technology') === '' ? null : $this->input('technology'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'identifier' => [
                'required',
                'string',
                'max:64',
                Rule::unique('ports', 'identifier')->where('antenna_id', $this->route('antenna')),
            ],
            'technology' => ['nullable', 'string', 'max:64'],
            'generation' => ['nullable', 'string', Rule::in(Port::GENERATIONS)],
            'edt' => ['required', 'integer', 'min:0'],
            'status' => ['nullable', 'integer', Rule::in(Port::validStatusKeys())],
        ];
    }
}
