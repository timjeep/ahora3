<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesSiteEquipment;
use App\Models\Port;
use App\Models\Radio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRadioRequest extends FormRequest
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
            'technology' => ['nullable', 'string', 'max:64'],
            'generation' => ['nullable', 'string', Rule::in(Port::GENERATIONS)],
            'status' => ['nullable', 'integer', Rule::in(Radio::validStatusKeys())],
        ];
    }
}
