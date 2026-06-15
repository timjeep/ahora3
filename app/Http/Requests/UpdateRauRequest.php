<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesSiteEquipment;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRauRequest extends FormRequest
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
        ];
    }
}
