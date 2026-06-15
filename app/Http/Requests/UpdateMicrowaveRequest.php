<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesSiteEquipment;
use App\Models\Microwave;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMicrowaveRequest extends FormRequest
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
        $microwaveId = $this->route('microwave');

        return [
            'identifier' => ['nullable', 'string', 'max:64', Rule::unique('microwaves', 'identifier')->ignore($microwaveId)],
            'model' => ['nullable', 'string', 'max:255'],
            'height' => ['nullable', 'integer', 'min:0'],
            'azimuth' => ['nullable', 'integer'],
            'status' => ['required', 'integer', Rule::in(Microwave::validStatusKeys())],
            'role' => ['nullable', 'string', Rule::in(Microwave::validRoleKeys())],
        ];
    }
}
