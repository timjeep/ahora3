<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCurrencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $symbol = $this->input('symbol');

        $this->merge([
            'name' => is_string($name) ? trim($name) : $name,
            'symbol' => is_string($symbol) ? trim($symbol) : $symbol,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $currency = $this->route('currency');

        return [
            'name' => [
                'required',
                'string',
                'max:64',
                Rule::unique('currencies', 'name')->ignore($currency),
            ],
            'symbol' => ['required', 'string', 'max:8'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter a currency name.',
            'name.unique' => 'A currency with this name already exists.',
            'name.max' => 'The name may not be longer than 64 characters.',
            'symbol.required' => 'Enter a currency symbol.',
            'symbol.max' => 'The symbol may not be longer than 8 characters.',
        ];
    }

    /**
     * @return array{name: string, symbol: string}
     */
    public function currencyAttributes(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'],
            'symbol' => $data['symbol'],
        ];
    }
}
