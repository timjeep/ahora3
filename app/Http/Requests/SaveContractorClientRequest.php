<?php

namespace App\Http\Requests;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\User;
use App\Support\ClientDateFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveContractorClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user?->hasPermission('client.edit') !== true || ! $user->currentRoleable instanceof Contractor) {
            return false;
        }

        $client = $this->route('client');

        if ($client instanceof Client) {
            return $user->currentRoleable->clients()->whereKey($client->id)->exists();
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'report_format_id' => $this->input('report_format_id') ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contractorId = $this->user()?->current_roleable_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'long_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'size:2', 'exists:countries,code'],
            'units' => ['nullable', Rule::in(array_keys(User::$unitSelect))],
            'date_format' => ['nullable', 'string', Rule::in(array_keys(ClientDateFormat::dateChoices()))],
            'time_format' => ['nullable', 'string', Rule::in(array_keys(ClientDateFormat::timeChoices()))],
            'report_format_id' => [
                'nullable',
                'uuid',
                Rule::exists('report_formats', 'id')->where('contractor_id', $contractorId),
            ],
        ];
    }
}
