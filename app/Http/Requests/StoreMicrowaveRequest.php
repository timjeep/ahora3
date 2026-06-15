<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesSiteEquipment;
use App\Models\Microwave;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMicrowaveRequest extends FormRequest
{
    use AuthorizesSiteEquipment;

    public function authorize(): bool
    {
        return $this->authorizeSitePermission('site.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'identifier' => ['nullable', 'string', 'max:64', Rule::unique('microwaves', 'identifier')],
            'model' => ['nullable', 'string', 'max:255'],
            'height' => ['nullable', 'integer', 'min:0'],
            'azimuth' => ['nullable', 'integer'],
            'status' => ['nullable', 'integer', Rule::in(Microwave::validStatusKeys())],
            'role' => ['nullable', 'string', Rule::in(Microwave::validRoleKeys())],
        ];
    }
}
