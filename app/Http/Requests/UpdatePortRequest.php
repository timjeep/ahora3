<?php

namespace App\Http\Requests;

use App\Models\Port;
use Illuminate\Validation\Rule;

class UpdatePortRequest extends StorePortRequest
{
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
                Rule::unique('ports', 'identifier')
                    ->where('antenna_id', $this->route('antenna'))
                    ->ignore($this->route('port')),
            ],
            'technology' => ['nullable', 'string', 'max:64'],
            'generation' => ['nullable', 'string', Rule::in(Port::GENERATIONS)],
            'edt' => ['required', 'integer', 'min:0'],
            'status' => ['nullable', 'integer', Rule::in(Port::validStatusKeys())],
        ];
    }
}
