<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesSiteEquipment;
use App\Models\FixedWirelessAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFwaRequest extends FormRequest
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
            'identifier' => ['required', 'string', 'max:20'],
            'sector' => ['required', 'integer', 'min:0'],
            'height' => ['nullable', 'integer', 'min:0'],
            'azimuth' => ['nullable', 'integer', 'min:0', 'max:360'],
            'status' => ['required', 'integer', Rule::in(FixedWirelessAccess::validStatusKeys())],
        ];
    }
}
