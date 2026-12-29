<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('invoice.edit');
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
            'quote_id' => ['nullable', 'uuid', Rule::exists('quotes', 'id')->where('contractor_id', $contractorId)],
            'status' => ['required', Rule::in(Invoice::STATUSES)],
            'amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
