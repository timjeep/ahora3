<?php

namespace App\Http\Requests;

use App\Models\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('quote.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contractorId = $this->user()?->current_roleable_id;

        return [
            'number' => ['required', 'string', 'max:64'],
            'client_id' => ['nullable', 'uuid', Rule::exists('contractor_client', 'client_id')->where('contractor_id', $contractorId)],
            'site_id' => ['nullable', 'uuid', Rule::exists('sites', 'id')->where('contractor_id', $contractorId)],
            'field_job_id' => ['nullable', 'uuid', Rule::exists('field_jobs', 'id')->where('contractor_id', $contractorId)],
            'status' => ['required', Rule::in(Quote::STATUSES)],
            'amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
