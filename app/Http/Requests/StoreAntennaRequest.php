<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesSiteEquipment;
use App\Models\Antenna;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAntennaRequest extends FormRequest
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
            'identifier' => ['nullable', 'string', 'max:255', Rule::unique('antennas', 'identifier')],
            'sector' => ['required', 'string', 'max:10'],
            'height' => ['required', 'numeric'],
            'azimuth' => ['required', 'numeric'],
            'mdt' => ['nullable', 'numeric'],
            'status' => ['nullable', 'integer', Rule::in(Antenna::validStatusKeys())],
        ];
    }
}
